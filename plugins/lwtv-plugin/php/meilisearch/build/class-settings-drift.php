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
	 * @param array      $defaults The index's defaults (Index_Defaults::for()).
	 * @param array      $live The index's settings from the server.
	 * @param array|null $typo The expected typoTolerance (Typo_Tolerance::payload()); null to skip it.
	 * @return string[]
	 */
	public static function differs( array $defaults, array $live, ?array $typo = null ): array {
		$drift = array();
		foreach ( $defaults as $key => $value ) {
			if ( 'synonyms' !== $key && 'typoTolerance' !== $key && ( $live[ $key ] ?? null ) !== $value ) {
				$drift[] = (string) $key;
			}
		}

		if ( null !== $typo && ! Typo_Tolerance::same( $typo, $live['typoTolerance'] ?? null ) ) {
			$drift[] = 'typoTolerance';
		}

		return $drift;
	}
}
