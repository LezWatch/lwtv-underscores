<?php
/**
 * Trope category coverage: how many distinct shows carry at least one
 * trope from each of the good/maybe/bad/ploy buckets
 * (CPTs\Shows\Scoring\Trope_Categories::lists(), passed in).
 *
 * Takes the same object → slugs map as Intersection_Pairs, so tropes.php
 * fetches it once. Pure transform. See docs/statistics/pages.md#build-layer.
 *
 * @package LezWatch.TV
 */

namespace LWTV\Statistics\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Trope_Category_Coverage {

	/**
	 * Count shows-with-at-least-one-trope, per category.
	 *
	 * A show carrying tropes from multiple categories counts toward each
	 * of them — the four totals are independent, not a partition, so they
	 * are not expected to sum to the show count.
	 *
	 * @param array $object_terms [ object_id => [ slug, … ] ], any order.
	 * @param array $lists        [ category => slug[] ], as Trope_Categories::lists() returns.
	 * @return array [ 'good'=>int, 'maybe'=>int, 'bad'=>int, 'ploy'=>int ]
	 */
	public static function count( array $object_terms, array $lists ): array {
		$totals = array(
			'good'  => 0,
			'maybe' => 0,
			'bad'   => 0,
			'ploy'  => 0,
		);

		$category_slugs = self::four( $lists );

		foreach ( $object_terms as $slugs ) {
			$slugs = array_map( 'strval', (array) $slugs );
			if ( empty( $slugs ) ) {
				continue;
			}

			foreach ( $category_slugs as $category => $cat_slugs ) {
				if ( array_intersect( $slugs, $cat_slugs ) ) {
					++$totals[ $category ];
				}
			}
		}

		return $totals;
	}

	/**
	 * Which alignment categories each show touches, kept together per show
	 * rather than tallied independently like count() does.
	 *
	 * A show carrying both a "happy-ending" (good) and a "queerbashing"
	 * (bad) trope touches two categories, not one — count() would credit
	 * both totals and lose that they came from the same show. Keeping the
	 * per-show set lets a caller tell "pure" shows (exactly one category)
	 * apart from "mixed" ones (two or more). The output is also exactly the
	 * [ id => [ slug, … ] ] shape Intersection_Pairs::count_pairs() expects,
	 * so it can find the most common category *pairing* for free, just with
	 * category names standing in for trope slugs.
	 *
	 * @param array $object_terms [ object_id => [ slug, … ] ], any order.
	 * @param array $lists        [ category => slug[] ], as Trope_Categories::lists() returns.
	 * @return array [ object_id => [ 'good', 'bad', … ] ] deduped category names touched; objects touching none are omitted entirely.
	 */
	public static function category_sets( array $object_terms, array $lists ): array {
		$category_slugs = self::four( $lists );

		$sets = array();
		foreach ( $object_terms as $id => $slugs ) {
			$slugs = array_map( 'strval', (array) $slugs );
			if ( empty( $slugs ) ) {
				continue;
			}

			$touched = array();
			foreach ( $category_slugs as $category => $cat_slugs ) {
				if ( array_intersect( $slugs, $cat_slugs ) ) {
					$touched[] = $category;
				}
			}

			if ( ! empty( $touched ) ) {
				$sets[ $id ] = $touched;
			}
		}

		return $sets;
	}

	/**
	 * Split category_sets()' output into "pure" (exactly one category) vs
	 * "mixed" (two or more), with mixed's share of the two combined.
	 *
	 * @param array $category_sets Output of category_sets().
	 * @return array { 'pure' => int, 'mixed' => int, 'mixed_pct' => float } mixed_pct is 0.0 when pure+mixed is 0.
	 */
	public static function alignment_split( array $category_sets ): array {
		$pure  = 0;
		$mixed = 0;

		foreach ( $category_sets as $touched ) {
			if ( count( $touched ) >= 2 ) {
				++$mixed;
			} else {
				++$pure;
			}
		}

		$total = $pure + $mixed;

		return array(
			'pure'      => $pure,
			'mixed'     => $mixed,
			'mixed_pct' => ( $total > 0 ) ? round( ( $mixed / $total ) * 100, 1 ) : 0.0,
		);
	}

	/**
	 * The four scoring lists in a fixed order, empty when missing.
	 *
	 * @param array $lists [ category => slug[] ].
	 * @return array [ 'good' => slug[], 'maybe' => slug[], 'bad' => slug[], 'ploy' => slug[] ]
	 */
	private static function four( array $lists ): array {
		$four = array();
		foreach ( array( 'good', 'maybe', 'bad', 'ploy' ) as $category ) {
			$four[ $category ] = (array) ( $lists[ $category ] ?? array() );
		}
		return $four;
	}
}
