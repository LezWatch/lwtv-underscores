<?php
/**
 * Name: Index Settings
 * Description: Helpers for an index's settings payload.
 *
 * Pure: no WordPress, no I/O. The payload is the body for
 * PATCH /indexes/{uid}/settings, checked against the Meilisearch v1.57 docs:
 * https://www.meilisearch.com/docs/reference/api/settings/update-all-settings
 * https://www.meilisearch.com/docs/learn/relevancy/ranking_rules
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Index_Settings {

	/**
	 * Primary key, set when the index is created.
	 */
	const PRIMARY_KEY = 'id';

	/**
	 * Cut documents to the fields the index returns (displayedAttributes), so
	 * anything printed or sent to a browser shows no more than the public
	 * search key could read. No list, or `*`, passes documents through.
	 *
	 * @param array   $settings  Loaded settings.
	 * @param array[] $documents Documents.
	 * @return array[]
	 */
	public static function displayed( array $settings, array $documents ): array {
		$fields = $settings['displayedAttributes'] ?? array( '*' );
		if ( ! is_array( $fields ) || in_array( '*', $fields, true ) ) {
			return $documents;
		}

		$keep = array_flip( $fields );

		return array_map( fn( $document ) => array_intersect_key( $document, $keep ), $documents );
	}
}
