<?php
/**
 * Name: Term Lookup
 * Description: The taxonomy term match lookup for search: stations, tropes, genres, formats, intersections, identities and clichés (issues #847, #862, #863).
 *
 * WordPress glue: verified against the running site, not unit-tested.
 *
 * Reads every term with posts (name, slug, count, Other Names) from each
 * taxonomy in groups() and hands them to Build\Term_Match::lookup(). The
 * result is cached for a day and dropped whenever one of those terms
 * changes, a post's terms in them do, or a show, character or actor is
 * published or unpublished. The search results page reads it in PHP; the
 * header modal and the sidebar fetch it once per page from
 * GET lwtv/v1/search-terms, so all three match the same way.
 *
 * Adding a taxonomy is a row in Build\Term_Groups::all() (its tab, label
 * and statistics link) plus the Other Names field on it in acf-json.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

use LWTV\_Components\Meilisearch;
use LWTV\Meilisearch\Build\Term_Groups;
use LWTV\Meilisearch\Build\Term_Match;
use LWTV\Rest_API\Schemas\Admin_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Term_Lookup {

	/**
	 * The term's aliases field (acf-json group_lwtv_term_stations, group_lwtv_term_identity, group_lwtv_term_tropes, group_lwtv_term_search).
	 */
	const FIELD = 'lez_termsmeta_other_names';

	/**
	 * Cache key.
	 */
	const TRANSIENT = 'lwtv_meili_term_lookup';

	/**
	 * REST route, under lwtv/v1.
	 */
	const ROUTE = 'search-terms';

	/**
	 * Browser cache for the REST answer, in seconds.
	 */
	const MAX_AGE = HOUR_IN_SECONDS;

	/**
	 * Post types whose publishing changes the counts.
	 */
	const POST_TYPES = array( 'post_type_shows', 'post_type_characters', 'post_type_actors' );

	/**
	 * The taxonomies matched, in order, with their settings: see
	 * Build\Term_Groups::all(). Fixed links first, then This Year (up to
	 * next year, which This Year already takes), then the taxonomies.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function groups(): array {
		return array_merge( Term_Groups::links(), Term_Groups::this_year( (int) gmdate( 'Y' ) + 1 ), Term_Groups::all() );
	}

	/**
	 * Register the route and the cache-busting hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );

		foreach ( array_keys( self::groups() ) as $taxonomy ) {
			foreach ( array( 'created_', 'edited_', 'delete_' ) as $hook ) {
				add_action( $hook . $taxonomy, array( self::class, 'flush' ) );
			}
		}
		add_action( 'set_object_terms', array( self::class, 'on_set_terms' ), 10, 4 );
		// Counts change when a show, character or actor is published, unpublished or trashed.
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 10, 3 );
	}

	/**
	 * The REST URL for the modal and the sidebar.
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
				'schema' => array( Admin_Schema::class, 'search_terms' ),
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
	 * @return array{terms: array, keys: array, groups: array, limit: int}
	 */
	public static function get(): array {
		$cached = lwtv_plugin()->get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && isset( $cached['terms'], $cached['keys'], $cached['groups'], $cached['limit'] ) ) {
			return $cached;
		}

		$groups = array();
		foreach ( self::groups() as $taxonomy => $group ) {
			$group['taxonomy'] = $taxonomy;
			$group['terms']    = isset( $group['links'] ) ? self::links( (array) $group['links'] ) : self::terms( $taxonomy, (string) ( $group['stats'] ?? '' ), (string) ( $group['stats_arg'] ?? '' ) );
			unset( $group['stats'], $group['stats_arg'], $group['links'] );
			if ( isset( $group['years']['url'] ) ) {
				$group['years']['url'] = home_url( (string) $group['years']['url'] );
			}
			$groups[] = $group;
		}

		$lookup = Term_Match::lookup( $groups, 'remove_accents' );
		lwtv_plugin()->set_transient( self::TRANSIENT, $lookup, DAY_IN_SECONDS );

		return $lookup;
	}

	/**
	 * The terms a search term finds, best first.
	 *
	 * @param string      $q   Search term.
	 * @param string|null $tab Rows for this results tab first (shows, characters, actors; the others when it has none), or null for all.
	 * @return array<int, array{taxonomy: string, tab: string, icon: string, label: string, name: string, slug: string, count: int, url: string, stats: string}>
	 */
	public static function find( string $q, ?string $tab = null ): array {
		return Term_Match::find( $q, self::get(), 'remove_accents', $tab );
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
	 * A post's terms changed.
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms     Terms.
	 * @param array  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 * @return void
	 */
	public static function on_set_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( array_key_exists( (string) $taxonomy, self::groups() ) ) {
			self::flush();
		}
	}

	/**
	 * A show, character or actor was published or unpublished.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public static function on_transition( $new_status, $old_status, $post ): void {
		if ( $new_status !== $old_status && ( 'publish' === $new_status || 'publish' === $old_status ) && $post instanceof \WP_Post && in_array( $post->post_type, self::POST_TYPES, true ) ) {
			self::flush();
		}
	}

	/**
	 * A fixed-link group's rows, with their paths made site URLs.
	 *
	 * @param array $links Term_Groups::links() rows.
	 * @return array<int, array<string, mixed>>
	 */
	private static function links( array $links ): array {
		$rows = array();
		foreach ( $links as $link ) {
			if ( is_array( $link ) ) {
				$link['url'] = home_url( (string) ( $link['url'] ?? '/' ) );
				$rows[]      = $link;
			}
		}

		return $rows;
	}

	/**
	 * Every term with posts in a taxonomy, as Term_Match::lookup() takes them.
	 *
	 * @param string $taxonomy  Taxonomy.
	 * @param string $stats     Statistics view path, or '' for none.
	 * @param string $stats_arg Query arg for the term's slug on that view, or ''.
	 * @return array<int, array<string, mixed>>
	 */
	private static function terms( string $taxonomy, string $stats, string $stats_arg ): array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
			)
		);
		if ( ! is_array( $terms ) ) {
			return array();
		}

		$view = '' === $stats ? '' : home_url( $stats );
		$rows = array();
		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$link   = get_term_link( $term );
			$rows[] = array(
				'name'    => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'slug'    => $term->slug,
				'count'   => (int) $term->count,
				'aliases' => Term_Match::aliases( (string) get_term_meta( $term->term_id, self::FIELD, true ) ),
				'url'     => is_string( $link ) ? $link : '',
				'stats'   => ( '' === $view || '' === $stats_arg ) ? $view : add_query_arg( $stats_arg, $term->slug, $view ),
			);
		}

		return $rows;
	}
}
