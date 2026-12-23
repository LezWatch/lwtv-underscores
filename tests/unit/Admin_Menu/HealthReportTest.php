<?php
/**
 * Unit tests for the dashboard Data Health report.
 *
 * The widget is the first thing an editor sees, so the failures that matter
 * are quiet ones: a check that drops to 0 because its findings expired, a new
 * check that vanishes because nobody gave it a severity, a dead check hidden
 * behind the newest timestamp, and admin-only job data leaking to editors.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Admin_Menu;

use PHPUnit\Framework\TestCase;
use LWTV\Admin_Menu\Build\Health_Report;

class HealthReportTest extends TestCase {

	const NOW = 1800000000;

	/**
	 * One check's inputs, clean and freshly run unless overridden.
	 */
	private function check( array $over = array() ): array {
		return array_merge(
			array(
				'name'     => 'A check',
				'severity' => 'fix_now',
				'link_tab' => 'a_check',
				'count'    => 0,
				'cached'   => true,
				'stored'   => 0,
				'new'      => 0,
				'resolved' => 0,
				'last'     => self::NOW,
			),
			$over
		);
	}

	private function rows( array $report, string $tier ): array {
		return array_column( $report['tiers'][ $tier ] ?? array(), 'key' );
	}

	public function test_rows_group_into_tiers_in_fixed_order(): void {
		$report = Health_Report::build(
			array(
				'imdb'  => $this->check(
					array(
						'severity' => 'backlog',
						'count'    => 9,
					)
				),
				'dupes' => $this->check(
					array(
						'severity' => 'fix_now',
						'count'    => 2,
					)
				),
			),
			self::NOW,
			false
		);

		$this->assertSame( array( 'fix_now', 'backlog' ), array_keys( $report['tiers'] ) );
		$this->assertSame( array( 'imdb' ), $this->rows( $report, 'backlog' ) );
	}

	public function test_zero_count_rows_are_dropped_and_empty_tiers_hidden(): void {
		$report = Health_Report::build(
			array(
				'clean' => $this->check( array( 'severity' => 'attention' ) ),
				'dirty' => $this->check( array( 'count' => 1 ) ),
			),
			self::NOW,
			false
		);

		$this->assertSame( array( 'fix_now' ), array_keys( $report['tiers'] ) );
		$this->assertSame( array( 'dirty' ), $this->rows( $report, 'fix_now' ) );
	}

	public function test_rows_sort_by_count_desc_then_name(): void {
		$report = Health_Report::build(
			array(
				'b' => $this->check(
					array(
						'name'  => 'Bravo',
						'count' => 5,
					)
				),
				'a' => $this->check(
					array(
						'name'  => 'Alpha',
						'count' => 5,
					)
				),
				'c' => $this->check(
					array(
						'name'  => 'Charlie',
						'count' => 9,
					)
				),
			),
			self::NOW,
			false
		);

		$this->assertSame( array( 'c', 'a', 'b' ), $this->rows( $report, 'fix_now' ) );
	}

	public function test_missing_or_unknown_severity_falls_back_to_attention(): void {
		$no_severity = $this->check( array( 'count' => 1 ) );
		unset( $no_severity['severity'] );

		$report = Health_Report::build(
			array(
				'unset' => $no_severity,
				'typo'  => $this->check(
					array(
						'severity' => 'urgent',
						'count'    => 1,
					)
				),
			),
			self::NOW,
			false
		);

		$this->assertSame( array( 'attention' ), array_keys( $report['tiers'] ) );
		$this->assertEqualsCanonicalizing( array( 'unset', 'typo' ), $this->rows( $report, 'attention' ) );
	}

	public function test_expired_findings_use_stored_count_and_flag_as_of(): void {
		$report = Health_Report::build(
			array(
				'expired' => $this->check(
					array(
						'cached' => false,
						'count'  => 0,
						'stored' => 12,
					)
				),
				'live'    => $this->check(
					array(
						'count'  => 3,
						'stored' => 40,
					)
				),
			),
			self::NOW,
			false
		);

		$rows = array_column( $report['tiers']['fix_now'], null, 'key' );
		$this->assertSame( 12, $rows['expired']['count'] );
		$this->assertTrue( $rows['expired']['as_of'] );
		$this->assertSame( 3, $rows['live']['count'] );
		$this->assertFalse( $rows['live']['as_of'] );
	}

	public function test_stale_at_exactly_eight_days_is_not_stale_one_second_more_is(): void {
		$report = Health_Report::build(
			array(
				'edge' => $this->check(
					array(
						'name' => 'Edge',
						'last' => self::NOW - Health_Report::STALE_AFTER,
					)
				),
				'over' => $this->check(
					array(
						'name' => 'Over',
						'last' => self::NOW - Health_Report::STALE_AFTER - 1,
					)
				),
			),
			self::NOW,
			true
		);

		$this->assertSame( 8 * DAY_IN_SECONDS, Health_Report::STALE_AFTER );
		$this->assertSame( array( 'Over' ), array_column( $report['stale'], 'name' ) );
	}

	public function test_check_not_on_cron_is_never_stale(): void {
		// Watch Providers only scans when someone opens its tab, so an old
		// `last` is normal for it, not a missed slot.
		$report = Health_Report::build(
			array(
				'manual' => $this->check(
					array(
						'name' => 'Manual',
						'cron' => false,
						'last' => self::NOW - 60 * DAY_IN_SECONDS,
					)
				),
				'never'  => $this->check(
					array(
						'name' => 'Never manual',
						'cron' => false,
						'last' => 0,
					)
				),
			),
			self::NOW,
			true
		);

		$this->assertSame( array(), $report['stale'] );
	}

	public function test_never_run_check_is_stale_but_has_no_row(): void {
		$report = Health_Report::build(
			array(
				'never' => $this->check(
					array(
						'name' => 'Never',
						'last' => 0,
					)
				),
			),
			self::NOW,
			true
		);

		$this->assertSame( array(), $report['tiers'] );
		$this->assertSame(
			array(
				array(
					'name' => 'Never',
					'last' => 0,
				),
			),
			$report['stale']
		);
	}

	public function test_editor_sees_no_stale(): void {
		$report = Health_Report::build(
			array(
				'never' => $this->check(
					array(
						'last'  => 0,
						'count' => 2,
					)
				),
			),
			self::NOW,
			false
		);

		$this->assertSame( array(), $report['stale'] );
		// Background jobs moved to the Site Pulse widget.
		$this->assertArrayNotHasKey( 'jobs', $report );
		$this->assertSame( array( 'never' ), $this->rows( $report, 'fix_now' ) );
	}

	public function test_last_checked_is_newest_last(): void {
		$report = Health_Report::build(
			array(
				'old'   => $this->check( array( 'last' => self::NOW - 500 ) ),
				'new'   => $this->check( array( 'last' => self::NOW - 10 ) ),
				'never' => $this->check( array( 'last' => 0 ) ),
			),
			self::NOW,
			false
		);

		$this->assertSame( self::NOW - 10, $report['last_checked'] );
	}

	public function test_all_clear_when_no_rows(): void {
		$clean = Health_Report::build( array( 'a' => $this->check() ), self::NOW, false );
		$this->assertTrue( $clean['all_clear'] );

		$dirty = Health_Report::build( array( 'a' => $this->check( array( 'count' => 1 ) ) ), self::NOW, false );
		$this->assertFalse( $dirty['all_clear'] );
	}

	public function test_rows_carry_name_link_and_trend_inputs(): void {
		$report = Health_Report::build(
			array(
				'watch_hosts' => $this->check(
					array(
						'name'     => 'Contested Watch Hosts',
						'link_tab' => 'watch_providers',
						'count'    => 4,
						'new'      => 2,
						'resolved' => 1,
					)
				),
			),
			self::NOW,
			false
		);

		$this->assertSame(
			array(
				'key'      => 'watch_hosts',
				'name'     => 'Contested Watch Hosts',
				'count'    => 4,
				'new'      => 2,
				'resolved' => 1,
				'link_tab' => 'watch_providers',
				'page'     => 'lwtv_data_check',
				'as_of'    => false,
				'last'     => self::NOW,
			),
			$report['tiers']['fix_now'][0]
		);
	}

	public function test_row_carries_its_own_page(): void {
		$report = Health_Report::build(
			array(
				'watch_term_check' => $this->check(
					array(
						'count' => 3,
						'page'  => 'lwtv_watch_data_check',
					)
				),
			),
			self::NOW,
			true
		);

		$this->assertSame( 'lwtv_watch_data_check', $report['tiers']['fix_now'][0]['page'] );
	}

	public function test_admin_only_checks_are_invisible_to_editors(): void {
		$checks = array(
			'dupes'            => $this->check( array( 'count' => 1 ) ),
			'watch_term_check' => $this->check(
				array(
					'count'      => 3,
					'admin_only' => true,
					// Never run and newer than everything else, so it would show
					// in both stale and last_checked if it leaked.
					'last'       => 0,
				)
			),
			'watch_providers'  => $this->check(
				array(
					'count'      => 2,
					'admin_only' => true,
					'last'       => self::NOW + 60,
				)
			),
		);

		$editor = Health_Report::build( $checks, self::NOW, false );

		$this->assertSame( array( 'dupes' ), $this->rows( $editor, 'fix_now' ) );
		$this->assertSame( self::NOW, $editor['last_checked'] );

		$admin = Health_Report::build( $checks, self::NOW, true );

		$this->assertSame( array( 'watch_term_check', 'watch_providers', 'dupes' ), $this->rows( $admin, 'fix_now' ) );
		$this->assertSame( self::NOW + 60, $admin['last_checked'] );
		$this->assertSame( array( 'A check' ), array_column( $admin['stale'], 'name' ) );
	}

	public function test_editor_with_only_admin_rows_is_all_clear(): void {
		$report = Health_Report::build(
			array(
				'watch_providers' => $this->check(
					array(
						'count'      => 5,
						'admin_only' => true,
					)
				),
			),
			self::NOW,
			false
		);

		$this->assertTrue( $report['all_clear'] );
	}

	public function test_stale_summary_counts_checks(): void {
		$this->assertSame( "12 checks haven't run in over 8 days.", Health_Report::stale_summary( 12 ) );
		$this->assertSame( "2 checks haven't run in over 8 days.", Health_Report::stale_summary( 2 ) );
	}

	public function test_tier_tones(): void {
		$this->assertSame( 'bad', Health_Report::tier_tone( 'fix_now' ) );
		$this->assertSame( 'warn', Health_Report::tier_tone( 'attention' ) );
		$this->assertSame( 'neutral', Health_Report::tier_tone( 'backlog' ) );
		$this->assertSame( 'warn', Health_Report::tier_tone( 'nonsense' ) );
	}

	public function test_tier_status_totals_counts_and_spells_out_the_pill(): void {
		$rows = array(
			array( 'count' => 30 ),
			array( 'count' => 4 ),
		);
		$this->assertSame(
			array(
				'tone'  => 'bad',
				'total' => 34,
				'label' => '34 to fix',
			),
			Health_Report::tier_status( 'fix_now', $rows )
		);
		$this->assertSame( '1 to check', Health_Report::tier_status( 'attention', array( array( 'count' => 1 ) ) )['label'] );
		$this->assertSame( '162 in backlog', Health_Report::tier_status( 'backlog', array( array( 'count' => 162 ) ) )['label'] );
	}

	public function test_trend_chips_new_and_fixed(): void {
		$this->assertSame(
			array(
				array(
					'direction' => 'up',
					'tone'      => 'neutral',
					'label'     => '5 new',
				),
				array(
					'direction' => 'down',
					'tone'      => 'good',
					'label'     => '3 fixed',
				),
			),
			Health_Report::trend_chips( 5, 3 )
		);
	}

	public function test_trend_chips_only_when_non_zero(): void {
		$this->assertSame( array( 'down' ), array_column( Health_Report::trend_chips( 0, 2 ), 'direction' ) );
		$this->assertSame( array( 'up' ), array_column( Health_Report::trend_chips( 1, 0 ), 'direction' ) );
		$this->assertSame( array(), Health_Report::trend_chips( 0, 0 ) );
	}

	public function test_trend_chips_never_use_red(): void {
		$tones = array_column( Health_Report::trend_chips( 99, 99 ), 'tone' );
		$this->assertNotContains( 'bad', $tones );
	}

	public function test_state(): void {
		$this->assertSame(
			'issues',
			Health_Report::state(
				array(
					'all_clear'    => false,
					'last_checked' => 0,
				)
			)
		);
		$this->assertSame(
			'clear',
			Health_Report::state(
				array(
					'all_clear'    => true,
					'last_checked' => 1700000000,
				)
			)
		);
		// Nothing has run, so "all clear" would be a claim we can't make.
		$this->assertSame(
			'never_run',
			Health_Report::state(
				array(
					'all_clear'    => true,
					'last_checked' => 0,
				)
			)
		);
	}

	/*
	 * The TVMaze calendar file. The nightly cron rewrites it, so an old file
	 * means the cron stopped. Admins get a card; editors can't act on it.
	 */

	public function test_ics_card_is_off_when_mtime_not_passed(): void {
		$report = Health_Report::build( array(), self::NOW, true );

		$this->assertNull( $report['ics_stale'] );
	}

	public function test_fresh_ics_has_no_card(): void {
		$report = Health_Report::build( array(), self::NOW, true, self::NOW - HOUR_IN_SECONDS );

		$this->assertNull( $report['ics_stale'] );
	}

	public function test_stale_ics_gives_admin_a_card_with_its_last_update(): void {
		$mtime  = self::NOW - 3 * DAY_IN_SECONDS;
		$report = Health_Report::build( array(), self::NOW, true, $mtime );

		$this->assertSame( array( 'last' => $mtime ), $report['ics_stale'] );
	}

	public function test_ics_uses_the_feed_threshold_not_the_eight_day_one(): void {
		$limit = \LWTV\Calendar\Build\Ics_Feed::STALE_AFTER;

		$this->assertNull( Health_Report::build( array(), self::NOW, true, self::NOW - $limit )['ics_stale'] );
		$this->assertNotNull( Health_Report::build( array(), self::NOW, true, self::NOW - $limit - 1 )['ics_stale'] );
	}

	public function test_missing_ics_is_stale_with_no_last_update(): void {
		$report = Health_Report::build( array(), self::NOW, true, 0 );

		$this->assertSame( array( 'last' => 0 ), $report['ics_stale'] );
	}

	public function test_editor_never_sees_the_ics_card(): void {
		$report = Health_Report::build( array(), self::NOW, false, 0 );

		$this->assertNull( $report['ics_stale'] );
	}

	public function test_stale_ics_does_not_change_the_checks_state(): void {
		$report = Health_Report::build( array( 'a' => $this->check() ), self::NOW, true, 0 );

		$this->assertSame( array(), $report['stale'] );
		$this->assertSame( 'clear', Health_Report::state( $report ) );
	}
}
