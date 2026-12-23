<?php
/**
 * Unit tests for the TVMaze ICS feed checks.
 *
 * The download used to write whatever came back, so a 429 or 500 page could
 * replace a good calendar, and the "did it update" check compared the mtime
 * against the future, so it passed for any file.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Calendar;

use PHPUnit\Framework\TestCase;
use LWTV\Calendar\Build\Ics_Feed;

class IcsFeedTest extends TestCase {

	private const CALENDAR = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nSUMMARY:Show\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

	public function test_a_200_calendar_is_valid(): void {
		$this->assertTrue( Ics_Feed::is_valid_response( 200, self::CALENDAR ) );
	}

	public function test_an_error_status_is_invalid_even_with_a_calendar_body(): void {
		$this->assertFalse( Ics_Feed::is_valid_response( 429, self::CALENDAR ) );
		$this->assertFalse( Ics_Feed::is_valid_response( 500, self::CALENDAR ) );
	}

	public function test_an_html_error_page_is_invalid(): void {
		$this->assertFalse( Ics_Feed::is_valid_response( 200, '<html><body>Too Many Requests</body></html>' ) );
	}

	public function test_an_empty_body_is_invalid(): void {
		$this->assertFalse( Ics_Feed::is_valid_response( 200, '' ) );
	}

	public function test_a_truncated_calendar_is_invalid(): void {
		$this->assertFalse( Ics_Feed::is_valid_response( 200, "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nSUMMARY:Sh" ) );
	}

	public function test_a_leading_bom_and_whitespace_are_allowed(): void {
		$this->assertTrue( Ics_Feed::is_valid_response( 200, "\xEF\xBB\xBF\r\n" . self::CALENDAR ) );
	}

	public function test_property_names_are_case_insensitive(): void {
		$this->assertTrue( Ics_Feed::is_valid_response( 200, strtolower( self::CALENDAR ) ) );
	}

	public function test_a_file_updated_within_the_window_is_not_stale(): void {
		$now = 1_800_000_000;
		$this->assertFalse( Ics_Feed::is_stale( $now - HOUR_IN_SECONDS, $now ) );
		$this->assertFalse( Ics_Feed::is_stale( $now - Ics_Feed::STALE_AFTER, $now ) );
	}

	public function test_a_file_older_than_the_window_is_stale(): void {
		$now = 1_800_000_000;
		$this->assertTrue( Ics_Feed::is_stale( $now - Ics_Feed::STALE_AFTER - 1, $now ) );
	}

	public function test_a_missing_file_is_stale(): void {
		$this->assertTrue( Ics_Feed::is_stale( 0, 1_800_000_000 ) );
	}

	/**
	 * A calendar body with one event per start value.
	 *
	 * @param  string ...$starts DTSTART lines without the `DTSTART` name, e.g. ':20261224T020000Z'.
	 * @return string
	 */
	private function calendar_with( string ...$starts ): string {
		$events = '';
		foreach ( $starts as $start ) {
			$events .= "BEGIN:VEVENT\r\nDTSTART{$start}\r\nSUMMARY:Show\r\nEND:VEVENT\r\n";
		}
		return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n{$events}END:VCALENDAR\r\n";
	}

	public function test_upcoming_counts_only_events_from_now_on(): void {
		$now  = gmmktime( 12, 0, 0, 12, 23, 2026 );
		$body = $this->calendar_with( ':20261123T013100Z', ':20261223T115959Z', ':20261223T120000Z', ':20270319T020000Z' );

		$this->assertSame( 2, Ics_Feed::upcoming_count( $body, $now ) );
	}

	public function test_a_calendar_of_past_episodes_has_none_upcoming(): void {
		$now  = gmmktime( 12, 0, 0, 12, 23, 2026 );
		$body = $this->calendar_with( ':20261123T013100Z', ':20261222T170000Z' );

		$this->assertSame( 0, Ics_Feed::upcoming_count( $body, $now ) );
	}

	public function test_an_empty_calendar_has_none_upcoming(): void {
		$this->assertSame( 0, Ics_Feed::upcoming_count( self::CALENDAR, gmmktime( 12, 0, 0, 12, 23, 2026 ) ) );
	}

	public function test_date_only_and_tzid_starts_are_read(): void {
		$now  = gmmktime( 12, 0, 0, 12, 23, 2026 );
		$body = $this->calendar_with( ';VALUE=DATE:20261225', ';TZID=America/New_York:20261226T210000', ';VALUE=DATE:20261201' );

		$this->assertSame( 2, Ics_Feed::upcoming_count( $body, $now ) );
	}

	public function test_dtend_and_dtstamp_are_not_counted(): void {
		$now  = gmmktime( 12, 0, 0, 12, 23, 2026 );
		$body = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nDTSTART:20261201T020000Z\r\nDTEND:20261230T020000Z\r\nDTSTAMP:20261230T020000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

		$this->assertSame( 0, Ics_Feed::upcoming_count( $body, $now ) );
	}

	public function test_lowercase_property_names_are_read(): void {
		$now = gmmktime( 12, 0, 0, 12, 23, 2026 );

		$this->assertSame( 1, Ics_Feed::upcoming_count( strtolower( $this->calendar_with( ':20261224T020000Z' ) ), $now ) );
	}

	public function test_the_window_allows_a_daily_run_to_drift(): void {
		// The daily cron doesn't start at the same second every day.
		$this->assertGreaterThan( DAY_IN_SECONDS, Ics_Feed::STALE_AFTER );
	}
}
