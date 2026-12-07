<?php
/**
 * Unit tests for the search log's per-day series.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Daily;

class SearchLogDailyTest extends TestCase {

	private \DateTimeZone $tz;
	private int $now;

	protected function setUp(): void {
		$this->tz = new \DateTimeZone( 'America/New_York' );
		// 10:00 on Sunday 6 December in New York.
		$this->now = ( new \DateTimeImmutable( '2026-12-06 15:00:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
	}

	/**
	 * A bucket row, as $wpdb returns it.
	 *
	 * @param string $bucket       UTC bucket start.
	 * @param int    $total        Searches.
	 * @param int    $zero         Non-fallback searches with no hits.
	 * @param int    $non_fallback Non-fallback searches.
	 * @return array
	 */
	private function bucket( string $bucket, int $total, int $zero, int $non_fallback ): array {
		return array(
			'bucket'       => $bucket,
			'total'        => (string) $total,
			'zero'         => (string) $zero,
			'non_fallback' => (string) $non_fallback,
		);
	}

	public function test_constant(): void {
		$this->assertSame( 30, Search_Log_Daily::WEEKLY_AFTER );
	}

	public function test_one_point_per_site_day_with_empty_days_filled(): void {
		$out = Search_Log_Daily::series( array(), 7, $this->now, $this->tz );

		$this->assertSame( 'day', $out['unit'] );
		$this->assertCount( 7, $out['points'] );
		$this->assertSame( '2026-11-30', $out['points'][0]['start'] );
		$this->assertSame( '2026-12-06', $out['points'][6]['start'] );
		$this->assertSame(
			array(
				'start'     => '2026-11-30',
				'end'       => '2026-11-30',
				'total'     => 0,
				'zero_rate' => null,
			),
			$out['points'][0]
		);
	}

	public function test_buckets_land_on_the_site_day(): void {
		$out = Search_Log_Daily::series(
			array(
				// 23:45 on 30 November in New York.
				$this->bucket( '2026-12-01 04:45:00', 4, 1, 4 ),
				// Midnight on 1 December in New York.
				$this->bucket( '2026-12-01 05:00:00', 10, 1, 8 ),
				$this->bucket( '2026-12-01 20:00:00', 10, 1, 12 ),
			),
			7,
			$this->now,
			$this->tz
		);

		$this->assertSame( 4, $out['points'][0]['total'] );
		$this->assertSame( 25.0, $out['points'][0]['zero_rate'] );
		$this->assertSame( 20, $out['points'][1]['total'] );
		// 2 zero over 20 non-fallback.
		$this->assertSame( 10.0, $out['points'][1]['zero_rate'] );
	}

	public function test_zero_rate_is_null_when_every_search_fell_back(): void {
		$out = Search_Log_Daily::series(
			array( $this->bucket( '2026-12-06 14:00:00', 3, 0, 0 ) ),
			7,
			$this->now,
			$this->tz
		);

		$this->assertSame( 3, $out['points'][6]['total'] );
		$this->assertNull( $out['points'][6]['zero_rate'] );
	}

	public function test_rows_outside_the_range_are_ignored(): void {
		$out = Search_Log_Daily::series(
			array(
				// 23:00 on 29 November in New York: the day before the range.
				$this->bucket( '2026-11-30 04:00:00', 50, 0, 50 ),
			),
			7,
			$this->now,
			$this->tz
		);

		$this->assertSame( 0, array_sum( array_column( $out['points'], 'total' ) ) );
	}

	public function test_thirty_days_stays_daily(): void {
		$out = Search_Log_Daily::series( array(), 30, $this->now, $this->tz );

		$this->assertSame( 'day', $out['unit'] );
		$this->assertCount( 30, $out['points'] );
	}

	public function test_ninety_days_groups_into_weeks_ending_today(): void {
		$out = Search_Log_Daily::series(
			array(
				// Two days in the last week.
				$this->bucket( '2026-12-01 15:00:00', 10, 1, 10 ),
				$this->bucket( '2026-12-06 14:00:00', 30, 3, 10 ),
			),
			90,
			$this->now,
			$this->tz
		);

		$this->assertSame( 'week', $out['unit'] );
		// 90 days: a 6-day first week, then 12 full weeks.
		$this->assertCount( 13, $out['points'] );
		$this->assertSame( '2026-09-08', $out['points'][0]['start'] );
		$this->assertSame( '2026-09-13', $out['points'][0]['end'] );
		$this->assertSame(
			array(
				'start'     => '2026-11-30',
				'end'       => '2026-12-06',
				'total'     => 40,
				'zero_rate' => 20.0,
			),
			$out['points'][12]
		);
	}

	public function test_days_across_dst_change_stay_whole(): void {
		// 7 days ending Thursday 5 November, across the 1 November change in New York.
		$now = ( new \DateTimeImmutable( '2026-11-05 12:00:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$out = Search_Log_Daily::series(
			array(
				// 23:30 on 1 November (EST, UTC-5).
				$this->bucket( '2026-11-02 04:30:00', 2, 0, 2 ),
				// 23:30 on 31 October (EDT, UTC-4).
				$this->bucket( '2026-11-01 03:30:00', 5, 0, 5 ),
			),
			7,
			$now,
			$this->tz
		);

		$by_day = array_column( $out['points'], 'total', 'start' );
		$this->assertSame( '2026-10-30', $out['points'][0]['start'] );
		$this->assertSame( 5, $by_day['2026-10-31'] );
		$this->assertSame( 2, $by_day['2026-11-01'] );
	}
}
