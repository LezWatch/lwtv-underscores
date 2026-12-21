<?php
/**
 * Name: Viewer Guard
 * Description: Decides which new viewer scores are held for an editor
 * instead of published, and when an approval is valid.
 *
 * Pure: it sits between Viewer_Aggregates::plan() and the meta writes in
 * Schedulers\Viewer_Score_Task. A show with a published score is held when
 * its new score moves by more than its hold amount and it has fewer ratings
 * than its vote limit. The last published value stays up meanwhile. See
 * docs/superpowers/specs/2026-12-21-viewer-score-review-design.md.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Viewer_Guard {

	/**
	 * Hold when the score moves by more than this, out of 5.
	 */
	const DEFAULT_DELTA = 0.5;

	/**
	 * Hold only shows with fewer ratings than this.
	 */
	const DEFAULT_VOTES = 50;

	/**
	 * The range a hold amount is clamped to.
	 */
	const MIN_DELTA = 0.1;
	const MAX_DELTA = 4.0;

	/**
	 * A hold amount, rounded to one decimal and clamped to MIN_DELTA to
	 * MAX_DELTA. Blank or garbled is null: use the default.
	 *
	 * @param mixed $value Saved or posted value.
	 *
	 * @return float|null
	 */
	public static function delta( $value ): ?float {
		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$delta = round( (float) $value, 1 );

		return max( self::MIN_DELTA, min( self::MAX_DELTA, $delta ) );
	}

	/**
	 * A vote limit, a whole number of 0 or more. 0 means never hold. Blank,
	 * garbled or negative is null: use the default.
	 *
	 * @param mixed $value Saved or posted value.
	 *
	 * @return int|null
	 */
	public static function vote_limit( $value ): ?int {
		if ( ! is_numeric( $value ) || (int) $value < 0 ) {
			return null;
		}

		return (int) $value;
	}

	/**
	 * One show's limits: its own where it has them, the defaults otherwise.
	 *
	 * @param mixed $delta         lezshows_viewer_hold_delta.
	 * @param mixed $votes         lezshows_viewer_hold_votes.
	 * @param float $default_delta The site's hold amount.
	 * @param int   $default_votes The site's vote limit.
	 *
	 * @return array{delta: float, votes: int}
	 */
	public static function limits( $delta, $votes, float $default_delta, int $default_votes ): array {
		return array(
			'delta' => self::delta( $delta ) ?? $default_delta,
			'votes' => self::vote_limit( $votes ) ?? $default_votes,
		);
	}

	/**
	 * Run the guard over a plan.
	 *
	 * Returns the plan with held shows taken out of publish, plus:
	 * - hold: the value to keep for an editor, per show.
	 * - release: shows whose old hold is cleared, because this pull published
	 *   or unpublished them.
	 * - newly_held: held shows that weren't held before, or are held at a new
	 *   value. These go in the Slack digest.
	 *
	 * @param array $plan    Viewer_Aggregates::plan()'s result.
	 * @param array $current Published score and votes per show, as meta.
	 * @param array $held    Each show's current hold, if any.
	 * @param array $limits  Each show's limits(); missing means the defaults.
	 * @param int   $pull    This pull's id: the time it started.
	 *
	 * @return array
	 */
	public static function decide( array $plan, array $current, array $held, array $limits, int $pull ): array {
		$hold       = array();
		$release    = array();
		$newly_held = array();

		foreach ( $plan['publish'] as $id => $values ) {
			$was_score = self::score( $current[ $id ]['score'] ?? null );
			$limit     = $limits[ $id ] ?? array(
				'delta' => self::DEFAULT_DELTA,
				'votes' => self::DEFAULT_VOTES,
			);

			if ( null === $was_score || ! self::should_hold( (float) $values['score'], $was_score, (int) $values['votes'], $limit ) ) {
				if ( isset( $held[ $id ] ) ) {
					$release[] = $id;
				}
				continue;
			}

			$was_votes = $current[ $id ]['votes'] ?? 0;

			$hold[ $id ] = array(
				'score'     => (float) $values['score'],
				'votes'     => (int) $values['votes'],
				'pull'      => $pull,
				'was_score' => $was_score,
				'was_votes' => is_numeric( $was_votes ) ? (int) $was_votes : 0,
			);

			if ( ! self::same_value( $held[ $id ] ?? null, $hold[ $id ] ) ) {
				$newly_held[] = $id;
			}

			unset( $plan['publish'][ $id ] );
		}

		foreach ( $plan['unpublish'] as $id ) {
			if ( isset( $held[ $id ] ) ) {
				$release[] = $id;
			}
		}

		$release = array_values( array_unique( $release ) );
		sort( $release );
		sort( $newly_held );

		$plan['hold']       = $hold;
		$plan['release']    = $release;
		$plan['newly_held'] = $newly_held;

		return $plan;
	}

	/**
	 * Whether an approval matches what's held: the same pull and the same
	 * score. Once approved, nothing is held, so it can't be used twice.
	 *
	 * @param mixed  $held  lezshows_viewer_held.
	 * @param int    $pull  The posted pull id.
	 * @param string $score The posted score.
	 *
	 * @return bool
	 */
	public static function can_approve( $held, int $pull, string $score ): bool {
		if ( ! is_array( $held ) || ! isset( $held['pull'], $held['score'] ) || ! is_numeric( $score ) ) {
			return false;
		}

		return (int) $held['pull'] === $pull && self::two_places( $held['score'] ) === self::two_places( $score );
	}

	/**
	 * Whether an approval is one that already went through: nothing is held
	 * and the published score is the one being approved. The block editor
	 * keeps the box's form as it was, so updating the show again re-posts it.
	 *
	 * @param mixed  $held      lezshows_viewer_held.
	 * @param mixed  $published lezshows_viewer_score.
	 * @param string $score     The posted score.
	 *
	 * @return bool
	 */
	public static function repeat_approval( $held, $published, string $score ): bool {
		return ! is_array( $held ) && is_numeric( $published ) && is_numeric( $score ) && self::two_places( $published ) === self::two_places( $score );
	}

	/**
	 * Shows flagged controversial by this pull that weren't before.
	 *
	 * @param array $split plan()'s split.
	 * @param array $was   Each show's lezshows_viewer_controversial before the pull.
	 *
	 * @return int[]
	 */
	public static function newly_controversial( array $split, array $was ): array {
		$ids = array();

		foreach ( $split as $id => $values ) {
			if ( ! empty( $values['controversial'] ) && '1' !== (string) ( $was[ $id ] ?? '' ) ) {
				$ids[] = (int) $id;
			}
		}

		sort( $ids );

		return $ids;
	}

	/**
	 * Whether a move is big enough, on a show small enough, to hold. Compared
	 * in whole hundredths, so a move of exactly the amount publishes.
	 *
	 * @param float $score     New score.
	 * @param float $was_score Published score.
	 * @param int   $votes     New vote count.
	 * @param array $limit     The show's limits().
	 *
	 * @return bool
	 */
	private static function should_hold( float $score, float $was_score, int $votes, array $limit ): bool {
		if ( $votes >= (int) $limit['votes'] ) {
			return false;
		}

		$move = abs( (int) round( $score * 100 ) - (int) round( $was_score * 100 ) );

		return $move > (int) round( (float) $limit['delta'] * 100 );
	}

	/**
	 * A published score from meta, or null unless it's a number from 1 to 5.
	 *
	 * @param mixed $value The meta value.
	 *
	 * @return float|null
	 */
	private static function score( $value ): ?float {
		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$value = (float) $value;

		return ( $value >= 1 && $value <= 5 ) ? $value : null;
	}

	/**
	 * Whether an old hold has the same score and votes as a new one.
	 *
	 * @param mixed $old   The old hold.
	 * @param array $fresh The new hold.
	 *
	 * @return bool
	 */
	private static function same_value( $old, array $fresh ): bool {
		return is_array( $old )
			&& isset( $old['score'], $old['votes'] )
			&& self::two_places( $old['score'] ) === self::two_places( $fresh['score'] )
			&& (int) $old['votes'] === $fresh['votes'];
	}

	/**
	 * A score as a two-decimal string, so 3.1 and 3.10 compare equal.
	 *
	 * @param mixed $value A score.
	 *
	 * @return string
	 */
	private static function two_places( $value ): string {
		return number_format( (float) $value, 2, '.', '' );
	}
}
