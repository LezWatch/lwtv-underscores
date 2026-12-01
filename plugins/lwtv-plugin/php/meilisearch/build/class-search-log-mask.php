<?php
/**
 * Name: Search Log Mask
 * Description: Decides whether a search term is an actor's other name (a dead
 * name), so it is replaced before it reaches the search log.
 *
 * Pure: no WordPress, no I/O. Accent stripping is injected (WordPress passes
 * 'remove_accents'), because that function depends on the locale.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Mask {

	/**
	 * Stored in place of a masked term. Deliberately untranslated.
	 */
	const PLACEHOLDER = '(hidden name)';

	/**
	 * Normalise (NFKC), lowercase, drop format characters, strip accents, turn
	 * every run of non-letter/digit characters into one space, and trim.
	 *
	 * @param string        $s     Raw string.
	 * @param callable|null $strip Accent stripper, e.g. 'remove_accents'.
	 * @return string
	 */
	public static function fold( string $s, ?callable $strip = null ): string {
		if ( class_exists( 'Normalizer' ) ) {
			$normalized = \Normalizer::normalize( $s, \Normalizer::FORM_KC );
			if ( false !== $normalized ) {
				$s = $normalized;
			}
		}
		$s = mb_strtolower( $s, 'UTF-8' );
		$s = (string) preg_replace( '/\p{Cf}+/u', '', $s );
		if ( null !== $strip ) {
			$s = (string) $strip( $s );
		}
		$s = (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', $s );
		return trim( $s );
	}

	/**
	 * Fold a list of names: drop any under 2 characters, de-duplicate, keep order.
	 *
	 * @param array         $raw   Raw names.
	 * @param callable|null $strip Accent stripper.
	 * @return string[]
	 */
	public static function names( array $raw, ?callable $strip = null ): array {
		$out = array();
		foreach ( $raw as $name ) {
			if ( ! is_string( $name ) ) {
				continue;
			}
			$folded = self::fold( $name, $strip );
			if ( mb_strlen( $folded ) >= 2 && ! in_array( $folded, $out, true ) ) {
				$out[] = $folded;
			}
		}
		return $out;
	}

	/**
	 * Whether a term matches any already-folded name.
	 *
	 * A multi-word name masks any term containing it as whole words. A
	 * one-word name masks only a search that is exactly that word.
	 *
	 * @param string        $term         Incoming term.
	 * @param string[]      $folded_names Output of names().
	 * @param callable|null $strip        Accent stripper (same as for names()).
	 * @return bool
	 */
	public static function masked( string $term, array $folded_names, ?callable $strip = null ): bool {
		$term = self::fold( $term, $strip );
		if ( '' === $term ) {
			return false;
		}
		$padded = ' ' . $term . ' ';
		foreach ( $folded_names as $name ) {
			if ( ! str_contains( $name, ' ' ) ) {
				if ( $term === $name ) {
					return true;
				}
			} elseif ( str_contains( $padded, ' ' . $name . ' ' ) ) {
				return true;
			}
		}
		return false;
	}
}
