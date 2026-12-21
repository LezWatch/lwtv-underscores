<?php
/**
 * Viewer Score Review: every change an editor or administrator makes to a
 * show's viewer score.
 *
 * Approving a held score, setting a show's own hold thresholds, and making
 * its controversial flag public. Each method checks its own capability, so
 * the edit-screen box and the Viewer Scores page can't skip it, and logs to
 * the show's lezshows_viewer_log when a value actually changes. Callers
 * check the nonce. See
 * docs/superpowers/specs/2026-12-21-viewer-score-review-design.md.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\CPTs\Shows as CPT_Shows;
use LWTV\Grading\Viewer_Score;
use LWTV\Rest_API\Build\Viewer_Guard;
use LWTV\Schedulers\Viewer_Score_Task;

class Viewer_Score_Review {

	/**
	 * Log rows kept per show.
	 */
	const LOG_KEEP = 50;

	/**
	 * Publish a show's held score. Only the exact value from that pull: once
	 * it's approved, or once a newer pull replaces it, the same approval is
	 * refused.
	 *
	 * @param int    $show_id The show.
	 * @param int    $pull    The held pull id, as posted.
	 * @param string $score   The held score, as posted.
	 *
	 * @return true|\WP_Error
	 */
	public static function approve( int $show_id, int $pull, string $score ) {
		$check = self::check( $show_id, Viewer_Score::EDITOR_CAP );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$held = get_post_meta( $show_id, Viewer_Score_Task::META_HELD, true );
		if ( ! Viewer_Guard::can_approve( $held, $pull, $score ) ) {
			return new \WP_Error( 'lwtv_viewer_stale', __( 'That score changed since you loaded this page.', 'lwtv-underscores' ) );
		}

		$old = array(
			'score' => get_post_meta( $show_id, Viewer_Score_Task::META_SCORE, true ),
			'votes' => get_post_meta( $show_id, Viewer_Score_Task::META_VOTES, true ),
		);
		$new = array(
			'score' => (float) $held['score'],
			'votes' => (int) $held['votes'],
		);

		update_post_meta( $show_id, Viewer_Score_Task::META_SCORE, $new['score'] );
		update_post_meta( $show_id, Viewer_Score_Task::META_VOTES, $new['votes'] );
		delete_post_meta( $show_id, Viewer_Score_Task::META_HELD );

		self::log( $show_id, 'approve', $old, $new, (int) $held['pull'] );

		return true;
	}

	/**
	 * Set a show's own hold amount and vote limit. Blank removes the
	 * override, so the show uses the PWA Settings defaults.
	 *
	 * @param int   $show_id The show.
	 * @param mixed $delta   Posted hold amount.
	 * @param mixed $votes   Posted vote limit.
	 *
	 * @return true|\WP_Error
	 */
	public static function set_limits( int $show_id, $delta, $votes ) {
		$check = self::check( $show_id, Viewer_Score::MANAGE_CAP );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		self::set_override( $show_id, Viewer_Score_Task::META_HOLD_DELTA, 'hold_delta', Viewer_Guard::delta( $delta ) );
		self::set_override( $show_id, Viewer_Score_Task::META_HOLD_VOTES, 'hold_votes', Viewer_Guard::vote_limit( $votes ) );

		return true;
	}

	/**
	 * Make a show's controversial flag public, or editor-only again.
	 *
	 * @param int  $show_id The show.
	 * @param bool $on      Public?
	 *
	 * @return true|\WP_Error
	 */
	public static function set_controversial_public( int $show_id, bool $on ) {
		$check = self::check( $show_id, Viewer_Score::MANAGE_CAP );
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$was = '1' === (string) get_post_meta( $show_id, Viewer_Score_Task::META_CONTROVERSIAL_PUBLIC, true );
		if ( $was === $on ) {
			return true;
		}

		if ( $on ) {
			update_post_meta( $show_id, Viewer_Score_Task::META_CONTROVERSIAL_PUBLIC, 1 );
		} else {
			delete_post_meta( $show_id, Viewer_Score_Task::META_CONTROVERSIAL_PUBLIC );
		}

		self::log( $show_id, 'controversial_public', $was, $on );

		return true;
	}

	/**
	 * Add a log row for the current user, keeping the newest LOG_KEEP.
	 *
	 * @param int      $show_id The show.
	 * @param string   $action  approve, hold_delta, hold_votes or controversial_public.
	 * @param mixed    $before  The old value.
	 * @param mixed    $after   The new value.
	 * @param int|null $pull    For approvals, the pull the value came from.
	 *
	 * @return void
	 */
	public static function log( int $show_id, string $action, $before, $after, ?int $pull = null ): void {
		$user = wp_get_current_user();

		add_post_meta(
			$show_id,
			Viewer_Score_Task::META_LOG,
			array(
				'time'       => time(),
				'user_id'    => (int) $user->ID,
				'user_login' => (string) $user->user_login,
				'action'     => $action,
				'old'        => $before,
				'new'        => $after,
				'pull'       => $pull,
			)
		);

		$rows = get_post_meta( $show_id, Viewer_Score_Task::META_LOG, false );
		if ( count( $rows ) <= self::LOG_KEEP ) {
			return;
		}

		// Rows come back oldest first. Keep the newest.
		delete_post_meta( $show_id, Viewer_Score_Task::META_LOG );
		foreach ( array_slice( $rows, -self::LOG_KEEP ) as $row ) {
			add_post_meta( $show_id, Viewer_Score_Task::META_LOG, $row );
		}
	}

	/**
	 * A show's log, newest first.
	 *
	 * @param int $show_id The show.
	 * @param int $limit   How many rows.
	 *
	 * @return array
	 */
	public static function history( int $show_id, int $limit = 5 ): array {
		$rows = array_filter( get_post_meta( $show_id, Viewer_Score_Task::META_LOG, false ), 'is_array' );

		return array_slice( array_reverse( $rows ), 0, $limit );
	}

	/**
	 * One log row as a sentence: "20 December 2026, mika: approved 3.1 (was 4.0)".
	 *
	 * @param array $row A log row.
	 *
	 * @return string
	 */
	public static function history_line( array $row ): string {
		$when = wp_date( get_option( 'date_format' ), (int) ( $row['time'] ?? 0 ) );
		$who  = ( '' !== (string) ( $row['user_login'] ?? '' ) ) ? (string) $row['user_login'] : __( 'unknown', 'lwtv-underscores' );
		$old  = $row['old'] ?? null;
		$new  = $row['new'] ?? null;

		switch ( $row['action'] ?? '' ) {
			case 'approve':
				$what = sprintf(
					/* translators: 1: approved score; 2: score before. */
					__( 'approved %1$s (was %2$s)', 'lwtv-underscores' ),
					self::value( is_array( $new ) ? ( $new['score'] ?? '' ) : '' ),
					self::value( is_array( $old ) ? ( $old['score'] ?? '' ) : '' )
				);
				break;
			case 'hold_delta':
				$what = sprintf(
					/* translators: 1: new hold amount; 2: old hold amount. */
					__( 'hold amount %1$s (was %2$s)', 'lwtv-underscores' ),
					self::value( $new ),
					self::value( $old )
				);
				break;
			case 'hold_votes':
				$what = sprintf(
					/* translators: 1: new vote limit; 2: old vote limit. */
					__( 'hold below %1$s ratings (was %2$s)', 'lwtv-underscores' ),
					self::value( $new ),
					self::value( $old )
				);
				break;
			case 'controversial_public':
				$what = $new ? __( 'made the controversial flag public', 'lwtv-underscores' ) : __( 'made the controversial flag editor-only', 'lwtv-underscores' );
				break;
			default:
				$what = (string) ( $row['action'] ?? '' );
		}

		/* translators: 1: date; 2: user login; 3: what changed. */
		return sprintf( __( '%1$s, %2$s: %3$s', 'lwtv-underscores' ), $when, $who, $what );
	}

	/**
	 * Whether the current user may change this show this way.
	 *
	 * @param int    $show_id    The show.
	 * @param string $capability The capability needed.
	 *
	 * @return true|\WP_Error
	 */
	private static function check( int $show_id, string $capability ) {
		if ( ! current_user_can( $capability ) ) {
			return new \WP_Error( 'lwtv_viewer_forbidden', __( 'You are not allowed to change this.', 'lwtv-underscores' ) );
		}

		if ( CPT_Shows::SLUG !== get_post_type( $show_id ) ) {
			return new \WP_Error( 'lwtv_viewer_not_show', __( 'That is not a show.', 'lwtv-underscores' ) );
		}

		return true;
	}

	/**
	 * Write or delete one override, logging it when it changes.
	 *
	 * @param int        $show_id The show.
	 * @param string     $key     The meta key.
	 * @param string     $action  The log action.
	 * @param float|null $value   The sanitised value; null removes it.
	 *
	 * @return void
	 */
	private static function set_override( int $show_id, string $key, string $action, $value ): void {
		$old = get_post_meta( $show_id, $key, true );
		$old = ( '' === $old ) ? null : $old;

		if ( (string) $old === (string) $value ) {
			return;
		}

		if ( null === $value ) {
			delete_post_meta( $show_id, $key );
		} else {
			update_post_meta( $show_id, $key, $value );
		}

		self::log( $show_id, $action, $old, $value );
	}

	/**
	 * A logged value for a sentence: blank is "default".
	 *
	 * @param mixed $value A logged value.
	 *
	 * @return string
	 */
	private static function value( $value ): string {
		if ( null === $value || '' === $value ) {
			return __( 'default', 'lwtv-underscores' );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}
}
