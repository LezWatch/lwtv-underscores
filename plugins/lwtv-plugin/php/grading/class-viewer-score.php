<?php
/**
 * Viewer score wording
 *
 * Pure: turns the viewer score meta that Viewer_Score_Task writes into the
 * public line on show pages and the rows of the editors' box. It reads no
 * meta itself and never calls the PWA.
 *
 * See docs/superpowers/specs/2026-12-21-viewer-score-display-design.md.
 */

namespace LWTV\Grading;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Viewer_Score {

	/**
	 * Who sees the editors' box and the Viewer Scores page, and approves held
	 * scores. Features\Roles gives it to Editors and Administrators, not to
	 * Data Editors.
	 */
	const EDITOR_CAP = 'lwtv_approve_viewer_score';

	/**
	 * Who sets a show's hold thresholds and makes its controversial flag
	 * public. Administrators only.
	 */
	const MANAGE_CAP = 'lwtv_manage_viewer_thresholds';

	/**
	 * Every viewer score meta key starts with this. They're all written by
	 * the pull or by Viewer_Score_Review, never by hand.
	 */
	const META_PREFIX = 'lezshows_viewer_';

	/**
	 * Where people get the app to rate shows. Passed through site_url().
	 */
	const WEB_APPS_PATH = '/web-apps/';

	/**
	 * The app's five faces, by rating. Words only: the site never shows the
	 * faces, so the heart-eyes Love face never appears.
	 */
	const WORDS = array(
		1 => 'Hate',
		2 => 'Dislike',
		3 => 'Meh',
		4 => 'Like',
		5 => 'Love',
	);

	/**
	 * The word for the face nearest the average, as the app's vibeOf(): halves
	 * round up and the result is clamped to 1 to 5. A non-finite average is Meh.
	 *
	 * @param float $average The average rating.
	 *
	 * @return string
	 */
	public static function word( float $average ): string {
		if ( ! is_finite( $average ) ) {
			return self::WORDS[3];
		}

		$nearest = (int) min( 5, max( 1, round( $average ) ) );

		return self::WORDS[ $nearest ];
	}

	/**
	 * The public line, or null when there's no published score.
	 *
	 * @param mixed $score lezshows_viewer_score: a number from 1 to 5.
	 * @param mixed $votes lezshows_viewer_votes: a whole number, at least 1.
	 *
	 * @return array|null word, average (one decimal), votes and text.
	 */
	public static function summary( $score, $votes ): ?array {
		$average = self::average( $score );
		$count   = self::count( $votes );

		if ( null === $average || null === $count || $count < 1 ) {
			return null;
		}

		$word = self::word( $average );
		$avg  = number_format_i18n( $average, 1 );

		return array(
			'word'    => $word,
			'average' => $avg,
			'votes'   => $count,
			'text'    => sprintf(
				/* translators: 1: face word, e.g. Like; 2: average out of 5; 3: number of ratings, e.g. "312 ratings". */
				__( '%1$s (%2$s / 5) · %3$s', 'lwtv-underscores' ),
				$word,
				$avg,
				sprintf(
					/* translators: %s: number of ratings. */
					_n( '%s rating', '%s ratings', $count, 'lwtv-underscores' ),
					number_format_i18n( $count )
				)
			),
		);
	}

	/**
	 * Whether a show page says "Viewers are split on this show": only when
	 * the pull flagged it controversial, an administrator made that public,
	 * and there's a published score to go with it.
	 *
	 * @param mixed      $controversial lezshows_viewer_controversial.
	 * @param mixed      $is_public     lezshows_viewer_split_public.
	 * @param array|null $summary       summary()'s result.
	 *
	 * @return bool
	 */
	public static function split_public( $controversial, $is_public, ?array $summary ): bool {
		return null !== $summary && 1 === self::count( $controversial ) && 1 === self::count( $is_public );
	}

	/**
	 * Whether a meta key is viewer score meta, so WordPress treats it as
	 * protected: hidden from the Custom Fields panel and refused there, so no
	 * one can skip the capability checks and the log by typing a value in.
	 *
	 * @param string $key A meta key.
	 *
	 * @return bool
	 */
	public static function is_protected_key( string $key ): bool {
		return strlen( $key ) > strlen( self::META_PREFIX ) && str_starts_with( $key, self::META_PREFIX );
	}

	/**
	 * Rows for the editors' box on the show edit screen.
	 *
	 * @param mixed $score         lezshows_viewer_score.
	 * @param mixed $votes         lezshows_viewer_votes.
	 * @param mixed $low           lezshows_viewer_low: Hate and Dislike ratings.
	 * @param mixed $high          lezshows_viewer_high: Like and Love ratings.
	 * @param mixed $controversial lezshows_viewer_controversial: 1 or empty.
	 * @param int   $min_votes     The Minimum viewer ratings setting.
	 *
	 * @return array List of label and value pairs.
	 */
	public static function editor_rows( $score, $votes, $low, $high, $controversial, int $min_votes ): array {
		$summary = self::summary( $score, $votes );
		$low     = self::count( $low );
		$high    = self::count( $high );

		// The pull stores the split for every show the PWA lists, so a show
		// with neither a score nor a split has no ratings at all.
		if ( null === $summary && null === $low && null === $high ) {
			return array( self::row( __( 'Ratings', 'lwtv-underscores' ), __( 'No viewer ratings yet', 'lwtv-underscores' ) ) );
		}

		$rows = array();

		if ( null === $summary ) {
			$rows[] = self::row(
				__( 'Score', 'lwtv-underscores' ),
				sprintf(
					/* translators: %s: the Minimum viewer ratings setting. */
					__( 'Not published: fewer than %s ratings', 'lwtv-underscores' ),
					number_format_i18n( $min_votes )
				)
			);
		} else {
			$rows[] = self::row(
				__( 'Score', 'lwtv-underscores' ),
				sprintf(
					/* translators: 1: face word, e.g. Like; 2: average out of 5. */
					__( '%1$s (%2$s / 5)', 'lwtv-underscores' ),
					$summary['word'],
					$summary['average']
				)
			);
			$rows[] = self::row( __( 'Ratings', 'lwtv-underscores' ), number_format_i18n( $summary['votes'] ) );
		}

		$rows[] = self::row( __( 'Low (Hate, Dislike)', 'lwtv-underscores' ), number_format_i18n( $low ?? 0 ) );
		$rows[] = self::row( __( 'High (Like, Love)', 'lwtv-underscores' ), number_format_i18n( $high ?? 0 ) );
		$rows[] = self::row(
			__( 'Controversial', 'lwtv-underscores' ),
			( 1 === self::count( $controversial ) ) ? __( 'Yes', 'lwtv-underscores' ) : __( 'No', 'lwtv-underscores' )
		);

		return $rows;
	}

	/**
	 * A score from post meta, or null unless it's a number from 1 to 5.
	 *
	 * @param mixed $value The meta value.
	 *
	 * @return float|null
	 */
	private static function average( $value ): ?float {
		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$value = (float) $value;

		return ( $value >= 1 && $value <= 5 ) ? $value : null;
	}

	/**
	 * A count from post meta, or null unless it's a whole number of 0 or more.
	 *
	 * @param mixed $value The meta value.
	 *
	 * @return int|null
	 */
	private static function count( $value ): ?int {
		if ( is_int( $value ) ) {
			return ( $value >= 0 ) ? $value : null;
		}

		if ( is_string( $value ) && ctype_digit( $value ) ) {
			return (int) $value;
		}

		return null;
	}

	/**
	 * One row of the editors' box.
	 *
	 * @param string $label The label.
	 * @param string $value The value.
	 *
	 * @return array
	 */
	private static function row( string $label, string $value ): array {
		return array(
			'label' => $label,
			'value' => $value,
		);
	}
}
