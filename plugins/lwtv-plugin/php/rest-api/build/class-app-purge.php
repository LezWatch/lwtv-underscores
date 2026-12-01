<?php
/**
 * Which page-cache URLs to purge for one companion-app route.
 *
 * nginx's page cache keeps app responses too (X-Cache-Status: HIT), and each
 * query string is its own cache entry. A route answers on its bare URL and on
 * every valid ?schema= value, so all of those are purged together.
 * Pure: no WordPress calls.
 *
 * See docs/architecture/app-api.md#page-cache.
 *
 * @package lwtv-plugin
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class App_Purge {

	/**
	 * Every ?schema= value the routes accept (App_Envelope::SCHEMA_VERSION and older).
	 */
	const SCHEMA_VARIANTS = array( 1 );

	/**
	 * The URLs one route can be cached under.
	 *
	 * @param string $route_url The route's URL, e.g. rest_url( 'lwtv/v2/app/catalogue' ).
	 *
	 * @return list<string> The bare URL first, then one per schema value.
	 */
	public static function urls( string $route_url ): array {
		$base = rtrim( explode( '?', $route_url, 2 )[0], '/' );

		if ( '' === $base ) {
			return array();
		}

		$urls = array( $base );
		foreach ( self::SCHEMA_VARIANTS as $schema ) {
			$urls[] = $base . '?schema=' . $schema;
		}

		return $urls;
	}
}
