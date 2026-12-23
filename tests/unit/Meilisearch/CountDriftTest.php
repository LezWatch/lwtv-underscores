<?php
/**
 * Unit tests for the index document-count drift check.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Count_Drift;

class CountDriftTest extends TestCase {

	public function test_matching_counts_do_not_drift(): void {
		$row = Count_Drift::check( 120, 120, 0 );

		$this->assertSame(
			array(
				'expected' => 120,
				'actual'   => 120,
				'gap'      => 0,
				'allowed'  => 0,
				'drifted'  => false,
			),
			$row
		);
	}

	public function test_missing_documents_drift_with_a_negative_gap(): void {
		$row = Count_Drift::check( 120, 117, 0 );

		$this->assertSame( -3, $row['gap'] );
		$this->assertTrue( $row['drifted'] );
	}

	public function test_extra_documents_drift_with_a_positive_gap(): void {
		$row = Count_Drift::check( 120, 122, 0 );

		$this->assertSame( 2, $row['gap'] );
		$this->assertTrue( $row['drifted'] );
	}

	public function test_a_gap_no_bigger_than_the_recent_changes_is_allowed(): void {
		// Two posts saved in the last few minutes: their tasks may not have run yet.
		$this->assertFalse( Count_Drift::check( 120, 118, 2 )['drifted'] );
		$this->assertFalse( Count_Drift::check( 120, 122, 2 )['drifted'] );
		$this->assertSame( 2, Count_Drift::check( 120, 118, 2 )['allowed'] );
	}

	public function test_a_gap_bigger_than_the_recent_changes_drifts(): void {
		$this->assertTrue( Count_Drift::check( 120, 117, 2 )['drifted'] );
	}

	public function test_negative_inputs_are_treated_as_zero(): void {
		$row = Count_Drift::check( -1, 0, -5 );

		$this->assertSame( 0, $row['expected'] );
		$this->assertSame( 0, $row['allowed'] );
		$this->assertFalse( $row['drifted'] );
	}

	public function test_drifted_lists_only_the_drifted_types_in_order(): void {
		$rows = array(
			'shows'      => Count_Drift::check( 10, 10, 0 ),
			'characters' => Count_Drift::check( 10, 7, 0 ),
			'actors'     => Count_Drift::check( 10, 9, 1 ),
			'content'    => Count_Drift::check( 10, 12, 0 ),
		);

		$this->assertSame( array( 'characters', 'content' ), Count_Drift::drifted( $rows ) );
	}

	public function test_summary_says_how_many_are_missing(): void {
		$this->assertSame(
			'Characters: 117 documents, 120 published (3 missing).',
			Count_Drift::summary( 'Characters', Count_Drift::check( 120, 117, 0 ) )
		);
	}

	public function test_summary_says_how_many_are_extra(): void {
		$this->assertSame(
			'Posts and pages: 121 documents, 120 published (1 extra).',
			Count_Drift::summary( 'Posts and pages', Count_Drift::check( 120, 121, 0 ) )
		);
	}

	public function test_summary_names_the_allowance_when_there_is_one(): void {
		$this->assertSame(
			'Shows: 118 documents, 120 published (2 missing, 2 changed in the last 10 minutes).',
			Count_Drift::summary( 'Shows', Count_Drift::check( 120, 118, 2 ) )
		);
	}

	public function test_summary_for_matching_counts(): void {
		$this->assertSame(
			'Actors: 50 documents, 50 published.',
			Count_Drift::summary( 'Actors', Count_Drift::check( 50, 50, 0 ) )
		);
	}

	public function test_summary_uses_singular_for_one(): void {
		$this->assertSame(
			'Actors: 1 document, 1 published.',
			Count_Drift::summary( 'Actors', Count_Drift::check( 1, 1, 0 ) )
		);
	}
}
