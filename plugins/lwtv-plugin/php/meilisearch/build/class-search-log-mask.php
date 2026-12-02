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
	 * Meilisearch's default word lengths for one and two typos.
	 */
	const ONE_TYPO  = 5;
	const TWO_TYPOS = 9;

	/**
	 * The typo word lengths to mask with, from the actors index's typo block
	 * (Typo_Tolerance::effective()['values']). Typos off, or off on
	 * other_names, means exact matches only.
	 *
	 * @param array $typo The block in effect.
	 * @return array{0: int, 1: int} One-typo and two-typo lengths; 0, 0 for none.
	 */
	public static function typo_sizes( array $typo ): array {
		$off = array_key_exists( 'enabled', $typo ) && true !== $typo['enabled'];
		if ( $off || in_array( 'other_names', (array) ( $typo['disableOnAttributes'] ?? array() ), true ) ) {
			return array( 0, 0 );
		}

		$one = is_int( $typo['oneTypo'] ?? null ) ? $typo['oneTypo'] : self::ONE_TYPO;
		$two = is_int( $typo['twoTypos'] ?? null ) ? $typo['twoTypos'] : self::TWO_TYPOS;

		return array( max( 1, $one ), max( 1, $two ) );
	}

	/**
	 * Whether a term matches any already-folded name.
	 *
	 * A multi-word name masks any term containing it as whole words, in
	 * order. A one-word name masks only a search that is exactly that word.
	 * Each word may be off by as many typos as Meilisearch would forgive it,
	 * because a misspelt other name still finds the actor, so it must not
	 * reach the log either.
	 *
	 * @param string        $term         Incoming term.
	 * @param string[]      $folded_names Output of names().
	 * @param callable|null $strip        Accent stripper (same as for names()).
	 * @param int           $one          Letters a word needs for one typo; 0 means no typos.
	 * @param int           $two          Letters a word needs for two typos.
	 * @return bool
	 */
	public static function masked( string $term, array $folded_names, ?callable $strip = null, int $one = self::ONE_TYPO, int $two = self::TWO_TYPOS ): bool {
		$term = self::fold( $term, $strip );
		if ( '' === $term ) {
			return false;
		}
		$words = explode( ' ', $term );
		foreach ( $folded_names as $name ) {
			$parts = explode( ' ', $name );
			$count = count( $parts );
			// A one-word name must be the whole search; a longer one may sit anywhere in it.
			$last = 1 === $count ? 0 : count( $words ) - $count;
			if ( 1 === $count && count( $words ) !== 1 ) {
				continue;
			}
			for ( $start = 0; $start <= $last; $start++ ) {
				if ( self::words_match( array_slice( $words, $start, $count ), $parts, $one, $two ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether each search word is within its typo allowance of the name word.
	 *
	 * @param string[] $words Search words.
	 * @param string[] $parts Name words, same count.
	 * @param int      $one   Letters for one typo; 0 means no typos.
	 * @param int      $two   Letters for two typos.
	 * @return bool
	 */
	private static function words_match( array $words, array $parts, int $one, int $two ): bool {
		foreach ( $parts as $i => $part ) {
			$word = $words[ $i ];
			if ( $word === $part ) {
				continue;
			}
			$length  = mb_strlen( $word, 'UTF-8' );
			$allowed = ( $one <= 0 || $length < $one ) ? 0 : ( $length < $two ? 1 : 2 );
			if ( 0 === $allowed || self::distance( $word, $part, $allowed ) > $allowed ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Edit distance in letters, counting a swap of two neighbours as one
	 * (optimal string alignment). Stops early once it passes $max.
	 *
	 * @param string $a   One word.
	 * @param string $b   Another.
	 * @param int    $max The most that matters.
	 * @return int More than $max when it's beyond it.
	 */
	private static function distance( string $a, string $b, int $max ): int {
		$x = mb_str_split( $a, 1, 'UTF-8' );
		$y = mb_str_split( $b, 1, 'UTF-8' );
		$n = count( $x );
		$m = count( $y );
		if ( abs( $n - $m ) > $max ) {
			return $max + 1;
		}

		$d = array();
		for ( $i = 0; $i <= $n; $i++ ) {
			$d[ $i ][0] = $i;
		}
		for ( $j = 0; $j <= $m; $j++ ) {
			$d[0][ $j ] = $j;
		}
		for ( $i = 1; $i <= $n; $i++ ) {
			$row_min = PHP_INT_MAX;
			for ( $j = 1; $j <= $m; $j++ ) {
				$cost          = $x[ $i - 1 ] === $y[ $j - 1 ] ? 0 : 1;
				$d[ $i ][ $j ] = min( $d[ $i - 1 ][ $j ] + 1, $d[ $i ][ $j - 1 ] + 1, $d[ $i - 1 ][ $j - 1 ] + $cost );
				if ( $i > 1 && $j > 1 && $x[ $i - 1 ] === $y[ $j - 2 ] && $x[ $i - 2 ] === $y[ $j - 1 ] ) {
					$d[ $i ][ $j ] = min( $d[ $i ][ $j ], $d[ $i - 2 ][ $j - 2 ] + 1 );
				}
				$row_min = min( $row_min, $d[ $i ][ $j ] );
			}
			if ( $row_min > $max ) {
				return $max + 1;
			}
		}

		return $d[ $n ][ $m ];
	}
}
