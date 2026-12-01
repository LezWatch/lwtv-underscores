<?php
/**
 * Name: Settings Drift
 * Description: Which default settings an index on the server doesn't match.
 *
 * Pure. Shared by `wp lwtv meili status` and the Search Settings dashboard,
 * so both report the same drift. `synonyms` is skipped: it comes from the
 * Search Rules option and is compared separately.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings_Drift {

	/**
	 * Default keys whose live value differs, in the defaults' order, then
	 * 'typoTolerance' when a typo payload is given and the live one differs.
	 *
	 * Synonyms (the Rules page) and typo tolerance (the Typo tolerance tab)
	 * aren't part of the defaults, so a `typoTolerance` key in them is ignored.
	 *
	 * @param array      $defaults The index's settings in effect (defaults plus overrides, Index_Settings_Store::settings()).
	 * @param array      $live The index's settings from the server.
	 * @param array|null $typo The expected typoTolerance (Typo_Tolerance::payload()); null to skip it.
	 * @return string[]
	 */
	public static function differs( array $defaults, array $live, ?array $typo = null ): array {
		$drift = array();
		foreach ( $defaults as $key => $value ) {
			if ( 'synonyms' !== $key && 'typoTolerance' !== $key && self::key_differs( (string) $key, $value, $live[ $key ] ?? null ) ) {
				$drift[] = (string) $key;
			}
		}

		if ( null !== $typo && ! Typo_Tolerance::same( $typo, $live['typoTolerance'] ?? null ) ) {
			$drift[] = 'typoTolerance';
		}

		return $drift;
	}

	/**
	 * Whether one key's live value differs. Meilisearch stores the set keys as
	 * sets and returns them sorted, so those compare without order; every other
	 * key compares strictly, order included.
	 *
	 * @param string $key  Setting key.
	 * @param mixed  $want The expected value.
	 * @param mixed  $live The server's value, null when absent.
	 * @return bool
	 */
	private static function key_differs( string $key, mixed $want, mixed $live ): bool {
		if ( in_array( $key, Index_Overrides::SETS, true ) ) {
			return ! is_array( $want ) || ! is_array( $live ) || ! Index_Overrides::same( $key, $want, $live );
		}

		return $live !== $want;
	}
}
