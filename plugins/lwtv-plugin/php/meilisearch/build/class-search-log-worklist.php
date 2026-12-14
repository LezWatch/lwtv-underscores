<?php
/**
 * Name: Search Log Worklist
 * Description: Turns grouped search log rows into the admin's list of failed
 * searches to review: one item per term, sorted into a group, with dismissed
 * terms held back.
 *
 * Pure: no WordPress, no I/O. Inputs come from $wpdb, so numbers arrive as
 * strings and times as UTC `Y-m-d H:i:s`.
 *
 * Groups:
 * - elsewhere: found nothing in a scope, but another scope found it (often a
 *   missing show, or a network or genre searched as a show).
 * - never:     found nothing in any scope it was searched in.
 * - noise:     fewer than MIN_LETTERS letters (digits, symbols, stray keys).
 *
 * Dismissals are per term and scope: a dismissed scope's failures are held
 * back until that scope fails again more than RESURFACE_DAYS after it was
 * dismissed. A term shows while any of its failing scopes isn't held back.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Worklist {

	/**
	 * A dismissed scope of a term comes back when it fails again more than
	 * this many days after it was dismissed.
	 */
	const RESURFACE_DAYS = 30;

	/**
	 * A term with fewer letters than this is noise.
	 */
	const MIN_LETTERS = 3;

	/**
	 * The groups, in the order the screen shows them.
	 */
	const GROUPS = array( 'elsewhere', 'never', 'noise' );

	/**
	 * Leading articles dropped from a key, so "The Hunting Wives" and
	 * "Hunting wives" are one term. English only: search terms mostly are.
	 */
	const ARTICLES = array( 'the', 'a', 'an' );

	/**
	 * The key a term is merged, compared and dismissed by: lowercase, spacing
	 * and punctuation folded (Search_Log_Mask::fold(), without accent
	 * stripping), and one leading article dropped. A term of only punctuation
	 * folds to nothing, so it keys on itself, lowercased and trimmed.
	 *
	 * @param string $term Term.
	 * @return string
	 */
	public static function key( string $term ): string {
		return self::keys_of( $term )[0];
	}

	/**
	 * Every key a term has had: key() first, then the key from before leading
	 * articles were dropped when that differs. Dismissals stored under the
	 * older key are undone by it.
	 *
	 * @param string $term Term.
	 * @return string[] One or two keys.
	 */
	public static function keys_of( string $term ): array {
		$folded = Search_Log_Mask::fold( $term );
		if ( '' === $folded ) {
			return array( trim( (string) preg_replace( '/\s+/u', ' ', mb_strtolower( $term, 'UTF-8' ) ) ) );
		}

		$key = (string) preg_replace( '/^(?:' . implode( '|', self::ARTICLES ) . ') (?=\S)/u', '', $folded );

		return $key === $folded ? array( $key ) : array( $key, $folded );
	}

	/**
	 * Build the worklist.
	 *
	 * @param array $rows    Rows grouped by term and scope, each
	 *                       {query_term, index_scope, zero, hit_searches, avg_hits, last_zero_at}:
	 *                       zero and hit_searches count non-fallback searches with no hits and
	 *                       with hits; avg_hits averages the searches with hits (null when none);
	 *                       last_zero_at is the latest zero-hit search (null when none).
	 * @param array $options {
	 *     Optional.
	 *
	 *     @type string[] $previous  Terms that failed in the previous period.
	 *     @type array    $dismissed Rows of {term (any spelling), scope, dismissed_at (UTC `Y-m-d H:i:s`)}.
	 * }
	 * @return array{items: array, counts: array{all:int, elsewhere:int, never:int, noise:int}, dismissed: int}
	 *     Each item is {term, key, variants: string[], group, searches,
	 *     scopes: [{scope, searches}], found_in: [{scope, avg_hits}], new: bool,
	 *     last_zero_at: string, google_url: string}, counting only the scopes not
	 *     held back. variants are the term's other failed spellings, most searched
	 *     first. dismissed counts the held-back term scopes.
	 */
	public static function build( array $rows, array $options = array() ): array {
		$previous  = self::keys( $options['previous'] ?? array() );
		$dismissed = array();
		foreach ( (array) ( $options['dismissed'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key   = self::key( (string) ( $row['term'] ?? '' ) );
			$scope = (string) ( $row['scope'] ?? '' );
			// Two stored keys can fold to one (from before articles were
			// dropped): the latest dismissal counts. UTC strings compare.
			$dismissed[ $key ][ $scope ] = max( $dismissed[ $key ][ $scope ] ?? '', (string) ( $row['dismissed_at'] ?? '' ) );
		}

		$terms = self::merge( $rows );

		$items  = array();
		$counts = array_fill_keys( self::GROUPS, 0 );
		$held   = 0;

		foreach ( $terms as $key => $term ) {
			$scopes = array();
			$last   = '';
			foreach ( $term['zero_scopes'] as $scope ) {
				$at = $dismissed[ $key ][ $scope['scope'] ] ?? null;
				if ( null !== $at && ! self::resurfaced( $at, $scope['last_zero_at'] ) ) {
					++$held;
					continue;
				}
				$scopes[] = array(
					'scope'    => $scope['scope'],
					'searches' => $scope['searches'],
				);
				// UTC `Y-m-d H:i:s` compares correctly as a string.
				$last = max( $last, $scope['last_zero_at'] );
			}

			if ( array() === $scopes ) {
				continue;
			}

			$group = self::group( $term );
			++$counts[ $group ];

			$items[] = array(
				'term'         => $term['term'],
				'key'          => $key,
				'variants'     => $term['variants'],
				'group'        => $group,
				'searches'     => (int) array_sum( array_column( $scopes, 'searches' ) ),
				'scopes'       => $scopes,
				'found_in'     => 'elsewhere' === $group ? $term['found_in'] : array(),
				'new'          => ! isset( $previous[ $key ] ),
				'last_zero_at' => $last,
				'google_url'   => Search_Log_Google::url( $term['term'], array_column( $scopes, 'scope' ) ),
			);
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				return array( $b['searches'], $a['key'] ) <=> array( $a['searches'], $b['key'] );
			}
		);

		return array(
			'items'     => $items,
			'counts'    => array( 'all' => $counts['elsewhere'] + $counts['never'] ) + $counts,
			'dismissed' => $held,
		);
	}

	/**
	 * Merge the rows of each term: every spelling and every scope.
	 *
	 * @param array $rows SQL rows.
	 * @return array Key => {term, variants, zero_scopes: [{scope, searches, last_zero_at}], found_in},
	 *     zero_scopes most searched first.
	 */
	private static function merge( array $rows ): array {
		$terms = array();

		foreach ( $rows as $row ) {
			$raw = (string) ( $row['query_term'] ?? '' );
			$key = self::key( $raw );
			// A masked term is a dead name: never shown, never counted.
			if ( '' === $key || Search_Log_Mask::PLACEHOLDER === $raw ) {
				continue;
			}

			$scope = (string) ( $row['index_scope'] ?? '' );
			$zero  = (int) ( $row['zero'] ?? 0 );
			$hits  = (int) ( $row['hit_searches'] ?? 0 );
			$last  = isset( $row['last_zero_at'] ) ? (string) $row['last_zero_at'] : '';

			if ( ! isset( $terms[ $key ] ) ) {
				$terms[ $key ] = array(
					'spellings' => array(),
					'zero'      => array(),
					'last'      => array(),
					'hits'      => array(),
				);
			}
			$terms[ $key ]['spellings'][ $raw ] = ( $terms[ $key ]['spellings'][ $raw ] ?? 0 ) + $zero;
			if ( $zero > 0 ) {
				$terms[ $key ]['zero'][ $scope ] = ( $terms[ $key ]['zero'][ $scope ] ?? 0 ) + $zero;
				// UTC `Y-m-d H:i:s` compares correctly as a string.
				$terms[ $key ]['last'][ $scope ] = max( $terms[ $key ]['last'][ $scope ] ?? '', $last );
			}
			if ( $hits > 0 ) {
				$avg                               = isset( $row['avg_hits'] ) ? (float) $row['avg_hits'] : 0.0;
				$terms[ $key ]['hits'][ $scope ][] = array( $hits, $avg );
			}
		}

		$out = array();
		foreach ( $terms as $key => $term ) {
			// The spelling with the most failed searches; the first one seen on a tie.
			$spelling = (string) array_search( max( $term['spellings'] ), $term['spellings'], true );
			$variants = self::variants( $term['spellings'], $spelling );

			arsort( $term['zero'] );
			$zero_scopes = array();
			foreach ( $term['zero'] as $scope => $n ) {
				$zero_scopes[] = array(
					'scope'        => (string) $scope,
					'searches'     => $n,
					'last_zero_at' => $term['last'][ $scope ],
				);
			}

			$found_in = array();
			foreach ( $term['hits'] as $scope => $groups ) {
				if ( isset( $term['zero'][ $scope ] ) ) {
					continue;
				}
				$found_in[] = array(
					'scope'    => (string) $scope,
					'avg_hits' => self::weighted_average( $groups ),
				);
			}

			$out[ $key ] = array(
				'term'        => $spelling,
				'variants'    => $variants,
				'zero_scopes' => $zero_scopes,
				'found_in'    => $found_in,
			);
		}

		return $out;
	}

	/**
	 * A term's other failed spellings, most searched first, leaving out the
	 * label and listing spellings that differ only by case once.
	 *
	 * @param array  $spellings Spelling => failed searches.
	 * @param string $label     The spelling shown.
	 * @return string[]
	 */
	private static function variants( array $spellings, string $label ): array {
		// Stable since PHP 8: a tie keeps the first spelling seen.
		arsort( $spellings );

		$seen = array( mb_strtolower( $label, 'UTF-8' ) => true );
		$out  = array();
		foreach ( $spellings as $spelling => $n ) {
			$spelling = (string) $spelling;
			$lower    = mb_strtolower( $spelling, 'UTF-8' );
			if ( $n < 1 || isset( $seen[ $lower ] ) ) {
				continue;
			}
			$seen[ $lower ] = true;
			$out[]          = $spelling;
		}

		return $out;
	}

	/**
	 * The group a merged term belongs to.
	 *
	 * @param array $term Merged term.
	 * @return string One of self::GROUPS.
	 */
	private static function group( array $term ): string {
		if ( preg_match_all( '/\p{L}/u', $term['term'] ) < self::MIN_LETTERS ) {
			return 'noise';
		}

		return array() === $term['found_in'] ? 'never' : 'elsewhere';
	}

	/**
	 * Whether a dismissed scope has failed again after the hold.
	 *
	 * @param string $dismissed_at UTC `Y-m-d H:i:s`.
	 * @param string $last_zero_at UTC `Y-m-d H:i:s`, or ''.
	 * @return bool
	 */
	private static function resurfaced( string $dismissed_at, string $last_zero_at ): bool {
		$utc = new \DateTimeZone( 'UTC' );

		try {
			$until = ( new \DateTimeImmutable( $dismissed_at, $utc ) )->modify( '+' . self::RESURFACE_DAYS . ' days' );
			$last  = '' === $last_zero_at ? null : new \DateTimeImmutable( $last_zero_at, $utc );
		} catch ( \Exception $e ) {
			// An unreadable date keeps the term hidden rather than nagging.
			return false;
		}

		return null !== $last && $last > $until;
	}

	/**
	 * Average hits over several spellings' groups, weighted by searches.
	 *
	 * @param array $groups List of [searches, avg_hits].
	 * @return float One decimal.
	 */
	private static function weighted_average( array $groups ): float {
		$searches = 0;
		$hits     = 0.0;
		foreach ( $groups as list( $n, $avg ) ) {
			$searches += $n;
			$hits     += $n * $avg;
		}

		return $searches > 0 ? round( $hits / $searches, 1 ) : 0.0;
	}

	/**
	 * Fold a list of terms into a set of keys.
	 *
	 * @param mixed $terms Terms.
	 * @return array Key => true.
	 */
	private static function keys( $terms ): array {
		$out = array();
		foreach ( (array) $terms as $term ) {
			if ( is_string( $term ) && '' !== self::key( $term ) ) {
				$out[ self::key( $term ) ] = true;
			}
		}

		return $out;
	}
}
