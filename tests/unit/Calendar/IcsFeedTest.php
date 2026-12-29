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

	/**
	 * One VEVENT block.
	 *
	 * @param string $uid     UID value.
	 * @param string $start   DTSTART value.
	 * @param string $summary SUMMARY line, already folded if wanted.
	 *
	 * @return string
	 */
	private function event( string $uid, string $start, string $summary ): string {
		return "BEGIN:VEVENT\r\nUID:" . $uid . "\r\nDTSTART:" . $start . "\r\nURL:https://www.tvmaze.com/episodes/1/x-1x01-pi\r\n lot\r\n" . $summary . "\r\nDESCRIPTION:Title\r\nEND:VEVENT\r\n";
	}

	/**
	 * A calendar around the given events.
	 *
	 * @param string ...$events VEVENT blocks.
	 *
	 * @return string
	 */
	private function calendar( string ...$events ): string {
		return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n" . implode( '', $events ) . "END:VCALENDAR\r\n";
	}

	public function test_episodes_reads_uid_summary_and_start(): void {
		$body = $this->calendar(
			$this->event( 'episode3803444@ical.tvmaze.com', '20261123T013100Z', 'SUMMARY:Animal Control: 5x08' ),
			$this->event( 'episode3695782@ical.tvmaze.com', '20261123T170000Z', 'SUMMARY:Dig: 1x01' )
		);

		$this->assertSame(
			array(
				array(
					'episode_id' => 3803444,
					'show_name'  => 'Animal Control',
					'starts_at'  => gmmktime( 1, 31, 0, 11, 23, 2026 ),
				),
				array(
					'episode_id' => 3695782,
					'show_name'  => 'Dig',
					'starts_at'  => gmmktime( 17, 0, 0, 11, 23, 2026 ),
				),
			),
			Ics_Feed::episodes( $body, 0, PHP_INT_MAX )
		);
	}

	public function test_episodes_unfolds_folded_lines(): void {
		$body = $this->calendar( $this->event( 'episode1@ical.tvmaze.com', '20261123T013100Z', "SUMMARY:Star Trek: Disc\r\n overy: 5x01" ) );

		$this->assertSame( 'Star Trek: Discovery', Ics_Feed::episodes( $body, 0, PHP_INT_MAX )[0]['show_name'] );
	}

	public function test_episodes_skips_non_episode_uids(): void {
		$body = $this->calendar( $this->event( 'something-else@x', '20261123T013100Z', 'SUMMARY:Show: 1x01' ) );

		$this->assertSame( array(), Ics_Feed::episodes( $body, 0, PHP_INT_MAX ) );
	}

	public function test_episodes_filters_by_range(): void {
		$from = gmmktime( 12, 0, 0, 11, 23, 2026 );
		$to   = gmmktime( 12, 0, 0, 11, 24, 2026 );
		$body = $this->calendar(
			$this->event( 'episode1@ical.tvmaze.com', '20261123T115959Z', 'SUMMARY:Before: 1x01' ),
			$this->event( 'episode2@ical.tvmaze.com', '20261123T120000Z', 'SUMMARY:At start: 1x01' ),
			$this->event( 'episode3@ical.tvmaze.com', '20261124T120000Z', 'SUMMARY:At end: 1x01' )
		);

		$this->assertSame( array( 2 ), array_column( Ics_Feed::episodes( $body, $from, $to ), 'episode_id' ) );
	}

	public function test_episodes_strips_only_trailing_episode_code(): void {
		$body = $this->calendar(
			$this->event( 'episode1@ical.tvmaze.com', '20261123T013100Z', 'SUMMARY:9-1-1: Lone Star: 5x12' ),
			$this->event( 'episode2@ical.tvmaze.com', '20261123T013100Z', 'SUMMARY:A Special Without Code' )
		);

		$this->assertSame(
			array( '9-1-1: Lone Star', 'A Special Without Code' ),
			array_column( Ics_Feed::episodes( $body, 0, PHP_INT_MAX ), 'show_name' )
		);
	}

	public function test_episodes_strips_special_code(): void {
		$body = $this->calendar( $this->event( 'episode1@ical.tvmaze.com', '20261123T013100Z', 'SUMMARY:Ghosts: S06 Special' ) );

		$this->assertSame( 'Ghosts', Ics_Feed::episodes( $body, 0, PHP_INT_MAX )[0]['show_name'] );
	}
}
