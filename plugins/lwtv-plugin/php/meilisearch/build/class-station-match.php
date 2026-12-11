<?php
/**
 * Name: Station Match
 * Description: Matches a search term to networks and streaming services (issue #847).
 *
 * Pure. lookup() turns the lez_stations terms into a map of compact search
 * keys to the stations each one finds, best first; find() reads a term's
 * stations from it. The header modal gets the same map (Station_Lookup's
 * REST route), so the browser only normalises the term and reads one key:
 * the matching rules live here and nowhere else.
 *
 * A key matches the whole term, never a word inside a longer one (that's
 * the shows index's job, with `stations` searchable at the lowest rank).
 * For each key:
 *
 * 1. Exact: the station's name, slug or an alias (Other Names on the term),
 *    ignoring case, accents, spacing and punctuation. "BBC One" = "bbc-one"
 *    = "BBCOne".
 * 2. Family: the leading words of a name or alias, so "BBC" finds BBC One,
 *    BBC Two and BBC Three. Whole words only ("bbc" never finds CBBC), at
 *    least MIN_FAMILY characters, and never a lone stopword ("the").
 *
 * Exact matches come first, then the family; each group by show count,
 * most first. At most LIMIT stations per key. Stations with no shows are
 * left out.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Station_Match {

	/**
	 * Stations per match.
	 */
	const LIMIT = 3;

	/**
	 * Shortest exact key, in compact characters.
	 */
	const MIN_EXACT = 2;

	/**
	 * Shortest family key, in compact characters.
	 */
	const MIN_FAMILY = 3;

	/**
	 * Leading words that are never a family on their own.
	 */
	const STOPWORDS = array( 'the', 'and', 'tv', 'channel', 'network' );

	/**
	 * Fields a match carries, besides the ones used to build keys.
	 */
	const FIELDS = array( 'name', 'slug', 'count', 'url', 'stats' );

	/**
	 * Lowercase words: accents folded, '&' read as "and", anything that isn't
	 * a letter or digit turned into one space.
	 *
	 * @param string        $text Text.
	 * @param callable|null $fold Accent fold (remove_accents() in WordPress), or null for none.
	 * @return string
	 */
	public static function normalize( string $text, ?callable $fold = null ): string {
		$text = null === $fold ? $text : (string) $fold( $text );
		$text = mb_strtolower( str_replace( '&', ' and ', $text ), 'UTF-8' );
		$text = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );

		return trim( $text );
	}

	/**
	 * The compact key for a term: normalize() without the spaces.
	 *
	 * @param string        $text Text.
	 * @param callable|null $fold Accent fold, or null for none.
	 * @return string
	 */
	public static function key( string $text, ?callable $fold = null ): string {
		return str_replace( ' ', '', self::normalize( $text, $fold ) );
	}

	/**
	 * Aliases from the term's Other Names field: one per line or comma, trimmed,
	 * blanks dropped, each listed once (case ignored), first spelling kept.
	 *
	 * @param string $raw Field value.
	 * @return string[]
	 */
	public static function aliases( string $raw ): array {
		$out  = array();
		$seen = array();
		foreach ( (array) preg_split( '/[\r\n,]+/', $raw ) as $alias ) {
			$alias = trim( (string) $alias );
			$lower = mb_strtolower( $alias, 'UTF-8' );
			if ( '' === $alias || isset( $seen[ $lower ] ) ) {
				continue;
			}
			$seen[ $lower ] = true;
			$out[]          = $alias;
		}

		return $out;
	}

	/**
	 * Build the lookup.
	 *
	 * @param array         $stations Rows of {name, slug, count, aliases?: string[], url?, stats?}.
	 * @param callable|null $fold     Accent fold, or null for none.
	 * @return array{stations: array<int, array<string, mixed>>, keys: array<string, int[]>}
	 */
	public static function lookup( array $stations, ?callable $fold = null ): array {
		$rows  = array();
		$exact = array();
		$wide  = array();

		foreach ( $stations as $station ) {
			if ( ! is_array( $station ) ) {
				continue;
			}
			$name  = trim( (string) ( $station['name'] ?? '' ) );
			$slug  = trim( (string) ( $station['slug'] ?? '' ) );
			$count = (int) ( $station['count'] ?? 0 );
			if ( '' === $name || '' === $slug || $count < 1 ) {
				continue;
			}

			$i      = count( $rows );
			$rows[] = array(
				'name'  => $name,
				'slug'  => $slug,
				'count' => $count,
				'url'   => (string) ( $station['url'] ?? '' ),
				'stats' => (string) ( $station['stats'] ?? '' ),
			);

			$names = array_merge( array( $name ), array_map( 'strval', (array) ( $station['aliases'] ?? array() ) ) );
			foreach ( array_merge( $names, array( $slug ) ) as $text ) {
				$key = self::key( $text, $fold );
				if ( strlen( $key ) >= self::MIN_EXACT ) {
					$exact[ $key ][ $i ] = $count;
				}
			}

			foreach ( $names as $text ) {
				$words = explode( ' ', self::normalize( $text, $fold ) );
				$total = count( $words );
				for ( $n = 1; $n < $total; $n++ ) {
					$lead = array_slice( $words, 0, $n );
					$key  = implode( '', $lead );
					if ( 1 === $n && in_array( $lead[0], self::STOPWORDS, true ) ) {
						continue;
					}
					if ( strlen( $key ) >= self::MIN_FAMILY ) {
						$wide[ $key ][ $i ] = $count;
					}
				}
			}
		}

		$keys = array();
		foreach ( array_unique( array_merge( array_keys( $exact ), array_keys( $wide ) ) ) as $key ) {
			$key  = (string) $key;
			$best = self::ranked( $exact[ $key ] ?? array() );
			foreach ( self::ranked( $wide[ $key ] ?? array() ) as $i ) {
				if ( ! in_array( $i, $best, true ) ) {
					$best[] = $i;
				}
			}
			$keys[ $key ] = array_slice( $best, 0, self::LIMIT );
		}

		return array(
			'stations' => $rows,
			'keys'     => $keys,
		);
	}

	/**
	 * The stations a search term finds, best first.
	 *
	 * @param string        $q      Search term.
	 * @param array         $lookup From lookup().
	 * @param callable|null $fold   Accent fold, or null for none.
	 * @return array<int, array{name: string, slug: string, count: int, url: string, stats: string}>
	 */
	public static function find( string $q, array $lookup, ?callable $fold = null ): array {
		$key = self::key( $q, $fold );
		if ( '' === $key || ! is_array( $lookup['keys'][ $key ] ?? null ) ) {
			return array();
		}

		$out = array();
		foreach ( $lookup['keys'][ $key ] as $i ) {
			$row = $lookup['stations'][ $i ] ?? null;
			if ( is_array( $row ) ) {
				$out[] = array_intersect_key( $row, array_flip( self::FIELDS ) );
			}
		}

		return $out;
	}

	/**
	 * Station indexes by show count, most first; ties keep their order.
	 *
	 * @param array<int, int> $counts Index => show count.
	 * @return int[]
	 */
	private static function ranked( array $counts ): array {
		$order = array_keys( $counts );
		usort(
			$order,
			static fn( $a, $b ) => ( $counts[ $b ] <=> $counts[ $a ] ) ?: ( $a <=> $b )
		);

		return $order;
	}
}
