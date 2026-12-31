<?php
/**
 * Unit tests for the app catalogue's airing list.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\App_Airing;

class AppAiringTest extends TestCase {

	private const SITE_TZ = 'America/New_York';

	/**
	 * A timestamp from a wall-clock time in a zone.
	 *
	 * @param string $when Date and time.
	 * @param string $tz   Zone.
	 *
	 * @return int
	 */
	private function at( string $when, string $tz = self::SITE_TZ ): int {
		return ( new \DateTimeImmutable( $when, new \DateTimeZone( $tz ) ) )->getTimestamp();
	}

	/**
	 * 2027-01-03 12:00 in New York.
	 *
	 * @return int
	 */
	private function now(): int {
		return $this->at( '2027-01-03 12:00' );
	}

	/**
	 * TVMaze show 100 is post 10, "Local Name" is post 20; only 10 has meta tz.
	 *
	 * @return array
	 */
	private function map(): array {
		return array(
			'by_tvmaze' => array(
				100 => 10,
				300 => 30,
			),
			'by_name'   => array( 'Local Name' => 20 ),
			'timezones' => array( 10 => 'America/New_York' ),
			'catalogue' => array(
				10 => true,
				20 => true,
			),
		);
	}

	/**
	 * A stored row.
	 *
	 * @param array $overrides Keys to replace.
	 *
	 * @return array
	 */
	private function row( array $overrides = array() ): array {
		return array_merge(
			array(
				'episode_id'     => 1,
				'tvmaze_show_id' => 100,
				'show_name'      => 'Show',
				'airdate'        => '2027-01-03',
				'airstamp'       => '2027-01-03T21:00:00-05:00',
				'has_time'       => true,
				'web_channel'    => false,
				'season'         => 5,
				'number'         => 8,
				'title'          => 'Boas and Spiders',
				'show_tz'        => '',
			),
			$overrides
		);
	}

	/**
	 * Build with the fixture map.
	 *
	 * @param array    $rows Rows.
	 * @param int|null $now  Now, default the fixture now.
	 *
	 * @return array
	 */
	private function build( array $rows, ?int $now = null ): array {
		return App_Airing::build( $rows, $this->map(), $now ?? $this->now(), self::SITE_TZ );
	}

	public function test_timed_episode_uses_airstamp_in_utc(): void {
		$this->assertSame(
			array(
				array(
					'show_id'        => 10,
					'airs_at'        => '2027-01-04T02:00:00Z',
					'air_date'       => '2027-01-03',
					'season'         => 5,
					'episode'        => 8,
					'episode_title'  => 'Boas and Spiders',
					'all_day'        => false,
					'all_day_reason' => null,
				),
			),
			$this->build( array( $this->row() ) )
		);
	}

	public function test_missing_airtime_is_all_day_at_show_midnight(): void {
		$out = $this->build(
			array(
				$this->row(
					array(
						'has_time' => false,
						'airdate'  => '2027-01-05',
						'airstamp' => '2027-01-05T17:00:00+00:00',
					)
				),
			)
		);

		$this->assertSame( '2027-01-05T05:00:00Z', $out[0]['airs_at'] );
		$this->assertSame( '2027-01-05', $out[0]['air_date'] );
		$this->assertTrue( $out[0]['all_day'] );
	}

	public function test_web_channel_is_all_day_even_with_time(): void {
		$out = $this->build(
			array(
				$this->row(
					array(
						'web_channel' => true,
						'airdate'     => '2027-01-05',
						'airstamp'    => '2027-01-05T08:00:00-05:00',
					)
				),
			)
		);

		$this->assertTrue( $out[0]['all_day'] );
		$this->assertSame( '2027-01-05T05:00:00Z', $out[0]['airs_at'] );
	}

	public function test_web_channel_reason_is_streaming(): void {
		$out = $this->build( array( $this->row( array( 'web_channel' => true ) ) ) );

		$this->assertSame( 'streaming', $out[0]['all_day_reason'] );
	}

	public function test_missing_airtime_reason_is_no_time(): void {
		$out = $this->build( array( $this->row( array( 'has_time' => false ) ) ) );

		$this->assertSame( 'no_time', $out[0]['all_day_reason'] );
	}

	public function test_web_channel_without_airtime_reason_is_streaming(): void {
		$out = $this->build(
			array(
				$this->row(
					array(
						'web_channel' => true,
						'has_time'    => false,
					)
				),
			)
		);

		$this->assertSame( 'streaming', $out[0]['all_day_reason'] );
	}

	public function test_all_day_reason_is_last_key(): void {
		$out = $this->build( array( $this->row( array( 'web_channel' => true ) ) ) );

		$this->assertSame( 'all_day_reason', array_key_last( $out[0] ) );
	}

	public function test_all_day_uses_row_tz_when_meta_missing(): void {
		$out = $this->build(
			array(
				$this->row(
					array(
						'tvmaze_show_id' => 999,
						'show_name'      => 'Local Name',
						'has_time'       => false,
						'airdate'        => '2027-01-05',
						'airstamp'       => '2027-01-05T01:00:00+00:00',
						'show_tz'        => 'Australia/Sydney',
					)
				),
			)
		);

		$this->assertSame( 20, $out[0]['show_id'] );
		$this->assertSame( '2027-01-04T13:00:00Z', $out[0]['airs_at'] );
		$this->assertSame( '2027-01-05', $out[0]['air_date'] );
	}

	public function test_all_day_falls_back_to_site_tz_when_row_tz_invalid(): void {
		$out = $this->build(
			array(
				$this->row(
					array(
						'tvmaze_show_id' => 999,
						'show_name'      => 'Local Name',
						'has_time'       => false,
						'airdate'        => '2027-01-05',
						'show_tz'        => 'Not/AZone',
					)
				),
			)
		);

		$this->assertSame( '2027-01-05T05:00:00Z', $out[0]['airs_at'] );
	}

	public function test_all_day_on_dst_change_date(): void {
		$now  = $this->at( '2027-03-13 12:00' );
		$rows = array(
			$this->row(
				array(
					'episode_id' => 1,
					'has_time'   => false,
					'airdate'    => '2027-03-14',
				)
			),
			$this->row(
				array(
					'episode_id' => 2,
					'has_time'   => false,
					'airdate'    => '2027-03-15',
				)
			),
		);

		$this->assertSame(
			array( '2027-03-14T05:00:00Z', '2027-03-15T04:00:00Z' ),
			array_column( $this->build( $rows, $now ), 'airs_at' )
		);
	}

	public function test_falls_back_to_name_then_drops_unmatched(): void {
		$out = $this->build(
			array(
				$this->row(
					array(
						'episode_id'     => 1,
						'tvmaze_show_id' => 999,
						'show_name'      => 'Local Name',
					)
				),
				$this->row(
					array(
						'episode_id'     => 2,
						'tvmaze_show_id' => 999,
						'show_name'      => 'Nobody Knows',
					)
				),
				$this->row(
					array(
						'episode_id'     => 3,
						'tvmaze_show_id' => 300,
					)
				),
			)
		);

		$this->assertSame( array( 20 ), array_column( $out, 'show_id' ) );
	}

	public function test_window_edges(): void {
		$stamps = array(
			'2027-01-03T04:59:59+00:00',
			'2027-01-03T05:00:00+00:00',
			'2027-01-11T04:59:59+00:00',
			'2027-01-11T05:00:00+00:00',
		);
		$rows   = array();
		foreach ( $stamps as $index => $stamp ) {
			$rows[] = $this->row(
				array(
					'episode_id' => $index + 1,
					'airstamp'   => $stamp,
				)
			);
		}

		$this->assertSame(
			array( '2027-01-03T05:00:00Z', '2027-01-11T04:59:59Z' ),
			array_column( $this->build( $rows ), 'airs_at' )
		);
	}

	public function test_sorted_by_airs_at_then_show_season_episode(): void {
		$same = '2027-01-04T21:00:00-05:00';
		$rows = array(
			$this->row(
				array(
					'episode_id' => 1,
					'airstamp'   => '2027-01-05T21:00:00-05:00',
				)
			),
			$this->row(
				array(
					'episode_id' => 2,
					'airstamp'   => $same,
					'number'     => 3,
				)
			),
			$this->row(
				array(
					'episode_id'     => 3,
					'airstamp'       => $same,
					'tvmaze_show_id' => 999,
					'show_name'      => 'Local Name',
					'number'         => 1,
				)
			),
			$this->row(
				array(
					'episode_id' => 4,
					'airstamp'   => $same,
					'number'     => 2,
				)
			),
			$this->row(
				array(
					'episode_id' => 5,
					'airstamp'   => $same,
					'number'     => null,
				)
			),
		);

		$out = $this->build( $rows );

		$this->assertSame(
			array( array( 10, null ), array( 10, 2 ), array( 10, 3 ), array( 20, 1 ), array( 10, 8 ) ),
			array_map( static fn( array $entry ): array => array( $entry['show_id'], $entry['episode'] ), $out )
		);
	}

	public function test_dedupes_by_episode_id(): void {
		$this->assertCount( 1, $this->build( array( $this->row(), $this->row() ) ) );
	}

	public function test_title_tba_and_empty_become_null_and_html_is_stripped(): void {
		$rows = array();
		foreach ( array( 'TBA', '', '<b>Pilot</b>', null ) as $index => $title ) {
			$rows[] = $this->row(
				array(
					'episode_id' => $index + 1,
					'number'     => $index + 1,
					'title'      => $title,
				)
			);
		}

		$this->assertSame( array( null, null, 'Pilot', null ), array_column( $this->build( $rows ), 'episode_title' ) );
	}

	public function test_empty_input_returns_empty_list(): void {
		$this->assertSame( array(), $this->build( array() ) );
	}

	public function test_garbage_rows_are_ignored(): void {
		$broken = $this->row( array( 'episode_id' => 2 ) );
		unset( $broken['airstamp'] );

		$out = $this->build( array( 'nope', 42, $broken, $this->row( array( 'airdate' => 'soon' ) ), $this->row( array( 'episode_id' => 3 ) ) ) );

		$this->assertSame( array( 10 ), array_column( $out, 'show_id' ) );
	}

	public function test_seconds_to_midnight(): void {
		$this->assertSame( 43200, App_Airing::seconds_to_midnight( $this->now(), self::SITE_TZ ) );
		$this->assertSame( 60, App_Airing::seconds_to_midnight( $this->at( '2027-01-03 23:59:30' ), self::SITE_TZ ) );
	}

	public function test_all_day_window_is_by_air_date_for_shows_east_of_site(): void {
		$rows = array();
		foreach ( array( '2027-01-02', '2027-01-03', '2027-01-10', '2027-01-11' ) as $index => $date ) {
			$rows[] = $this->row(
				array(
					'episode_id'     => $index + 1,
					'tvmaze_show_id' => 999,
					'show_name'      => 'Local Name',
					'web_channel'    => true,
					'airdate'        => $date,
					'show_tz'        => 'Europe/London',
				)
			);
		}

		$this->assertSame( array( '2027-01-03', '2027-01-10' ), array_column( $this->build( $rows ), 'air_date' ) );
	}

	public function test_all_day_window_is_by_air_date_for_shows_west_of_site(): void {
		$rows = array();
		foreach ( array( '2027-01-02', '2027-01-03', '2027-01-10', '2027-01-11' ) as $index => $date ) {
			$rows[] = $this->row(
				array(
					'episode_id'     => $index + 1,
					'tvmaze_show_id' => 999,
					'show_name'      => 'Local Name',
					'has_time'       => false,
					'airdate'        => $date,
					'show_tz'        => 'Pacific/Honolulu',
				)
			);
		}

		$this->assertSame( array( '2027-01-03', '2027-01-10' ), array_column( $this->build( $rows ), 'air_date' ) );
	}
}
