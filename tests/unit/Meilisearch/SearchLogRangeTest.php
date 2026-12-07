<?php
/**
 * Unit tests for the search log range maths.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Range;

class SearchLogRangeTest extends TestCase {

	public function test_days_normalises(): void {
		$this->assertSame( 30, Search_Log_Range::days( '30' ) );
		$this->assertSame( 90, Search_Log_Range::days( 90 ) );
		$this->assertSame( 7, Search_Log_Range::days( 14 ) );
		$this->assertSame( 7, Search_Log_Range::days( null ) );
		$this->assertSame( 7, Search_Log_Range::days( 'abc' ) );
	}

	public function test_start_is_site_midnight(): void {
		$now = ( new \DateTimeImmutable( '2026-11-30 15:00:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$out = Search_Log_Range::bounds( 7, $now, new \DateTimeZone( 'America/New_York' ) );

		$this->assertSame( 7, $out['days'] );
		$this->assertSame( '2026-11-24 05:00:00', $out['start'] );
		$this->assertSame( '2026-11-30 15:00:00', $out['end'] );
	}

	public function test_start_is_site_midnight_across_dst(): void {
		$now = ( new \DateTimeImmutable( '2026-11-05 12:00:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$out = Search_Log_Range::bounds( 7, $now, new \DateTimeZone( 'America/New_York' ) );

		$this->assertSame( '2026-10-30 04:00:00', $out['start'] );
	}

	public function test_previous_is_the_same_span_one_period_back(): void {
		$now = ( new \DateTimeImmutable( '2026-11-30 15:00:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$out = Search_Log_Range::previous( 7, $now, new \DateTimeZone( 'America/New_York' ) );

		$this->assertSame( 7, $out['days'] );
		$this->assertSame( '2026-11-17 05:00:00', $out['start'] );
		// Same elapsed time into its last day as now is into today.
		$this->assertSame( '2026-11-23 15:00:00', $out['end'] );
	}

	public function test_previous_keeps_site_wall_time_across_dst(): void {
		// 10:00 EST on 5 November; a week back is 10:00 EDT on 29 October.
		$now = ( new \DateTimeImmutable( '2026-11-05 15:00:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$out = Search_Log_Range::previous( 7, $now, new \DateTimeZone( 'America/New_York' ) );

		$this->assertSame( '2026-10-23 04:00:00', $out['start'] );
		$this->assertSame( '2026-10-29 14:00:00', $out['end'] );
	}

	public function test_previous_ends_where_the_current_range_starts_at_most(): void {
		$now     = ( new \DateTimeImmutable( '2026-11-30 15:00:00', new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		$tz      = new \DateTimeZone( 'America/New_York' );
		$current = Search_Log_Range::bounds( 30, $now, $tz );
		$out     = Search_Log_Range::previous( 30, $now, $tz );

		$this->assertLessThan( $current['start'], $out['end'] );
	}
}
