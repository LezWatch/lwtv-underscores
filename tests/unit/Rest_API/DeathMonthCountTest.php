<?php
/**
 * Unit tests for the what-happened month death count.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\Death_Month_Count;

class DeathMonthCountTest extends TestCase {

	private function row( int $post_id, string $date ): array {
		return array(
			'post_id'    => (string) $post_id,
			'meta_value' => $date, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- test fixture, not a query.
		);
	}

	public function test_counts_only_deaths_in_the_requested_year_and_month(): void {
		$rows = array(
			$this->row( 1, '2016-05-03' ),
			$this->row( 2, '2019-05-20' ), // Same month, different year: the #817 bug.
			$this->row( 3, '2016-06-01' ),
		);

		$this->assertSame( 1, Death_Month_Count::count( $rows, array( 1, 2, 3 ), '2016-05' ) );
	}

	public function test_reads_both_ymd_and_dashed_dates(): void {
		$rows = array(
			$this->row( 1, '20160503' ),
			$this->row( 2, '2016-05-21' ),
		);

		$this->assertSame( 2, Death_Month_Count::count( $rows, array( 1, 2 ), '2016-05' ) );
	}

	public function test_character_with_several_deaths_in_the_month_counts_once(): void {
		$rows = array(
			$this->row( 1, '2016-05-03' ),
			$this->row( 1, '20160530' ),
		);

		$this->assertSame( 1, Death_Month_Count::count( $rows, array( 1 ), '2016-05' ) );
	}

	public function test_earlier_death_counts_even_when_a_later_one_exists(): void {
		// Died in May 2016, came back, died again in 2019.
		$rows = array(
			$this->row( 1, '2016-05-03' ),
			$this->row( 1, '2019-02-14' ),
		);

		$this->assertSame( 1, Death_Month_Count::count( $rows, array( 1 ), '2016-05' ) );
	}

	public function test_ignores_characters_outside_the_year_set(): void {
		// Revisions, unpublished or no-longer-dead characters are not in the
		// year set, so the month can never exceed the year.
		$rows = array(
			$this->row( 1, '2016-05-03' ),
			$this->row( 99, '2016-05-03' ),
		);

		$this->assertSame( 1, Death_Month_Count::count( $rows, array( 1 ), '2016-05' ) );
	}

	public function test_skips_malformed_dates(): void {
		$rows = array(
			$this->row( 1, '' ),
			$this->row( 2, '2016-05' ),
			$this->row( 3, 'not a date' ),
		);

		$this->assertSame( 0, Death_Month_Count::count( $rows, array( 1, 2, 3 ), '2016-05' ) );
	}

	public function test_month_never_exceeds_the_year_set(): void {
		$rows = array();
		foreach ( range( 1, 10 ) as $id ) {
			$rows[] = $this->row( $id, '2016-05-0' . ( $id % 9 + 1 ) );
			$rows[] = $this->row( $id, '2016-05-1' . ( $id % 9 ) );
		}

		$this->assertSame( 4, Death_Month_Count::count( $rows, array( 1, 2, 3, 4 ), '2016-05' ) );
	}
}
