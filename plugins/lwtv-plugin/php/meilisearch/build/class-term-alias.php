<?php
/**
 * Name: Term Alias
 * Description: Adds a failed search to a term's Other Names from Search → Analytics (#880).
 *
 * Pure. problem() says whether a search can be an alias at all; has(),
 * append() and remove() read and write the Other Names field
 * (lez_termsmeta_other_names: one per line or comma-separated, see
 * Term_Match::aliases()); conflicts(), leading() and phrased() are the
 * warnings the form shows before saving. Matching is Term_Match's own
 * (compact keys, the group's family and phrase rules), so a warning here
 * is exactly what search will do.
 *
 * The REST glue is Search_Analytics_Rest's alias routes.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Term_Alias {

	/**
	 * The search, trimmed, with each run of whitespace made one space.
	 *
	 * @param string $search Search term.
	 * @return string
	 */
	public static function clean( string $search ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $search ) );
	}

	/**
	 * Why a search can't be an alias, or '' when it can.
	 *
	 * - empty: nothing but spaces.
	 * - hidden: the masked-name placeholder, never a real search.
	 * - separator: a comma or a line break, which the field would split into
	 *   more than one alias.
	 * - short: under Term_Match::MIN_EXACT compact characters, so it could
	 *   never match.
	 *
	 * @param string        $alias Search term.
	 * @param callable|null $fold  Accent fold, or null for none.
	 * @return string
	 */
	public static function problem( string $alias, ?callable $fold = null ): string {
		$clean = self::clean( $alias );
		if ( '' === $clean ) {
			return 'empty';
		}
		if ( mb_strtolower( $clean, 'UTF-8' ) === Search_Log_Mask::PLACEHOLDER ) {
			return 'hidden';
		}
		if ( preg_match( '/[,\r\n]/', trim( $alias ) ) ) {
			return 'separator';
		}
		if ( strlen( Term_Match::key( $clean, $fold ) ) < Term_Match::MIN_EXACT ) {
			return 'short';
		}

		return '';
	}

	/**
	 * Whether the field already has the alias, by compact key ("non-binary" = "Non Binary").
	 *
	 * @param string        $raw   Field value.
	 * @param string        $alias Alias.
	 * @param callable|null $fold  Accent fold, or null for none.
	 * @return bool
	 */
	public static function has( string $raw, string $alias, ?callable $fold = null ): bool {
		$key = Term_Match::key( $alias, $fold );
		if ( '' === $key ) {
			return false;
		}
		foreach ( Term_Match::aliases( $raw ) as $existing ) {
			if ( Term_Match::key( $existing, $fold ) === $key ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The field with the alias on a line of its own at the end.
	 *
	 * @param string $raw   Field value.
	 * @param string $alias Alias, already clean().
	 * @return string
	 */
	public static function append( string $raw, string $alias ): string {
		$raw = rtrim( $raw );

		return '' === $raw ? $alias : $raw . self::eol( $raw ) . $alias;
	}

	/**
	 * The field without the alias (every entry with its compact key), the
	 * other entries left as they were laid out. Not there: unchanged.
	 *
	 * @param string        $raw   Field value.
	 * @param string        $alias Alias.
	 * @param callable|null $fold  Accent fold, or null for none.
	 * @return string
	 */
	public static function remove( string $raw, string $alias, ?callable $fold = null ): string {
		if ( ! self::has( $raw, $alias, $fold ) ) {
			return $raw;
		}

		$key   = Term_Match::key( $alias, $fold );
		$lines = array();
		foreach ( (array) preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line    = (string) $line;
			$entries = explode( ',', $line );
			$kept    = array_filter( $entries, static fn( $entry ) => Term_Match::key( (string) $entry, $fold ) !== $key );
			if ( count( $kept ) === count( $entries ) ) {
				$lines[] = $line;
			} elseif ( array() !== $kept ) {
				$lines[] = implode( ', ', array_map( 'trim', $kept ) );
			}
		}

		return rtrim( implode( self::eol( $raw ), $lines ) );
	}

	/**
	 * Every term the alias already finds by name, slug or alias, in any of
	 * the taxonomies, one entry per term (name before slug before alias).
	 *
	 * @param string                                          $alias  Alias.
	 * @param array<string, array<int, array<string, mixed>>> $groups Taxonomy => terms ({id, name, slug, aliases[]}).
	 * @param callable|null                                   $fold   Accent fold, or null for none.
	 * @return array<int, array{taxonomy: string, term_id: int, name: string, kind: string}>
	 */
	public static function conflicts( string $alias, array $groups, ?callable $fold = null ): array {
		$key = Term_Match::key( $alias, $fold );
		if ( '' === $key ) {
			return array();
		}

		$out = array();
		foreach ( $groups as $taxonomy => $terms ) {
			foreach ( (array) $terms as $term ) {
				if ( ! is_array( $term ) ) {
					continue;
				}
				$name = (string) ( $term['name'] ?? '' );
				$kind = '';
				if ( Term_Match::key( $name, $fold ) === $key ) {
					$kind = 'name';
				} elseif ( Term_Match::key( (string) ( $term['slug'] ?? '' ), $fold ) === $key ) {
					$kind = 'slug';
				} else {
					foreach ( (array) ( $term['aliases'] ?? array() ) as $existing ) {
						if ( Term_Match::key( (string) $existing, $fold ) === $key ) {
							$kind = 'alias';
							break;
						}
					}
				}
				if ( '' !== $kind ) {
					$out[] = array(
						'taxonomy' => (string) $taxonomy,
						'term_id'  => (int) ( $term['id'] ?? 0 ),
						'name'     => $name,
						'kind'     => $kind,
					);
				}
			}
		}

		return $out;
	}

	/**
	 * The leading words of a phrase alias that would find the term on their
	 * own ("mujer trans" makes "mujer" a key), by the group's family rule.
	 * None for a one-word alias, or a group without families or with phrases.
	 *
	 * @param string               $alias Alias.
	 * @param array<string, mixed> $group A Term_Groups::all() entry.
	 * @param callable|null        $fold  Accent fold, or null for none.
	 * @return string[]
	 */
	public static function leading( string $alias, array $group, ?callable $fold = null ): array {
		if ( false === ( $group['family'] ?? true ) || array() !== (array) ( $group['phrases'] ?? array() ) ) {
			return array();
		}

		$normal = Term_Match::normalize( $alias, $fold );
		$keys   = Term_Match::leading_keys( $normal, array_map( 'strval', (array) ( $group['stopwords'] ?? array() ) ) );
		$words  = explode( ' ', $normal );
		$total  = count( $words );
		$out    = array();
		for ( $n = 1; $n < $total; $n++ ) {
			$lead = array_slice( $words, 0, $n );
			if ( in_array( implode( '', $lead ), $keys, true ) ) {
				$out[] = implode( ' ', $lead );
			}
		}

		return $out;
	}

	/**
	 * How the alias is searched in a group that matches only in phrases
	 * (trigger levels: "alto" works as "alto trigger warning"), or [] for
	 * a group that takes it alone.
	 *
	 * @param string               $alias Alias.
	 * @param array<string, mixed> $group A Term_Groups::all() entry.
	 * @return string[]
	 */
	public static function phrased( string $alias, array $group ): array {
		$out = array();
		foreach ( (array) ( $group['phrases'] ?? array() ) as $phrase ) {
			$out[] = str_replace( '%s', $alias, (string) $phrase );
		}

		return $out;
	}

	/**
	 * The field's line break: \r\n if it already uses it (a browser's
	 * textarea), else \n.
	 *
	 * @param string $raw Field value.
	 * @return string
	 */
	private static function eol( string $raw ): string {
		return str_contains( $raw, "\r\n" ) ? "\r\n" : "\n";
	}
}
