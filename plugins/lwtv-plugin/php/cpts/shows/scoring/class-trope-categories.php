<?php
/**
 * Name: Trope Categories
 * Description: Pure helpers for the good/maybe/bad/ploy trope categories.
 * Each lez_tropes term stores its category in META_KEY (set by
 * administrators only; see docs/scoring/show-score.md). The show score
 * (Calculations::show_tropes_score()) and the Statistics layer both read
 * the categories through CPTs\Shows\Trope_Category_Store, which hands the
 * stored values to resolve() and lists() below.
 */

namespace LWTV\CPTs\Shows\Scoring;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Trope_Categories {

	/**
	 * Term meta key holding a trope's category.
	 */
	const META_KEY = 'lez_termsmeta_trope_category';

	/**
	 * ACF field key for META_KEY.
	 */
	const FIELD_KEY = 'field_lwtv_tropes_category';

	/**
	 * Every value META_KEY may hold.
	 */
	const CATEGORIES = array( 'good', 'bad', 'maybe', 'ploy', 'na' );

	/**
	 * A trope that counts toward no category.
	 */
	const DEFAULT = 'na';

	/**
	 * The categories as they were hard-coded before 8.3.0.
	 *
	 * A trope with no stored category falls back to this, so scores are the
	 * same whether or not `wp lwtv migrate tropecategories` has run. It is
	 * also what that migration writes.
	 *
	 * Two slugs are corrected from those lists: they said `in-prison` and
	 * `background-queers`, which no term has, so In Prison (`prison`) and
	 * Background Queers (`background`) never counted until 8.3.0.
	 *
	 * - good:  always good.
	 * - maybe: good, unless the show has Queer-for-Ratings.
	 * - bad:   always bad. dead-queers is Bad but untallied: see
	 *          Show_Tropes::UNTALLIED (#910).
	 * - ploy:  sketchy.
	 */
	const SEED = array(
		'good'  => array( 'happy-ending', 'everyones-queer' ),
		'maybe' => array( 'big-queer-wedding', 'coming-out', 'subtext' ),
		'bad'   => array( 'queerbashing', 'prison', 'queerbaiting', 'big-bad-queers', 'dead-queers' ),
		'ploy'  => array( 'queer-for-ratings', 'queer-laughs', 'happy-then-not', 'erasure', 'queer-of-the-week', 'background' ),
	);

	/**
	 * Turn stored meta values into a category per slug.
	 *
	 * @param array $stored [ slug => raw META_KEY value, or null when the term has none ].
	 * @return array [ slug => category ] for every slug given. A missing or
	 *               empty value takes the slug's SEED category (or DEFAULT);
	 *               a value outside CATEGORIES counts as DEFAULT.
	 */
	public static function resolve( array $stored ): array {
		$seed = self::seed_map();
		$map  = array();

		foreach ( $stored as $slug => $value ) {
			$slug  = (string) $slug;
			$value = (string) $value;

			if ( '' === $value ) {
				$map[ $slug ] = $seed[ $slug ] ?? self::DEFAULT;
			} elseif ( in_array( $value, self::CATEGORIES, true ) ) {
				$map[ $slug ] = $value;
			} else {
				$map[ $slug ] = self::DEFAULT;
			}
		}

		return $map;
	}

	/**
	 * Group a slug => category map into the four scoring lists.
	 *
	 * @param array $map [ slug => category ], as resolve() returns.
	 * @return array [ 'good' => string[], 'maybe' => string[], 'bad' => string[], 'ploy' => string[] ],
	 *               slugs in input order; DEFAULT tropes are left out.
	 */
	public static function lists( array $map ): array {
		$lists = array_fill_keys( array_keys( self::SEED ), array() );

		foreach ( $map as $slug => $category ) {
			if ( isset( $lists[ $category ] ) ) {
				$lists[ $category ][] = (string) $slug;
			}
		}

		return $lists;
	}

	/**
	 * Look up which category a trope slug belongs to.
	 *
	 * @param string $slug Trope term slug.
	 * @param array  $map  [ slug => category ], as resolve() returns.
	 * @return string One of CATEGORIES; DEFAULT when the slug isn't in the map.
	 */
	public static function category_for( string $slug, array $map ): string {
		return $map[ $slug ] ?? self::DEFAULT;
	}

	/**
	 * The value the Trope Category field should show for a trope.
	 *
	 * ACF fills in the field's 'na' default before acf/load_value runs, so a
	 * trope with no stored row would show N/A and an admin's first save
	 * would write it. Deciding on whether the row exists gives the same
	 * answer resolve() gives the score.
	 *
	 * @param string $slug    Trope term slug.
	 * @param bool   $has_row Whether the term has a META_KEY row.
	 * @param string $stored  The value ACF loaded (its default when there is no row).
	 * @return string One of CATEGORIES.
	 */
	public static function field_value( string $slug, bool $has_row, string $stored ): string {
		return self::resolve( array( $slug => $has_row ? $stored : null ) )[ $slug ];
	}

	/**
	 * Whether a write changes the trope's effective category.
	 *
	 * Compares what the score sees before and after, not the raw values, so
	 * seeding a trope with its own fallback or deleting a value that equals
	 * the seed isn't a change (#909).
	 *
	 * @param string      $slug      Trope term slug.
	 * @param string|null $old_value Stored value before the write; null when there was no row.
	 * @param string|null $new_value Stored value after the write; null when the row is deleted.
	 * @return bool
	 */
	public static function changed( string $slug, ?string $old_value, ?string $new_value ): bool {
		$before = self::resolve( array( $slug => $old_value ) )[ $slug ];
		$after  = self::resolve( array( $slug => $new_value ) )[ $slug ];

		return $before !== $after;
	}

	/**
	 * SEED as [ slug => category ].
	 *
	 * @return array
	 */
	private static function seed_map(): array {
		$map = array();
		foreach ( self::SEED as $category => $slugs ) {
			foreach ( $slugs as $slug ) {
				$map[ $slug ] = $category;
			}
		}
		return $map;
	}
}
