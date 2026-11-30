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
}
