<?php
/**
 * Viewer Score Task
 *
 * Once a week, reads the viewer ratings totals from the PWA
 * (GET /api/ratings/aggregates) and writes them to show meta, so neither a
 * page nor the app catalogue ever calls the PWA. The daily cron schedules it
 * on Sundays; `wp lwtv viewer-score pull` runs it by hand. A failed pull
 * changes nothing. The hold guard runs between the plan and the writes, and
 * one Slack digest goes to editors after them. See
 * docs/superpowers/specs/2026-12-18-viewer-score-ingest-design.md and
 * docs/superpowers/specs/2026-12-21-viewer-score-review-design.md.
 *
 * @package lwtv-plugin
 */

namespace LWTV\Schedulers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Admin_Menu\Pwa_Settings;
use LWTV\CPTs\Shows as CPT_Shows;
use LWTV\Admin_Menu\Viewer_Scores_Page;
use LWTV\Rest_API\Build\Viewer_Aggregates;
use LWTV\Rest_API\Build\Viewer_Digest;
use LWTV\Rest_API\Build\Viewer_Guard;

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
	 * A new score the hold guard kept back for an editor (#757 part C):
	 * score, votes, pull, was_score and was_votes. Editors only.
	 */
	const META_HELD = 'lezshows_viewer_held';

	/**
	 * Set by administrators, never by this task: a show's own hold amount
	 * and vote limit, and whether its controversial flag is public.
	 */
	const META_HOLD_DELTA           = 'lezshows_viewer_hold_delta';
	const META_HOLD_VOTES           = 'lezshows_viewer_hold_votes';
	const META_CONTROVERSIAL_PUBLIC = 'lezshows_viewer_split_public';

	/**
	 * Approvals and administrator changes, one row each.
	 */
	const META_LOG = 'lezshows_viewer_log';

	/**
	 * Every key this task writes.
	 */
	const META_KEYS = array( self::META_SCORE, self::META_VOTES, self::META_LOW, self::META_HIGH, self::META_CONTROVERSIAL, self::META_HELD );

	/**
	 * The editors' channel webhook constant, in wp-config.php.
	 */
	const SLACK_CONSTANT = 'LWTV_SLACK_EDITORS_WEBHOOK';

	/**
	 * Seconds to wait for Slack.
	 */
	const SLACK_TIMEOUT = 10;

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
	 * @return array{ok: bool, time: int, error: string, listed: int, published: int, unpublished: int, held: int, digest: string, pull: int}
	 */
	public function pull(): array {
		$pull   = time();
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

		$had_meta = $this->ids_with_meta();
		$plan     = Viewer_Aggregates::plan(
			$parsed['shows'],
			Pwa_Settings::viewer_min_votes(),
			$this->published_ids( array_keys( $parsed['shows'] ) ),
			$had_meta
		);

		// The hold guard sits between the plan and the writes.
		$state   = $this->state( array_unique( array_merge( array_keys( $plan['split'] ), $plan['unpublish'] ) ) );
		$decided = Viewer_Guard::decide( $plan, $state['current'], $state['held'], $state['limits'], $pull );

		$this->apply( $decided );

		$digest = $this->send_digest( $decided, $state['controversial'] );

		return $this->record(
			'',
			count( $parsed['shows'] ),
			count( $decided['publish'] ),
			count( $decided['unpublish'] ),
			$pull,
			array(
				'held'   => $this->held_count(),
				'digest' => $digest,
			)
		);
	}

	/**
	 * A show's edit screen. Built by hand because get_edit_post_link() checks
	 * the current user, and the pull runs from cron with none.
	 *
	 * @param int $id Show id.
	 * @return string
	 */
	public static function edit_link( int $id ): string {
		return admin_url( 'post.php?post=' . $id . '&action=edit' );
	}

	/**
	 * What the guard and the digest need to know about each show before the
	 * writes: its published score and votes, its hold, its limits and its
	 * controversial flag.
	 *
	 * @param int[] $ids Shows in the plan.
	 * @return array{current: array, held: array, limits: array, controversial: array}
	 */
	private function state( array $ids ): array {
		$state = array(
			'current'       => array(),
			'held'          => array(),
			'limits'        => array(),
			'controversial' => array(),
		);

		$delta = Pwa_Settings::hold_delta();
		$votes = Pwa_Settings::hold_votes();

		foreach ( array_map( 'intval', $ids ) as $id ) {
			$state['current'][ $id ] = array(
				'score' => get_post_meta( $id, self::META_SCORE, true ),
				'votes' => get_post_meta( $id, self::META_VOTES, true ),
			);

			$held = get_post_meta( $id, self::META_HELD, true );
			if ( is_array( $held ) ) {
				$state['held'][ $id ] = $held;
			}

			$state['limits'][ $id ]        = Viewer_Guard::limits( get_post_meta( $id, self::META_HOLD_DELTA, true ), get_post_meta( $id, self::META_HOLD_VOTES, true ), $delta, $votes );
			$state['controversial'][ $id ] = get_post_meta( $id, self::META_CONTROVERSIAL, true );
		}

		return $state;
	}

	/**
	 * Post the digest to the editors' Slack channel: shows newly held and
	 * shows newly flagged controversial. Nothing is sent when there are none.
	 * A failed post is logged and never fails the pull.
	 *
	 * @param array $decided           Viewer_Guard::decide()'s result.
	 * @param array $was_controversial Each show's flag before this pull.
	 * @return string sent, none, not configured, or what went wrong.
	 */
	private function send_digest( array $decided, array $was_controversial ): string {
		$controversial = Viewer_Guard::newly_controversial( $decided['split'], $was_controversial );
		$ids           = array_unique( array_merge( $decided['newly_held'], $controversial ) );
		sort( $ids );

		$items = array();
		foreach ( $ids as $id ) {
			$split   = $decided['split'][ $id ] ?? array();
			$held    = $decided['hold'][ $id ] ?? null;
			$items[] = array(
				'title'         => get_the_title( $id ),
				'url'           => self::edit_link( $id ),
				'votes'         => (int) ( $held['votes'] ?? $decided['publish'][ $id ]['votes'] ?? 0 ),
				'low'           => (int) ( $split['low'] ?? 0 ),
				'high'          => (int) ( $split['high'] ?? 0 ),
				'held'          => in_array( $id, $decided['newly_held'], true ) ? $held : null,
				'controversial' => in_array( $id, $controversial, true ),
			);
		}

		$text = Viewer_Digest::text( $items, admin_url( 'admin.php?page=' . Viewer_Scores_Page::SLUG ) );
		if ( '' === $text ) {
			return 'none';
		}

		$url = defined( self::SLACK_CONSTANT ) ? (string) constant( self::SLACK_CONSTANT ) : '';
		if ( '' === $url ) {
			return 'not configured';
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => self::SLACK_TIMEOUT,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'text' => $text ) ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$error = 'Slack could not be reached: ' . $response->get_error_message();
		} elseif ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			$error = sprintf( 'Slack answered HTTP %d.', (int) wp_remote_retrieve_response_code( $response ) );
		} else {
			return 'sent';
		}

		lwtv_plugin()->error_log( 'viewer score', $error );

		return $error;
	}

	/**
	 * How many shows have a held score now.
	 *
	 * @return int
	 */
	private function held_count(): int {
		return count(
			get_posts(
				array(
					'post_type'              => CPT_Shows::SLUG,
					'post_status'            => 'any',
					'posts_per_page'         => -1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- once a week, from Action Scheduler.
					'meta_key'               => self::META_HELD,
				)
			)
		);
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
	 * The last pull's outcome, or null if there hasn't been one. Pulls
	 * recorded before the hold guard have no held, digest or pull.
	 *
	 * @return array{ok: bool, time: int, error: string, listed: int, published: int, unpublished: int, held?: int, digest?: string, pull?: int}|null
	 */
	public static function last_pull(): ?array {
		$last = get_option( self::OPTION_LAST_PULL );

		return is_array( $last ) && isset( $last['time'] ) ? $last : null;
	}

	/**
	 * Write the plan, after the hold guard (Viewer_Guard) has taken held
	 * shows out of publish and added hold and release.
	 *
	 * @param array $plan Viewer_Guard::decide()'s result.
	 * @return void
	 */
	private function apply( array $plan ): void {
		foreach ( $plan['hold'] as $id => $held ) {
			update_post_meta( $id, self::META_HELD, $held );
		}

		foreach ( $plan['release'] as $id ) {
			delete_post_meta( $id, self::META_HELD );
		}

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
			delete_post_meta( $id, self::META_HELD );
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
		// One clause with an array of keys is one postmeta join (meta_key IN).
		// An OR of EXISTS clauses joins postmeta once per key, and six joins
		// never finish on a real site.
		$clauses = array(
			array(
				'key'         => self::META_KEYS,
				'compare_key' => 'IN',
			),
		);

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
	 * @param int    $pull        This pull's id, the time it started; 0 for now.
	 * @param array  $extra       held (shows held now) and digest (how Slack went).
	 * @return array{ok: bool, time: int, error: string, listed: int, published: int, unpublished: int, held: int, digest: string, pull: int}
	 */
	private function record( string $error, int $listed = 0, int $published = 0, int $unpublished = 0, int $pull = 0, array $extra = array() ): array {
		$time   = $pull ? $pull : time();
		$result = array(
			'ok'          => '' === $error,
			'time'        => $time,
			'error'       => $error,
			'listed'      => $listed,
			'published'   => $published,
			'unpublished' => $unpublished,
			'held'        => (int) ( $extra['held'] ?? 0 ),
			'digest'      => (string) ( $extra['digest'] ?? '' ),
			'pull'        => $time,
		);

		update_option( self::OPTION_LAST_PULL, $result, false );

		if ( '' !== $error ) {
			lwtv_plugin()->error_log( 'viewer score', $error );
		}

		return $result;
	}
}
