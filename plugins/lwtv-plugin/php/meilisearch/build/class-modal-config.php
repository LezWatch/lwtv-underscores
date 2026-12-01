<?php
/**
 * Name: Modal Config
 * Description: Shapes the browser config for the Meilisearch search modal.
 *
 * Pure. Only the search key goes in: build() never receives the indexing
 * key, and the top-level keys are fixed, so nothing else can slip into the
 * page. Numbers stay ints so wp_json_encode prints them as JSON numbers.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Modal_Config {

	/**
	 * Tab order. 'content' is shown as Posts.
	 */
	const TABS = array( 'shows', 'characters', 'actors', 'content' );

	/**
	 * Results per tab.
	 */
	const LIMIT = 10;

	/**
	 * Pause in typing before a search, in ms.
	 */
	const DEBOUNCE = 150;

	/**
	 * Default wait for Meilisearch before falling back, in ms (the Search
	 * Settings page overrides it).
	 */
	const TIMEOUT = 2000;

	/**
	 * Fields each result row needs, per index type. Sent to Meilisearch as
	 * attributesToRetrieve; a test keeps them inside the index's displayed set.
	 */
	const RESULT_FIELDS = array(
		'shows'      => array( 'id', 'name', 'qualifier', 'years', 'characters', 'character_count', 'alt_names', 'url', 'thumb' ),
		'characters' => array( 'id', 'name', 'shows', 'actors', 'url', 'thumb' ),
		'actors'     => array( 'id', 'name', 'characters', 'character_count', 'url', 'thumb' ),
		'content'    => array( 'id', 'type', 'title', 'date', 'url', 'thumb' ),
	);

	/**
	 * Per-type string groups folded into each tab.
	 */
	const TAB_STRINGS = array( 'labels', 'one', 'many' );

	/**
	 * The server's origin (scheme, host, port), for a preconnect hint.
	 *
	 * @param string $url Meilisearch URL.
	 * @return string '' unless it's an http(s) URL with a host.
	 */
	public static function origin( string $url ): string {
		$parts = parse_url( trim( $url ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure class, no WordPress in unit tests.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
			return '';
		}

		$origin = strtolower( $parts['scheme'] ) . '://' . $parts['host'];

		return isset( $parts['port'] ) ? $origin . ':' . (int) $parts['port'] : $origin;
	}

	/**
	 * Build the config.
	 *
	 * @param string                $url         Meilisearch URL.
	 * @param string                $search_key  Public search-only key.
	 * @param array<string, string> $uids        Index uid per type.
	 * @param string                $search_page Full results page URL.
	 * @param array<string, mixed>  $strings     labels/one/many per type, plus flat strings.
	 * @param int                   $timeout_ms  Fallback timeout, from the Search Settings page.
	 * @return array<string, mixed>
	 */
	public static function build( string $url, string $search_key, array $uids, string $search_page, array $strings, int $timeout_ms = self::TIMEOUT ): array {
		$tabs = array();
		foreach ( self::TABS as $type ) {
			if ( empty( $uids[ $type ] ) ) {
				continue;
			}
			$tabs[] = array(
				'type'   => $type,
				'uid'    => (string) $uids[ $type ],
				'label'  => (string) ( $strings['labels'][ $type ] ?? $type ),
				'one'    => (string) ( $strings['one'][ $type ] ?? '%d' ),
				'many'   => (string) ( $strings['many'][ $type ] ?? '%d' ),
				'fields' => self::RESULT_FIELDS[ $type ],
			);
		}

		$flat = array();
		foreach ( $strings as $key => $value ) {
			if ( in_array( $key, self::TAB_STRINGS, true ) || ! is_string( $value ) ) {
				continue;
			}
			$flat[ $key ] = $value;
		}

		return array(
			'url'        => rtrim( trim( $url ), '/' ),
			'key'        => $search_key,
			'searchPage' => $search_page,
			'limit'      => self::LIMIT,
			'debounce'   => self::DEBOUNCE,
			'timeout'    => $timeout_ms,
			'tabs'       => $tabs,
			'strings'    => $flat,
		);
	}
}
