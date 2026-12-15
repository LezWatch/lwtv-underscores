<?php
/**
 * Name: Station Match
 * Description: Matches a search term to networks and streaming services (issue #847).
 *
 * Pure. Term_Match with one group, lez_stations, in the shape #847 shipped:
 * lookup() gives {stations, keys} and find() rows of {name, slug, count,
 * url, stats}. Search itself uses Term_Match through Term_Lookup, which puts
 * the stations group first; this keeps the station rules (and
 * StationMatchTest, their guard) in one place.
 *
 * Exact matches (name, slug, Other Names) come first, then the family (the
 * leading words: "BBC" finds BBC One, BBC Two and BBC Three, never CBBC),
 * each by show count; at most LIMIT stations. See Term_Match for the rules.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Station_Match {

	/**
	 * The station taxonomy.
	 */
	const TAXONOMY = 'lez_stations';

	/**
	 * Stations per match.
	 */
	const LIMIT = 3;

	/**
	 * Shortest exact key, in compact characters.
	 */
	const MIN_EXACT = Term_Match::MIN_EXACT;

	/**
	 * Shortest family key, in compact characters.
	 */
	const MIN_FAMILY = Term_Match::MIN_FAMILY;

	/**
	 * Leading words that are never a family on their own.
	 */
	const STOPWORDS = array( 'the', 'and', 'tv', 'channel', 'network' );

	/**
	 * Fields a match carries.
	 */
	const FIELDS = array( 'name', 'slug', 'count', 'url', 'stats' );

	/**
	 * The stations group for Term_Match::lookup().
	 *
	 * @param array  $stations Rows of {name, slug, count, aliases?: string[], url?, stats?}.
	 * @param string $label    Row text, %s for the station's name.
	 * @return array<string, mixed>
	 */
	public static function group( array $stations, string $label = '%s' ): array {
		return array(
			'taxonomy'  => self::TAXONOMY,
			'tab'       => 'shows',
			'icon'      => 'station',
			'label'     => $label,
			'limit'     => self::LIMIT,
			'stopwords' => self::STOPWORDS,
			'terms'     => $stations,
		);
	}

	/**
	 * Lowercase words. See Term_Match::normalize().
	 *
	 * @param string        $text Text.
	 * @param callable|null $fold Accent fold (remove_accents() in WordPress), or null for none.
	 * @return string
	 */
	public static function normalize( string $text, ?callable $fold = null ): string {
		return Term_Match::normalize( $text, $fold );
	}

	/**
	 * The compact key for a term. See Term_Match::key().
	 *
	 * @param string        $text Text.
	 * @param callable|null $fold Accent fold, or null for none.
	 * @return string
	 */
	public static function key( string $text, ?callable $fold = null ): string {
		return Term_Match::key( $text, $fold );
	}

	/**
	 * Aliases from the Other Names field. See Term_Match::aliases().
	 *
	 * @param string $raw Field value.
	 * @return string[]
	 */
	public static function aliases( string $raw ): array {
		return Term_Match::aliases( $raw );
	}

	/**
	 * Build the lookup.
	 *
	 * @param array         $stations Rows of {name, slug, count, aliases?: string[], url?, stats?}.
	 * @param callable|null $fold     Accent fold, or null for none.
	 * @return array{stations: array<int, array<string, mixed>>, keys: array<string, int[]>}
	 */
	public static function lookup( array $stations, ?callable $fold = null ): array {
		$lookup = Term_Match::lookup( array( self::group( $stations ) ), $fold, self::LIMIT );

		return array(
			'stations' => array_map( array( self::class, 'fields' ), $lookup['terms'] ),
			'keys'     => $lookup['keys'],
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
		$terms = array();
		foreach ( (array) ( $lookup['stations'] ?? array() ) as $i => $row ) {
			$terms[ $i ] = array( 'taxonomy' => self::TAXONOMY ) + (array) $row;
		}
		$found = Term_Match::find(
			$q,
			array(
				'terms'  => $terms,
				'keys'   => $lookup['keys'] ?? array(),
				'groups' => array( self::TAXONOMY => self::group( array() ) ),
				'limit'  => self::LIMIT,
			),
			$fold
		);

		return array_map( array( self::class, 'fields' ), $found );
	}

	/**
	 * A row with only the station fields, in FIELDS order.
	 *
	 * @param array $row Row.
	 * @return array{name: string, slug: string, count: int, url: string, stats: string}
	 */
	private static function fields( array $row ): array {
		return array(
			'name'  => (string) ( $row['name'] ?? '' ),
			'slug'  => (string) ( $row['slug'] ?? '' ),
			'count' => (int) ( $row['count'] ?? 0 ),
			'url'   => (string) ( $row['url'] ?? '' ),
			'stats' => (string) ( $row['stats'] ?? '' ),
		);
	}
}
