<?php
/**
 * Tests for Show_Tropes, the pure extraction of show_tropes_score()'s math.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\CPTs;

use LWTV\CPTs\Shows\Scoring\Show_Tropes;
use LWTV\CPTs\Shows\Scoring\Trope_Categories;
use PHPUnit\Framework\TestCase;

final class ShowTropesTest extends TestCase {

	public function test_no_tropes_at_all_scores_eighty(): void {
		$this->assertSame( 80.0, Show_Tropes::score( array(), false, 0, Trope_Categories::SEED ) );
	}

	public function test_the_none_slug_scores_eighty_even_alongside_other_tropes(): void {
		$this->assertSame( 80.0, Show_Tropes::score( array( 'none', 'dead-queers' ), true, 0, Trope_Categories::SEED ) );
	}

	public function test_tropes_present_but_uncategorized_score_seventy(): void {
		// 'literary-inspired' is a real, purely descriptive trope slug that is
		// in none of GOOD/MAYBE/BAD/PLOY.
		$this->assertSame( 70.0, Show_Tropes::score( array( 'literary-inspired' ), false, 0, Trope_Categories::SEED ) );
	}

	public function test_only_maybe_tropes_score_full_marks(): void {
		// good=0 maybe=2 bad=0 ploy=0, any=2, base=2 => (2/2)*100 = 100.
		$this->assertSame( 100.0, Show_Tropes::score( array( 'coming-out', 'subtext' ), false, 0, Trope_Categories::SEED ) );
	}

	public function test_bad_tropes_outweighing_good_floor_at_zero(): void {
		// any=1 base=-1, not > 0, so score is 0 rather than negative.
		$this->assertSame( 0.0, Show_Tropes::score( array( 'queerbashing' ), false, 0, Trope_Categories::SEED ) );
	}

	public function test_intersectionality_bonus_is_added_and_capped_at_fifteen(): void {
		// base score 0 (one bad, one maybe cancel out) + min(5*3, 15) = 15.
		$this->assertSame( 15.0, Show_Tropes::score( array( 'queerbashing', 'coming-out' ), false, 5, Trope_Categories::SEED ) );
	}

	public function test_death_without_happy_ending_cuts_the_score_by_a_third(): void {
		// maybe=1 => score 100, dead-queers present, no happy-ending => *0.66.
		$this->assertSame( 66.0, Show_Tropes::score( array( 'coming-out', 'dead-queers' ), false, 0, Trope_Categories::SEED ) );
	}

	public function test_death_with_happy_ending_cuts_the_score_by_a_quarter(): void {
		// happy-ending is itself a GOOD trope: good=1 => score 100, dead-queers
		// present, happy-ending present => *0.75.
		$this->assertSame( 75.0, Show_Tropes::score( array( 'happy-ending', 'dead-queers' ), false, 0, Trope_Categories::SEED ) );
	}

	public function test_death_override_cancels_the_death_deduction(): void {
		$this->assertSame( 100.0, Show_Tropes::score( array( 'coming-out', 'dead-queers' ), true, 0, Trope_Categories::SEED ) );
	}

	public function test_the_none_slug_does_not_protect_against_the_death_deduction(): void {
		// 'none' short-circuits to 80, but does not short-circuit the death
		// deduction that applies afterward: 80 * 0.66 = 52.8 (compared with a
		// delta to tolerate float rounding, unlike this file's other cases
		// where the multiplication happens to land on an exact float).
		$this->assertEqualsWithDelta( 52.8, Show_Tropes::score( array( 'none', 'dead-queers' ), false, 0, Trope_Categories::SEED ), PHP_FLOAT_EPSILON * 100 );
	}

	public function test_lists_drive_the_tally(): void {
		// A slug outside the seed counts as good when the lists say so.
		$lists = array(
			'good'  => array( 'literary-inspired' ),
			'maybe' => array(),
			'bad'   => array(),
			'ploy'  => array(),
		);
		$this->assertSame( 100.0, Show_Tropes::score( array( 'literary-inspired' ), false, 0, $lists ) );
	}

	public function test_maybe_counts_as_bad_with_queer_for_ratings(): void {
		// coming-out + subtext (maybe -> bad) + queer-for-ratings (ploy): was
		// (2 - 1) / 3 = 33.33; now bad=2, ploy=1, base=-3 => floors at 0.
		$this->assertSame( 0.0, Show_Tropes::score( array( 'coming-out', 'subtext', 'queer-for-ratings' ), false, 0, Trope_Categories::SEED ) );
	}

	public function test_maybe_with_queer_for_ratings_loses_its_credit(): void {
		// Was (1 good + 2 maybe - 1 ploy) / 4 = 50. With the maybes counted as
		// bad: (1 - 2 - 1) / 4 < 0 => 0.
		$this->assertSame( 0.0, Show_Tropes::score( array( 'happy-ending', 'coming-out', 'subtext', 'queer-for-ratings' ), false, 0, Trope_Categories::SEED ) );
	}

	public function test_maybe_turned_bad_still_counts_as_categorised(): void {
		// happy-ending + everyones-queer (good=2) + subtext (maybe -> bad) +
		// queer-for-ratings (ploy): base = 2 - 1 - 1 = 0 => 0. If the maybe
		// were dropped instead, base would be 2 - 1 = 1 over 3 => 33.33.
		$this->assertSame( 0.0, Show_Tropes::score( array( 'happy-ending', 'everyones-queer', 'subtext', 'queer-for-ratings' ), false, 0, Trope_Categories::SEED ) );
	}

	public function test_maybe_stays_good_without_queer_for_ratings(): void {
		// happy-ending (good) + subtext (maybe) + erasure (ploy): (1 + 1 - 1) / 3 * 100.
		$this->assertEqualsWithDelta( 100 / 3, Show_Tropes::score( array( 'happy-ending', 'subtext', 'erasure' ), false, 0, Trope_Categories::SEED ), 0.0001 );
	}

	public function test_bury_your_queers_is_seeded_bad(): void {
		$this->assertContains( 'dead-queers', Trope_Categories::SEED['bad'] );
	}

	public function test_bury_your_queers_stays_out_of_the_tally_when_bad(): void {
		// Only coming-out (maybe) is tallied: 100, then *0.66 for the death.
		// If dead-queers counted as bad too, the tally would be 0.
		$lists = array(
			'good'  => array(),
			'maybe' => array( 'coming-out' ),
			'bad'   => array( 'dead-queers' ),
			'ploy'  => array(),
		);
		$this->assertSame( 66.0, Show_Tropes::score( array( 'coming-out', 'dead-queers' ), false, 0, $lists ) );
	}

	public function test_bury_your_queers_alone_reads_as_uncategorised_when_bad(): void {
		// No other tropes: 70 uncategorised, then *0.66, as before BYQ had a category.
		$lists = array(
			'good'  => array(),
			'maybe' => array(),
			'bad'   => array( 'dead-queers' ),
			'ploy'  => array(),
		);
		$this->assertEqualsWithDelta( 46.2, Show_Tropes::score( array( 'dead-queers' ), false, 0, $lists ), 0.0001 );
	}

	public function test_bury_your_queers_scores_the_same_bad_or_na(): void {
		$tropes       = array( 'happy-ending', 'subtext', 'queerbashing', 'dead-queers' );
		$na           = array(
			'good'  => array( 'happy-ending' ),
			'maybe' => array( 'subtext' ),
			'bad'   => array( 'queerbashing' ),
			'ploy'  => array(),
		);
		$bad          = $na;
		$bad['bad'][] = 'dead-queers';
		$this->assertSame(
			Show_Tropes::score( $tropes, false, 0, $na ),
			Show_Tropes::score( $tropes, false, 0, $bad )
		);
	}
}
