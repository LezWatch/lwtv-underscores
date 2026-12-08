<?php
/**
 * Name: Complex Entries
 * Description: Keys the /stats/{actors,characters,shows}/complex entries.
 *
 * Pure: posts in, keyed array out. No WordPress calls, so it is unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Complex_Entries {

	/**
	 * Key each post by its slug, with its title as `name` inside the entry.
	 *
	 * Titles aren't unique, and keying by title let posts with the same
	 * title overwrite each other (#816). Slugs are unique within a post type.
	 * A post with no slug is keyed by its ID. A repeated slug, which shouldn't
	 * happen, gets `-<id>` added so that no entry is ever lost.
	 *
	 * @param array $posts List of array{slug:string, name:string, fields:array}.
	 *                     `fields` should hold `id`.
	 *
	 * @return array<string,array> `name` first, then `fields` in their order.
	 */
	public static function keyed( array $posts ): array {
		$entries = array();

		foreach ( $posts as $post ) {
			$fields = (array) ( $post['fields'] ?? array() );
			$id     = (string) ( $fields['id'] ?? '' );
			$key    = (string) ( $post['slug'] ?? '' );

			if ( '' === $key ) {
				$key = $id;
			}
			if ( isset( $entries[ $key ] ) ) {
				$key .= '-' . $id;
			}

			$entries[ $key ] = array( 'name' => (string) ( $post['name'] ?? '' ) ) + $fields;
		}

		return $entries;
	}
}
