<?php
/**
 * Viewer Score Task
 *
 * Once a week, reads the viewer ratings totals from the PWA
 * (GET /api/ratings/aggregates) and writes them to show meta, so neither a
 * page nor the app catalogue ever calls the PWA. The daily cron schedules it
 * on Sundays; `wp lwtv viewer-score pull` runs it by hand. A failed pull
 * changes nothing. See docs/superpowers/specs/2026-12-18-viewer-score-ingest-design.md.
 *
 * @package lwtv-plugin
 */

namespace LWTV\Schedulers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Admin_Menu\Pwa_Settings;
use LWTV\CPTs\Shows as CPT_Shows;
use LWTV\Rest_API\Build\Viewer_Aggregates;

/**
 * Class Viewer_Score_Task
 */
class Viewer_Score_Task {

	/**
	 * Action Scheduler hook name.
	 */
	const AS_HOOK = 'lwtv_viewer_score_task';

	/**
	 * Action Scheduler group name.
	 */
	const AS_GROUP = 'lwtv';

	/**
	 * Published to the website and the app catalogue.
	 */
	const META_SCORE = 'lezshows_viewer_score';
	const META_VOTES = 'lezshows_viewer_votes';

	/**
	 * For editors only. Never read by the app catalogue.
	 */
	const META_LOW           = 'lezshows_viewer_low';
	const META_HIGH          = 'lezshows_viewer_high';
	const META_CONTROVERSIAL = 'lezshows_viewer_controversial';

	/**
	 * Every key this task writes.
	 */
	const META_KEYS = array( self::META_SCORE, self::META_VOTES, self::META_LOW, self::META_HIGH, self::META_CONTROVERSIAL );

	/**
	 * Option holding the last pull's outcome, shown on PWA Settings.
	 */
	const OPTION_LAST_PULL = 'lwtv_viewer_score_last_pull';

	/**
	 * Where the PWA lives when LWTV_RATINGS_URL isn't set.
	 */
	const DEFAULT_URL = 'https://pwa.lezwatchtv.com';

	/**
	 * Seconds to wait for the PWA.
	 */
	const TIMEOUT = 30;

	/**
	 * Whether the hook is attached. Cron and the CLI make their own instances.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		if ( self::$hooked ) {
			return;
		}

		self::$hooked = true;
		add_action( self::AS_HOOK, array( $this, 'process' ) );
	}

	/**
	 * Schedule a pull unless one is pending.
	 *
	 * @param int $delay Seconds from now.
	 * @return bool Whether a run was scheduled by this call.
	 */
	public function schedule( int $delay = 60 ): bool {
		if ( ! function_exists( 'as_schedule_single_action' ) || ! function_exists( 'as_next_scheduled_action' ) || as_next_scheduled_action( self::AS_HOOK ) ) {
			return false;
		}

		as_schedule_single_action( time() + $delay, self::AS_HOOK, array(), self::AS_GROUP );
		return true;
	}

	/**
	 * Action Scheduler handler.
	 *
	 * @return void
	 */
	public function process(): void {
		$this->pull();
	}

	/**
	 * Fetch, check and write. Records the outcome either way.
	 *
	 * @return array{ok: bool, time: int, error: string, listed: int, published: int, unpublished: int}
	 */
	public function pull(): array {
		$secret = defined( 'LWTV_RATINGS_SECRET' ) ? (string) LWTV_RATINGS_SECRET : '';
		if ( '' === $secret ) {
			return $this->record( 'LWTV_RATINGS_SECRET is not set in wp-config.php.' );
		}

		$response = wp_remote_get(
			self::url(),
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array(
					'Authorization' => 'Bearer ' . $secret,
					'Accept'        => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $this->record( 'The PWA could not be reached: ' . $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return $this->record( sprintf( 'The PWA answered HTTP %d.', $code ) );
		}

		$parsed = Viewer_Aggregates::parse( json_decode( (string) wp_remote_retrieve_body( $response ), true ) );
		if ( '' !== $parsed['error'] ) {
			return $this->record( 'The PWA sent an unexpected response. ' . $parsed['error'] );
		}

		$plan = Viewer_Aggregates::plan(
			$parsed['shows'],
			Pwa_Settings::viewer_min_votes(),
			$this->published_ids( array_keys( $parsed['shows'] ) ),
			$this->ids_with_meta()
		);

		$this->apply( $plan );

		return $this->record( '', count( $parsed['shows'] ), count( $plan['publish'] ), count( $plan['unpublish'] ) );
	}

	/**
	 * The aggregates URL.
	 *
	 * @return string
	 */
	public static function url(): string {
		$base = defined( 'LWTV_RATINGS_URL' ) && '' !== (string) LWTV_RATINGS_URL ? (string) LWTV_RATINGS_URL : self::DEFAULT_URL;

		return untrailingslashit( $base ) . '/api/ratings/aggregates';
	}

	/**
	 * The last pull's outcome, or null if there hasn't been one.
	 *
	 * @return array{ok: bool, time: int, error: string, listed: int, published: int, unpublished: int}|null
	 */
	public static function last_pull(): ?array {
		$last = get_option( self::OPTION_LAST_PULL );

		return is_array( $last ) && isset( $last['time'] ) ? $last : null;
	}

	/**
	 * Write the plan. Publishing is a separate step from planning so the hold
	 * guard (#757 part C) can come between them.
	 *
	 * @param array $plan Viewer_Aggregates::plan()'s result.
	 * @return void
	 */
	private function apply( array $plan ): void {
		foreach ( $plan['publish'] as $id => $values ) {
			update_post_meta( $id, self::META_SCORE, $values['score'] );
			update_post_meta( $id, self::META_VOTES, $values['votes'] );
		}

		foreach ( $plan['unpublish'] as $id ) {
			delete_post_meta( $id, self::META_SCORE );
			delete_post_meta( $id, self::META_VOTES );
		}

		foreach ( $plan['split'] as $id => $split ) {
			update_post_meta( $id, self::META_LOW, $split['low'] );
			update_post_meta( $id, self::META_HIGH, $split['high'] );
			if ( $split['controversial'] ) {
				update_post_meta( $id, self::META_CONTROVERSIAL, 1 );
			} else {
				delete_post_meta( $id, self::META_CONTROVERSIAL );
			}
		}

		foreach ( $plan['clear_split'] as $id ) {
			delete_post_meta( $id, self::META_LOW );
			delete_post_meta( $id, self::META_HIGH );
			delete_post_meta( $id, self::META_CONTROVERSIAL );
		}
	}

	/**
	 * Which of these ids are published shows.
	 *
	 * @param int[] $ids Show ids from the PWA.
	 * @return int[]
	 */
	private function published_ids( array $ids ): array {
		if ( empty( $ids ) ) {
			return array();
		}

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'              => CPT_Shows::SLUG,
					'post_status'            => 'publish',
					'post__in'               => $ids,
					'posts_per_page'         => -1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			)
		);
	}

	/**
	 * Shows that have any viewer meta now, so a show that dropped out of the
	 * list loses it.
	 *
	 * @return int[]
	 */
	private function ids_with_meta(): array {
		$clauses = array( 'relation' => 'OR' );
		foreach ( self::META_KEYS as $key ) {
			$clauses[] = array(
				'key'     => $key,
				'compare' => 'EXISTS',
			);
		}

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'              => CPT_Shows::SLUG,
					'post_status'            => 'any',
					'posts_per_page'         => -1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a week, from Action Scheduler.
					'meta_query'             => $clauses,
				)
			)
		);
	}

	/**
	 * Store and return the outcome. A failure keeps the counts of the last
	 * good pull out of it, so the settings page never mixes the two.
	 *
	 * @param string $error       Why it failed, or '' if it worked.
	 * @param int    $listed      Shows the PWA listed.
	 * @param int    $published   Shows with a published score after this pull.
	 * @param int    $unpublished Shows whose score was removed.
	 * @return array{ok: bool, time: int, error: string, listed: int, published: int, unpublished: int}
	 */
	private function record( string $error, int $listed = 0, int $published = 0, int $unpublished = 0 ): array {
		$result = array(
			'ok'          => '' === $error,
			'time'        => time(),
			'error'       => $error,
			'listed'      => $listed,
			'published'   => $published,
			'unpublished' => $unpublished,
		);

		update_option( self::OPTION_LAST_PULL, $result, false );

		if ( '' !== $error ) {
			lwtv_plugin()->error_log( 'viewer score', $error );
		}

		return $result;
	}
}
