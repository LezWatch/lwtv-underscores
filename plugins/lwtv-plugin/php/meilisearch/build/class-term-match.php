<?php
/**
 * Name: Term Match
 * Description: Matches a search term to taxonomy terms: stations, identities, tropes and more (issues #847, #862, #863).
 *
 * Pure. lookup() turns groups of terms, one group per taxonomy, into a map
 * of compact search keys to the terms each one finds, best first; find()
 * reads a search term's rows from it. The header modal and the sidebar get
 * the same map (Term_Lookup's REST route), so the browser only normalises
 * the term and reads one key: the matching rules live here and nowhere else.
 *
 * A group is {taxonomy, tab, icon?, label, limit?, stopwords?, exclude?, family?, counted?, phrases?, years?, terms}:
 * `tab` is the results tab its rows belong to (shows, characters, actors),
 * `icon` the row icon (defaults to the tab), and `label` the row's text with
 * %s for the term's name ("Shows on %s", "%s characters"), `exclude`
 * slugs that never match (placeholders such as "unknown"), and `family`
 * false for a taxonomy whose names are phrases of everyday words (tropes:
 * "Happy Ending", "Queer for Ratings"), where a leading word ("happy",
 * "queer") says nothing about the term, so only exact keys match, and
 * `counted` false for rows that aren't terms with posts (fixed links: a
 * phrase that leads to a set page, #863), which keep a count of 0, and
 * `phrases` templates with %s ("%s trigger warning") for a taxonomy whose
 * names mean nothing alone (trigger levels: "High", "Low"): each name, slug
 * and alias goes into every template, and only those phrases are keys,
 * never the bare name, and `years` {min, max, url} for rows that take a
 * year (This Year links, #863): see find(). Each term is
 * {name, slug, count, aliases?: string[], url?, stats?, year_name?}, where
 * year_name is the row's text with %d for a year ("New shows in %d").
 *
 * A key matches the whole search term, never a word inside a longer one
 * (that's each index's job). For each key and group:
 *
 * 1. Exact: the term's name, slug or an alias (Other Names on the term),
 *    ignoring case, accents, spacing and punctuation. "BBC One" = "bbc-one"
 *    = "BBCOne"; "Non-Binary" = "nonbinary". At least MIN_EXACT characters,
 *    so a two-letter alias ("bi", "NB") works.
 * 2. Family: the leading words of a name or alias, so "BBC" finds BBC One,
 *    BBC Two and BBC Three, and "trans" finds Trans Woman and Trans Man.
 *    Whole words only ("bbc" never finds CBBC), at least MIN_FAMILY
 *    characters, and never a lone stopword ("the"). None at all in a group
 *    with `family` false.
 *
 * Exact matches come first, then the family; each by count, most first; at
 * most the group's limit. Groups keep the order they were given in, so one
 * taxonomy's matches never hide another's. find() then keeps the rows for a
 * tab (if asked; if that tab has none, every tab's rows, so "non binary"
 * searched in Shows still gets "Non-Binary characters") and stops at the
 * lookup's total limit. Terms with no posts are left out, unless the group isn't counted.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Term_Match {

	/**
	 * Rows per search, across every group.
	 */
	const LIMIT = 6;

	/**
	 * Rows per group, unless the group says otherwise.
	 */
	const GROUP_LIMIT = 3;

	/**
	 * Shortest exact key, in compact characters.
	 */
	const MIN_EXACT = 2;

	/**
	 * Shortest family key, in compact characters.
	 */
	const MIN_FAMILY = 3;

	/**
	 * Fields each term row keeps in the lookup.
	 */
	const FIELDS = array( 'taxonomy', 'name', 'slug', 'count', 'url', 'stats' );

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
	 * Aliases from a term's Other Names field: one per line or comma, trimmed,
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
	 * @param array         $groups Groups, in the order their rows should show. See the file header.
	 * @param callable|null $fold   Accent fold, or null for none.
	 * @param int           $limit  Rows per search, across every group.
	 * @return array{terms: array<int, array<string, mixed>>, keys: array<string, int[]>, groups: array<string, array{tab: string, icon: string, label: string}>, limit: int}
	 */
	public static function lookup( array $groups, ?callable $fold = null, int $limit = self::LIMIT ): array {
		$rows  = array();
		$meta  = array();
		$found = array();

		foreach ( $groups as $group ) {
			$taxonomy = is_array( $group ) ? trim( (string) ( $group['taxonomy'] ?? '' ) ) : '';
			if ( '' === $taxonomy || ! is_array( $group['terms'] ?? null ) ) {
				continue;
			}

			$stopwords = array_map( 'strval', (array) ( $group['stopwords'] ?? array() ) );
			$family    = false !== ( $group['family'] ?? true );
			$counted   = false !== ( $group['counted'] ?? true );
			$phrases   = array_values( array_filter( array_map( 'strval', (array) ( $group['phrases'] ?? array() ) ) ) );
			$years     = self::years( $group['years'] ?? null );
			$exclude   = array_map( 'strval', (array) ( $group['exclude'] ?? array() ) );
			$exact     = array();
			$wide      = array();
			$added     = 0;

			foreach ( $group['terms'] as $term ) {
				if ( ! is_array( $term ) ) {
					continue;
				}
				$name  = trim( (string) ( $term['name'] ?? '' ) );
				$slug  = trim( (string) ( $term['slug'] ?? '' ) );
				$count = (int) ( $term['count'] ?? 0 );
				if ( '' === $name || '' === $slug || ( $counted && $count < 1 ) || in_array( $slug, $exclude, true ) ) {
					continue;
				}

				$i      = count( $rows );
				$rows[] = array(
					'taxonomy' => $taxonomy,
					'name'     => $name,
					'slug'     => $slug,
					'count'    => $count,
					'url'      => (string) ( $term['url'] ?? '' ),
					'stats'    => (string) ( $term['stats'] ?? '' ),
				);
				if ( null !== $years ) {
					$rows[ $i ]['year_name'] = (string) ( $term['year_name'] ?? '' );
				}
				++$added;

				$names = array_merge( array( $name ), array_map( 'strval', (array) ( $term['aliases'] ?? array() ) ) );
				foreach ( self::phrased( array_merge( $names, array( $slug ) ), $phrases ) as $text ) {
					$key = self::key( $text, $fold );
					if ( strlen( $key ) >= self::MIN_EXACT ) {
						$exact[ $key ][ $i ] = $count;
					}
				}

				foreach ( $family ? self::phrased( $names, $phrases ) : array() as $text ) {
					foreach ( self::leading_keys( self::normalize( $text, $fold ), $stopwords ) as $key ) {
						$wide[ $key ][ $i ] = $count;
					}
				}
			}

			if ( 0 === $added ) {
				continue;
			}

			$meta[ $taxonomy ] = array(
				'tab'   => (string) ( $group['tab'] ?? '' ),
				'icon'  => (string) ( $group['icon'] ?? $group['tab'] ?? '' ),
				'label' => (string) ( $group['label'] ?? '%s' ),
			);
			if ( null !== $years ) {
				$meta[ $taxonomy ]['years'] = $years;
			}

			$max = max( 1, (int) ( $group['limit'] ?? self::GROUP_LIMIT ) );
			foreach ( array_unique( array_merge( array_keys( $exact ), array_keys( $wide ) ) ) as $key ) {
				$key  = (string) $key;
				$best = self::ranked( $exact[ $key ] ?? array() );
				foreach ( self::ranked( $wide[ $key ] ?? array() ) as $i ) {
					if ( ! in_array( $i, $best, true ) ) {
						$best[] = $i;
					}
				}
				$found[ $key ] = array_merge( $found[ $key ] ?? array(), array_slice( $best, 0, $max ) );
			}
		}

		return array(
			'terms'  => $rows,
			'keys'   => $found,
			'groups' => $meta,
			'limit'  => max( 1, $limit ),
		);
	}

	/**
	 * The rows a search term finds, best first: on one tab if asked (or every
	 * tab, when that one has none), at most the lookup's limit.
	 *
	 * A search with no rows of its own may still name a year: four digits at
	 * either end ("new shows 2025", "2025 new shows"), or alone ("2025").
	 * Then only rows in a group with `years` count, the year must be in its
	 * range, and the row reads its year_name and goes to that year's page:
	 * the group's url with the year, then the row's slug ("overview" adds
	 * nothing). The year alone finds the overview rows.
	 *
	 * @param string        $q      Search term.
	 * @param array         $lookup From lookup().
	 * @param callable|null $fold   Accent fold, or null for none.
	 * @param string|null   $tab    Rows for this results tab first, or null for all.
	 * @return array<int, array{taxonomy: string, tab: string, icon: string, label: string, name: string, slug: string, count: int, url: string, stats: string}>
	 */
	public static function find( string $q, array $lookup, ?callable $fold = null, ?string $tab = null ): array {
		$key = self::key( $q, $fold );
		if ( '' === $key ) {
			return array();
		}

		$year = null;
		$list = $lookup['keys'][ $key ] ?? null;
		if ( ! is_array( $list ) ) {
			$split = self::year_split( $key );
			if ( null === $split ) {
				return array();
			}
			[ $year, $rest ] = $split;
			$list            = '' === $rest ? self::overviews( $lookup ) : ( $lookup['keys'][ $rest ] ?? null );
			if ( ! is_array( $list ) ) {
				return array();
			}
		}

		$limit = max( 1, (int) ( $lookup['limit'] ?? self::LIMIT ) );
		$out   = array();
		foreach ( $list as $i ) {
			$row = $lookup['terms'][ $i ] ?? null;
			if ( ! is_array( $row ) ) {
				continue;
			}
			$group = (array) ( $lookup['groups'][ $row['taxonomy'] ?? '' ] ?? array() );
			$where = (string) ( $group['tab'] ?? '' );
			if ( null !== $tab && $tab !== $where ) {
				continue;
			}
			$label = sprintf( (string) ( $group['label'] ?? '%s' ), (string) $row['name'] );
			$url   = (string) ( $row['url'] ?? '' );
			if ( null !== $year ) {
				$years = (array) ( $group['years'] ?? array() );
				if ( array() === $years || $year < (int) $years['min'] || $year > (int) $years['max'] ) {
					continue;
				}
				$slug  = (string) ( $row['slug'] ?? '' );
				$label = sprintf( (string) ( $row['year_name'] ?? '' ), $year );
				$url   = sprintf( (string) $years['url'], $year ) . ( 'overview' === $slug ? '' : $slug . '/' );
			}
			$out[] = array(
				'taxonomy' => (string) ( $row['taxonomy'] ?? '' ),
				'tab'      => $where,
				'icon'     => (string) ( $group['icon'] ?? $where ),
				'label'    => $label,
				'name'     => (string) $row['name'],
				'slug'     => (string) ( $row['slug'] ?? '' ),
				'count'    => (int) ( $row['count'] ?? 0 ),
				'url'      => $url,
				'stats'    => (string) ( $row['stats'] ?? '' ),
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		// Nothing on the tab asked for: the other tabs' rows rather than none.
		if ( null !== $tab && array() === $out ) {
			return self::find( $q, $lookup, $fold );
		}

		return $out;
	}

	/**
	 * Family keys for one name: its leading words, compacted, short of the
	 * whole name. Too short or a lone stopword: none. Public so Term_Alias
	 * can warn about them before an alias is saved (#880).
	 *
	 * @param string   $normal    normalize()d name.
	 * @param string[] $stopwords Leading words that are never a family alone.
	 * @return string[]
	 */
	public static function leading_keys( string $normal, array $stopwords ): array {
		$words = explode( ' ', $normal );
		$total = count( $words );
		$out   = array();
		for ( $n = 1; $n < $total; $n++ ) {
			$lead = array_slice( $words, 0, $n );
			if ( 1 === $n && in_array( $lead[0], $stopwords, true ) ) {
				continue;
			}
			$key = implode( '', $lead );
			if ( strlen( $key ) >= self::MIN_FAMILY ) {
				$out[] = $key;
			}
		}

		return $out;
	}

	/**
	 * A group's year range and url, or null when it takes no year.
	 *
	 * @param mixed $years The group's `years`.
	 * @return array{min: int, max: int, url: string}|null
	 */
	private static function years( $years ): ?array {
		if ( ! is_array( $years ) || ! isset( $years['min'], $years['max'], $years['url'] ) ) {
			return null;
		}

		return array(
			'min' => (int) $years['min'],
			'max' => (int) $years['max'],
			'url' => (string) $years['url'],
		);
	}

	/**
	 * A compact key with four digits at the start or end: the year and the
	 * rest ('' for a year alone). Never a longer number ("12025").
	 *
	 * @param string $key Compact key.
	 * @return array{0: int, 1: string}|null
	 */
	private static function year_split( string $key ): ?array {
		if ( preg_match( '/^(\d{4})(\D.*)?$/', $key, $m ) ) {
			return array( (int) $m[1], (string) ( $m[2] ?? '' ) );
		}
		if ( preg_match( '/^(.*\D)(\d{4})$/', $key, $m ) ) {
			return array( (int) $m[2], (string) $m[1] );
		}

		return null;
	}

	/**
	 * The overview rows a year alone finds: rows named "overview" in a group
	 * that takes a year.
	 *
	 * @param array $lookup From lookup().
	 * @return int[]
	 */
	private static function overviews( array $lookup ): array {
		$out = array();
		foreach ( (array) ( $lookup['terms'] ?? array() ) as $i => $row ) {
			if ( is_array( $row ) && 'overview' === ( $row['slug'] ?? '' ) && isset( $lookup['groups'][ $row['taxonomy'] ?? '' ]['years'] ) ) {
				$out[] = (int) $i;
			}
		}

		return $out;
	}

	/**
	 * Each text in every phrase template, or the texts as they are when there
	 * are no templates.
	 *
	 * @param string[] $texts   Names, slugs or aliases.
	 * @param string[] $phrases Templates with %s.
	 * @return string[]
	 */
	private static function phrased( array $texts, array $phrases ): array {
		if ( array() === $phrases ) {
			return $texts;
		}
		$out = array();
		foreach ( $phrases as $phrase ) {
			foreach ( $texts as $text ) {
				$out[] = str_replace( '%s', $text, $phrase );
			}
		}

		return $out;
	}

	/**
	 * Row indexes by count, most first; ties keep their order.
	 *
	 * @param array<int, int> $counts Index => count.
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
