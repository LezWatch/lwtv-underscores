<?php
/**
 * Unit tests for splitting the validation checks across admin pages.
 *
 * The checks share one registry but live on two pages with different
 * capabilities: Data Validation (editors) and Watch Data Check (admins).
 * What matters is that a check is listed on exactly one page, and that a URL
 * for a check on the other page goes somewhere sensible.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Admin_Menu;

use PHPUnit\Framework\TestCase;
use LWTV\Admin_Menu\Build\Tool_Pages;

class ToolPagesTest extends TestCase {

	const WATCH = 'lwtv_watch_data_check';

	private function tabs(): array {
		return array(
			'dupe_checker'     => array( 'name' => 'Dupes' ),
			'watch_providers'  => array(
				'name' => 'Watch Providers',
				'page' => self::WATCH,
			),
			'watch_hosts'      => array(
				'name'     => 'Contested',
				'page'     => self::WATCH,
				'show_tab' => false,
				'tab'      => 'watch_providers',
			),
			'watch_term_check' => array(
				'name' => 'Watch Term Check',
				'page' => self::WATCH,
			),
		);
	}

	public function test_entry_without_page_belongs_to_data_validation(): void {
		$this->assertSame( Tool_Pages::DEFAULT_PAGE, Tool_Pages::page_of( array( 'name' => 'x' ) ) );
		$this->assertSame( 'lwtv_data_check', Tool_Pages::DEFAULT_PAGE );
	}

	public function test_entry_names_its_page(): void {
		$this->assertSame( self::WATCH, Tool_Pages::page_of( array( 'page' => self::WATCH ) ) );
	}

	public function test_empty_or_non_string_page_falls_back_to_default(): void {
		$this->assertSame( Tool_Pages::DEFAULT_PAGE, Tool_Pages::page_of( array( 'page' => '' ) ) );
		$this->assertSame( Tool_Pages::DEFAULT_PAGE, Tool_Pages::page_of( array( 'page' => 7 ) ) );
	}

	public function test_for_page_keeps_only_that_pages_entries_in_order(): void {
		$this->assertSame( array( 'dupe_checker' ), array_keys( Tool_Pages::for_page( $this->tabs(), Tool_Pages::DEFAULT_PAGE ) ) );
		$this->assertSame(
			array( 'watch_providers', 'watch_hosts', 'watch_term_check' ),
			array_keys( Tool_Pages::for_page( $this->tabs(), self::WATCH ) )
		);
	}

	public function test_moved_tab_points_at_its_new_page(): void {
		$this->assertSame( self::WATCH, Tool_Pages::moved_to( $this->tabs(), 'tab_watch_providers', Tool_Pages::DEFAULT_PAGE ) );
		$this->assertSame( self::WATCH, Tool_Pages::moved_to( $this->tabs(), 'tab_watch_term_check', Tool_Pages::DEFAULT_PAGE ) );
	}

	public function test_tab_already_on_this_page_has_not_moved(): void {
		$this->assertSame( '', Tool_Pages::moved_to( $this->tabs(), 'tab_dupe_checker', Tool_Pages::DEFAULT_PAGE ) );
		$this->assertSame( '', Tool_Pages::moved_to( $this->tabs(), 'tab_watch_providers', self::WATCH ) );
	}

	public function test_unknown_or_intro_tab_has_not_moved(): void {
		$this->assertSame( '', Tool_Pages::moved_to( $this->tabs(), 'intro', Tool_Pages::DEFAULT_PAGE ) );
		$this->assertSame( '', Tool_Pages::moved_to( $this->tabs(), 'tab_nope', Tool_Pages::DEFAULT_PAGE ) );
		$this->assertSame( '', Tool_Pages::moved_to( $this->tabs(), 'watch_providers', Tool_Pages::DEFAULT_PAGE ) );
	}

	public function test_report_into_entry_moves_with_the_tab_it_reports_into(): void {
		$this->assertSame( self::WATCH, Tool_Pages::moved_to( $this->tabs(), 'tab_watch_hosts', Tool_Pages::DEFAULT_PAGE ) );
	}
}
