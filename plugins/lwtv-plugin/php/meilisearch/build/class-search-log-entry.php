<?php
/**
 * Name: Search Log Entry
 * Description: Validates one search-analytics entry sent by the browser, and
 * checks that the request came from this site.
 *
 * Pure: no WordPress, no I/O. The log endpoint is public, so every field is
 * checked strictly and anything off-shape is dropped, never repaired.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Entry {

	/**
	 * Search scopes the modal and the search page can report.
	 */
	const SCOPES = array( 'all', 'shows', 'characters', 'actors', 'content' );

	/**
	 * Longest term kept, in characters.
	 */
	const MAX_TERM = 191;

	/**
	 * Validate and clean a request body.
	 *
	 * @param mixed $body Decoded JSON body.
	 * @return array{term:string, scope:string, hits:int, ms:int, fallback:bool, token:string}|null Null when anything is off.
	 */
	public static function validate( $body ): ?array {
		if ( ! is_array( $body ) ) {
			return null;
		}

		$q     = $body['q'] ?? null;
		$scope = $body['scope'] ?? null;
		$hits  = $body['hits'] ?? null;
		$ms    = $body['ms'] ?? null;
		$token = $body['token'] ?? null;

		if ( ! is_string( $q ) || ! is_string( $scope ) || ! is_string( $token ) ) {
			return null;
		}

		$term = preg_replace( '/\s+/u', ' ', $q );
		if ( null === $term ) {
			return null;
		}
		$term = trim( $term );
		$len  = mb_strlen( $term );
		if ( $len < 1 || $len > self::MAX_TERM ) {
			return null;
		}

		if ( ! in_array( $scope, self::SCOPES, true ) ) {
			return null;
		}

		if ( ! is_int( $hits ) || $hits < 0 || $hits > 10000000 ) {
			return null;
		}
		if ( ! is_int( $ms ) || $ms < 0 || $ms > 60000 ) {
			return null;
		}

		$fallback = $body['fallback'] ?? null;
		if ( true === $fallback || 1 === $fallback ) {
			$fallback = true;
		} elseif ( false === $fallback || 0 === $fallback ) {
			$fallback = false;
		} else {
			return null;
		}

		if ( 1 !== preg_match( '/\A[a-f0-9]{32}\z/', $token ) ) {
			return null;
		}

		return array(
			'term'     => $term,
			'scope'    => $scope,
			'hits'     => $hits,
			'ms'       => $ms,
			'fallback' => $fallback,
			'token'    => $token,
		);
	}

	/**
	 * Did the request come from this site? Origin wins; Referer is the fallback.
	 *
	 * @param string|null $origin    Origin header.
	 * @param string|null $referer   Referer header.
	 * @param string      $home_host Host of the site's home URL.
	 * @return bool
	 */
	public static function same_site( ?string $origin, ?string $referer, string $home_host ): bool {
		$source = ( null !== $origin && '' !== $origin ) ? $origin : $referer;
		if ( null === $source || '' === $source ) {
			return false;
		}

		// Build classes can't call WordPress, so wp_parse_url() is out.
		$host = parse_url( $source, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url

		return is_string( $host ) && '' !== $home_host && strtolower( $host ) === strtolower( $home_host );
	}
}
