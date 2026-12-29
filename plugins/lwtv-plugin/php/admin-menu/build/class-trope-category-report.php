<?php
/**
 * Name: Trope Category Report
 * Description: Pure transform behind the Trope Categories admin page (#910).
 *
 * Takes every lez_tropes term with its raw stored category and returns the
 * rows, totals and gap count the page prints. Categories resolve exactly as
 * scoring resolves them (Trope_Categories::resolve()), so the page never
 * disagrees with the score.
 *
 * - Rows: most shows first, then by name.
 * - Totals and the gap count cover every trope, whatever the filter.
 * - A gap is an N/A trope used by GAP_THRESHOLD shows or more. `none` is never
 *   a gap: N/A is right for "no tropes".
 * - own_rule marks the slugs whose effect on the score goes beyond their
 *   category. The template writes the words.
 *
 * Admin_Menu\Trope_Categories_Page reads the terms and hands them in.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\CPTs\Shows\Scoring\Trope_Categories;

class Trope_Category_Report {

	/**
	 * Shows an N/A trope needs before it's flagged as needing a category.
	 */
	const GAP_THRESHOLD = 50;

	/**
	 * Slugs scored by a rule of their own, and the key the template labels.
	 */
	const OWN_RULE = array(
		'dead-queers'  => 'death',
		'happy-ending' => 'happy',
		'none'         => 'none',
	);

	/**
	 * Filter value for every category.
	 */
	const ALL = 'all';

	/**
	 * Build the page.
	 *
	 * @param list<array{term_id: int, name: string, slug: string, count: int, stored: ?string}> $terms  Every trope; `stored` is the raw META_KEY value, or null without a row.
	 * @param string                                                                              $filter A category, or anything else for all.
	 * @return array{filter: string, totals: array<string, int>, gaps: int, rows: list<array{term_id: int, name: string, slug: string, count: int, category: string, source: string, gap: bool, own_rule: ?string}>}
	 */
	public static function build( array $terms, string $filter ): array {
		$filter = in_array( $filter, Trope_Categories::CATEGORIES, true ) ? $filter : self::ALL;
		$totals = array( self::ALL => 0 ) + array_fill_keys( Trope_Categories::CATEGORIES, 0 );
		$rows   = array();

		foreach ( $terms as $term ) {
			$slug     = (string) $term['slug'];
			$stored   = $term['stored'];
			$count    = (int) $term['count'];
			$category = Trope_Categories::resolve( array( $slug => $stored ) )[ $slug ];

			++$totals[ self::ALL ];
			++$totals[ $category ];

			$rows[] = array(
				'term_id'  => (int) $term['term_id'],
				'name'     => (string) $term['name'],
				'slug'     => $slug,
				'count'    => $count,
				'category' => $category,
				'source'   => ( null === $stored || '' === $stored ) ? 'default' : 'stored',
				'gap'      => Trope_Categories::DEFAULT === $category && 'none' !== $slug && $count >= self::GAP_THRESHOLD,
				'own_rule' => self::OWN_RULE[ $slug ] ?? null,
			);
		}

		$gaps = count( array_filter( $rows, static fn( array $row ): bool => $row['gap'] ) );

		if ( self::ALL !== $filter ) {
			$rows = array_values( array_filter( $rows, static fn( array $row ): bool => $row['category'] === $filter ) );
		}

		usort(
			$rows,
			static fn( array $a, array $b ): int => ( $b['count'] <=> $a['count'] ) ?: strnatcasecmp( $a['name'], $b['name'] )
		);

		return array(
			'filter' => $filter,
			'totals' => $totals,
			'gaps'   => $gaps,
			'rows'   => $rows,
		);
	}
}
