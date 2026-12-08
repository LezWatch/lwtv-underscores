<?php
/**
 * Name: Search Log Endpoint
 * Description: Public REST endpoint the browser beacons finished searches to.
 *
 * - POST lwtv/v1/search-log  { q, scope, hits, ms, fallback, token }
 *
 * Public and unauthenticated, so it always answers 204 with no body, whether
 * the row was written, updated or dropped: it never says why. In order:
 * same-site check, editor backstop, validation, other-name masking (the row
 * is dropped when the name list can't be built), the
 * per-minute cap, then dedupe (update the token's last row, or insert).
 *
 * Nothing about the request is kept beyond the row: no IP, user agent, user,
 * cookie or token. The token lives only in a 10-second transient key. Terms
 * are never logged.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

use LWTV\_Components\Meilisearch;
use LWTV\Meilisearch\Build\Search_Log_Cap;
use LWTV\Meilisearch\Build\Search_Log_Dedupe;
use LWTV\Meilisearch\Build\Search_Log_Entry;
use LWTV\Meilisearch\Build\Search_Log_Mask;
use LWTV\Rest_API\Schemas\Admin_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Endpoint {

	const ROUTE = 'search-log';

	/**
	 * Rows allowed per UTC minute.
	 */
	const CAP_PER_MINUTE = Search_Log_Cap::CAP;

	/**
	 * Per-token transient: the last row this browser wrote.
	 */
	const TOKEN_TRANSIENT = 'lwtv_search_log_t_';

	/**
	 * Seconds the per-token transient lives (longer than the dedupe window).
	 */
	const TOKEN_TTL = 10;

	/**
	 * The endpoint's URL, for the modal and search page config.
	 *
	 * In the site's own scheme: rest_url() follows is_ssl(), which reads
	 * http behind a TLS-terminating proxy, and an https page can't beacon
	 * to an http URL.
	 *
	 * @return string
	 */
	public static function url(): string {
		return set_url_scheme( rest_url( Meilisearch::API_VERSION . '/' . self::ROUTE ), wp_parse_url( home_url(), PHP_URL_SCHEME ) );
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'always_204' ), 10, 3 );
	}

	/**
	 * Force 204 on this route, whatever core answered.
	 *
	 * Core can answer before the callback runs (a 400 rest_invalid_json for
	 * a malformed body, a 403 for a bad nonce) or after it (a 500), and those
	 * carry a reason in the body. Every other route is left alone.
	 *
	 * @param mixed            $response Response so far.
	 * @param \WP_REST_Server  $server   Server.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function always_204( $response, $server, $request ) {
		if ( $request instanceof \WP_REST_Request
			&& '/' . Meilisearch::API_VERSION . '/' . self::ROUTE === $request->get_route()
			&& 'POST' === strtoupper( $request->get_method() )
		) {
			return new \WP_REST_Response( null, 204 );
		}

		return $response;
	}

	/**
	 * Add the route.
	 *
	 * No `args`: WordPress would answer 400 with the reason, and this
	 * endpoint must always answer 204. The callback validates instead.
	 *
	 * @return void
	 */
	public function routes(): void {
		register_rest_route(
			Meilisearch::API_VERSION,
			'/' . self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'receive' ),
					'permission_callback' => '__return_true',
					'show_in_index'       => false,
					'args'                => Admin_Schema::search_log_args(),
				),
				'schema' => array( Admin_Schema::class, 'search_log' ),
			)
		);
	}

	/**
	 * POST: log one finished search, or drop it. Always 204.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function receive( \WP_REST_Request $request ): \WP_REST_Response {
		try {
			$this->handle( $request );
		} catch ( \Throwable ) {
			// No message: it could quote the term.
			lwtv_plugin()->debug_log( 'search-logs', 'receive(): the entry was dropped after an error.' );
		}

		return new \WP_REST_Response( null, 204 );
	}

	/**
	 * Do the work. Returning early is a silent drop.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return void
	 */
	private function handle( \WP_REST_Request $request ): void {
		// 1. Same site: Origin, or Referer when there's no Origin.
		$home_host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! Search_Log_Entry::same_site( $request->get_header( 'origin' ), $request->get_header( 'referer' ), is_string( $home_host ) ? $home_host : '' ) ) {
			return;
		}

		// 2. Editor backstop. Beacons carry cookies but no REST nonce, so
		// current_user_can() would see a visitor: read the cookie itself.
		$uid = wp_validate_auth_cookie( '', 'logged_in' );
		if ( $uid && user_can( $uid, 'edit_posts' ) ) {
			return;
		}

		// 3. Validate.
		$entry = Search_Log_Entry::validate( $request->get_json_params() );
		if ( null === $entry ) {
			return;
		}

		// 4. Mask other names. From here on only $stored is kept anywhere.
		// No list (it couldn't be built on this request): drop, never store unmasked.
		$names = Search_Log_Masks::names();
		if ( null === $names ) {
			return;
		}

		list( $one, $two ) = Search_Log_Masks::typo_sizes();

		$stored = Search_Log_Mask::masked( $entry['term'], $names, 'remove_accents', $one, $two )
			? Search_Log_Mask::PLACEHOLDER
			: $entry['term'];

		// 5. Dedupe against this token's last row. The stored previous term
		// is already masked, so a placeholder row never merges; a real row
		// that grows into a masked term is overwritten with the placeholder.
		$now       = time();
		$token_key = self::TOKEN_TRANSIENT . $entry['token'];
		$prev      = get_transient( $token_key );
		$update_id = Search_Log_Dedupe::decide( is_array( $prev ) ? $prev : null, $entry['term'], $now );

		// 6. Cap new rows per UTC minute, counted from the table itself. A
		// dedupe update adds no row, so it skips the cap (and its COUNT).
		// Each insert counts before it writes, so concurrent requests can each
		// see room: the overshoot is at most the requests in flight at once.
		if ( null === $update_id && ! Search_Log_Cap::allow( Search_Log_Store::count_since( gmdate( 'Y-m-d H:i:00', $now ) ) ) ) {
			return;
		}

		// 7. Write.
		if ( null !== $update_id ) {
			$id = Search_Log_Store::update( $update_id, $entry, $stored ) ? $update_id : 0;
		} else {
			$id = Search_Log_Store::insert( $entry, $stored );
		}

		if ( $id > 0 ) {
			set_transient(
				$token_key,
				array(
					'id'   => $id,
					'term' => $stored,
					'at'   => $now,
				),
				self::TOKEN_TTL
			);
		}
	}
}
