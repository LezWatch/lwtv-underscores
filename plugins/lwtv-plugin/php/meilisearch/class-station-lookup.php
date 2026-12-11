<?php
/**
 * Name: Station Lookup
 * Description: The lez_stations match lookup for search (issue #847).
 *
 * WordPress glue: verified against the running site, not unit-tested.
 *
 * Reads every station with shows (name, slug, show count, Other Names) and
 * hands them to Build\Station_Match::lookup(). The result is cached for a
 * day and dropped whenever a station term changes or a show's stations do.
 * The search results page reads it in PHP; the header modal fetches it once
 * per page from GET lwtv/v1/search-stations, so both match the same way.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

use LWTV\_Components\Meilisearch;
use LWTV\Meilisearch\Build\Station_Match;
use LWTV\Rest_API\Schemas\Admin_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Station_Lookup {

	/**
	 * The station taxonomy.
	 */
	const TAXONOMY = 'lez_stations';

	/**
	 * The term's aliases field (acf-json group_lwtv_term_stations).
	 */
	const FIELD = 'lez_termsmeta_other_names';

	/**
	 * Cache key.
	 */
	const TRANSIENT = 'lwtv_meili_station_lookup';

	/**
	 * REST route, under lwtv/v1.
	 */
	const ROUTE = 'search-stations';

	/**
	 * Browser cache for the REST answer, in seconds.
	 */
	const MAX_AGE = HOUR_IN_SECONDS;

	/**
	 * Register the route and the cache-busting hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );

		foreach ( array( 'created_', 'edited_', 'delete_' ) as $hook ) {
			add_action( $hook . self::TAXONOMY, array( self::class, 'flush' ) );
		}
		add_action( 'set_object_terms', array( self::class, 'on_set_terms' ), 10, 4 );
		// Counts change when a show is published, unpublished or trashed.
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 10, 3 );
	}

	/**
	 * The REST URL for the modal.
	 *
	 * @return string
	 */
	public static function url(): string {
		return set_url_scheme( rest_url( Meilisearch::API_VERSION . '/' . self::ROUTE ), wp_parse_url( home_url(), PHP_URL_SCHEME ) );
	}

	/**
	 * Add the route: public, read-only, hidden from the REST index.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			Meilisearch::API_VERSION,
			'/' . self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'respond' ),
					'permission_callback' => '__return_true',
					'show_in_index'       => false,
					'args'                => array(),
				),
				'schema' => array( Admin_Schema::class, 'stations' ),
			)
		);
	}

	/**
	 * GET: the lookup, browser-cacheable for MAX_AGE.
	 *
	 * @return \WP_REST_Response
	 */
	public static function respond(): \WP_REST_Response {
		$response = new \WP_REST_Response( self::get() );
		$response->header( 'Cache-Control', 'public, max-age=' . self::MAX_AGE );

		return $response;
	}

	/**
	 * The lookup, from the cache or built now.
	 *
	 * @return array{stations: array, keys: array}
	 */
	public static function get(): array {
		$cached = lwtv_plugin()->get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['stations'], $cached['keys'] ) ) {
			return $cached;
		}

		$lookup = Station_Match::lookup( self::stations(), 'remove_accents' );
		lwtv_plugin()->set_transient( self::TRANSIENT, $lookup, DAY_IN_SECONDS );

		return $lookup;
	}

	/**
	 * The stations a search term finds, best first.
	 *
	 * @param string $q Search term.
	 * @return array<int, array{name: string, slug: string, count: int, url: string, stats: string}>
	 */
	public static function find( string $q ): array {
		return Station_Match::find( $q, self::get(), 'remove_accents' );
	}

	/**
	 * Drop the cache.
	 *
	 * @return void
	 */
	public static function flush(): void {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * A post's stations changed.
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 * @return void
	 */
	public static function on_set_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( self::TAXONOMY === $taxonomy ) {
			self::flush();
		}
	}

	/**
	 * A show was published or unpublished.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public static function on_transition( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status && ( 'publish' === $new_status || 'publish' === $old_status ) && $post instanceof \WP_Post && 'post_type_shows' === $post->post_type ) {
			self::flush();
		}
	}

	/**
	 * Every station with shows, as Station_Match::lookup() takes them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function stations(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => true,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}

		$stats = home_url( '/statistics/stations/' );
		$rows  = array();
		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$link   = get_term_link( $term );
			$rows[] = array(
				'name'    => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'slug'    => $term->slug,
				'count'   => (int) $term->count,
				'aliases' => Station_Match::aliases( (string) get_term_meta( $term->term_id, self::FIELD, true ) ),
				'url'     => is_string( $link ) ? $link : '',
				'stats'   => add_query_arg( 'station', $term->slug, $stats ),
			);
		}

		return $rows;
	}
}
