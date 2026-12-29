<?php
/**
 * Tests for Trope_Categories' pure helpers: resolving stored term meta into
 * a slug => category map (with the seed as fallback) and grouping a map
 * into the good/maybe/bad/ploy lists the score and stats read.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\CPTs;

use LWTV\CPTs\Shows\Scoring\Trope_Categories;
use PHPUnit\Framework\TestCase;

final class TropeCategoriesTest extends TestCase {

	public function test_missing_value_uses_seed(): void {
		$this->assertSame(
			array(
				'happy-ending' => 'good',
				'erasure'      => 'ploy',
			),
			Trope_Categories::resolve(
				array(
					'happy-ending' => null,
					'erasure'      => '',
				)
			)
		);
	}

	public function test_missing_value_not_in_seed_is_na(): void {
		$this->assertSame( array( 'literary-inspired' => 'na' ), Trope_Categories::resolve( array( 'literary-inspired' => null ) ) );
	}

	public function test_stored_value_wins_over_seed(): void {
		$this->assertSame( array( 'happy-ending' => 'bad' ), Trope_Categories::resolve( array( 'happy-ending' => 'bad' ) ) );
	}

	public function test_stored_na_wins_over_seed(): void {
		$this->assertSame( array( 'subtext' => 'na' ), Trope_Categories::resolve( array( 'subtext' => 'na' ) ) );
	}

	public function test_unknown_value_is_na(): void {
		$this->assertSame( array( 'coming-out' => 'na' ), Trope_Categories::resolve( array( 'coming-out' => 'excellent' ) ) );
	}

	public function test_lists_groups_and_drops_na(): void {
		$this->assertSame(
			array(
				'good'  => array( 'a', 'd' ),
				'maybe' => array(),
				'bad'   => array(),
				'ploy'  => array( 'c' ),
			),
			Trope_Categories::lists(
				array(
					'a' => 'good',
					'b' => 'na',
					'c' => 'ploy',
					'd' => 'good',
				)
			)
		);
	}

	public function test_seed_round_trips(): void {
		$slugs = array_merge( ...array_values( Trope_Categories::SEED ) );
		$this->assertSame(
			Trope_Categories::SEED,
			Trope_Categories::lists( Trope_Categories::resolve( array_fill_keys( $slugs, null ) ) )
		);
	}

	public function test_category_for_unknown_slug_is_na(): void {
		$this->assertSame( 'na', Trope_Categories::category_for( 'x', array() ) );
	}

	public function test_category_for_reads_the_map(): void {
		$this->assertSame( 'maybe', Trope_Categories::category_for( 'subtext', array( 'subtext' => 'maybe' ) ) );
	}

	public function test_field_value_without_a_row_shows_the_seed(): void {
		// ACF hands load_value its 'na' default when no row exists, so the
		// caller must decide on the row, not the value.
		$this->assertSame( 'maybe', Trope_Categories::field_value( 'coming-out', false, 'na' ) );
	}

	public function test_field_value_without_a_row_outside_the_seed_is_na(): void {
		$this->assertSame( 'na', Trope_Categories::field_value( 'literary-inspired', false, 'na' ) );
	}

	public function test_field_value_with_a_row_shows_it(): void {
		$this->assertSame( 'na', Trope_Categories::field_value( 'coming-out', true, 'na' ) );
	}

	public function test_field_value_with_garbage_shows_na(): void {
		// Otherwise the browser picks the first option, Good, and a save writes it.
		$this->assertSame( 'na', Trope_Categories::field_value( 'coming-out', true, 'excellent' ) );
	}

	public function test_changed_seeding_to_the_fallback_is_no_change(): void {
		// No row -> the seed value it already falls back to (the migration).
		$this->assertFalse( Trope_Categories::changed( 'coming-out', null, 'maybe' ) );
	}

	public function test_changed_no_row_to_a_different_value_is_a_change(): void {
		$this->assertTrue( Trope_Categories::changed( 'coming-out', null, 'bad' ) );
	}

	public function test_changed_same_value_is_no_change(): void {
		$this->assertFalse( Trope_Categories::changed( 'coming-out', 'maybe', 'maybe' ) );
	}

	public function test_changed_deleting_back_to_the_seed_is_no_change(): void {
		$this->assertFalse( Trope_Categories::changed( 'coming-out', 'maybe', null ) );
	}

	public function test_changed_deleting_a_non_seed_value_is_a_change(): void {
		// literary-inspired isn't in the seed, so deleting 'good' makes it 'na'.
		$this->assertTrue( Trope_Categories::changed( 'literary-inspired', 'good', null ) );
	}

	public function test_changed_garbage_to_na_is_no_change(): void {
		$this->assertFalse( Trope_Categories::changed( 'coming-out', 'excellent', 'na' ) );
	}

	public function test_changed_empty_string_reads_as_no_row(): void {
		$this->assertFalse( Trope_Categories::changed( 'coming-out', '', 'maybe' ) );
	}

	public function test_seed_uses_the_real_prison_and_background_slugs(): void {
		// The pre-8.3.0 lists said in-prison and background-queers, which no
		// term has, so those tropes never counted.
		$map = Trope_Categories::resolve(
			array(
				'prison'     => null,
				'background' => null,
			)
		);
		$this->assertSame( 'bad', $map['prison'] );
		$this->assertSame( 'ploy', $map['background'] );
	}

	public function test_seed_drops_the_slugs_no_term_has(): void {
		$slugs = array_merge( ...array_values( Trope_Categories::SEED ) );
		$this->assertNotContains( 'in-prison', $slugs );
		$this->assertNotContains( 'background-queers', $slugs );
	}
}
