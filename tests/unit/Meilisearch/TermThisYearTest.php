<?php
/**
 * Unit tests for This Year links in search (issue #863).
 *
 * "new shows", "canceled shows" and "shows on air" lead to the This Year
 * pages for the current year; with a year at either end ("new shows 2025",
 * "2025 canceled shows") to that year's page. A bare year ("2025") links to
 * that year's overview. Years outside the site's range find nothing.
 * Decided 2026-12-16 (Mika): labels "New shows this year" / "New shows in
 * 2025", shows only, and a bare year gets a row.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Term_Groups;
use LWTV\Meilisearch\Build\Term_Match;

class TermThisYearTest extends TestCase {

	const MAX = 2027;

	/**
	 * The real config (links, This Year, terms) with a few terms.
	 *
	 * @return array
	 */
	private static function lookup(): array {
		$terms  = array(
			'lez_stations' => array( array( 'BBC One', 'bbc-one', 64 ) ),
			'lez_cliches'  => array( array( 'Journalist Type', 'news', 80 ) ),
		);
		$groups = array();
		foreach ( array_merge( Term_Groups::links(), Term_Groups::this_year( self::MAX ), Term_Groups::all() ) as $taxonomy => $group ) {
			$group['taxonomy'] = $taxonomy;
			$group['terms']    = $group['links'] ?? array();
			foreach ( $terms[ $taxonomy ] ?? array() as $t ) {
				$group['terms'][] = array(
					'name'  => $t[0],
					'slug'  => $t[1],
					'count' => $t[2],
				);
			}
			unset( $group['links'] );
			$groups[] = $group;
		}
		return Term_Match::lookup( $groups );
	}

	/**
	 * Label and url of each row a search finds.
	 *
	 * @param string      $q   Search term.
	 * @param string|null $tab Tab.
	 * @return array
	 */
	private static function find( string $q, ?string $tab = null ): array {
		return array_map(
			static fn( $row ) => $row['label'] . ' ' . $row['url'],
			Term_Match::find( $q, self::lookup(), null, $tab )
		);
	}

	public function test_this_year_is_one_uncounted_shows_group(): void {
		$groups = Term_Groups::this_year( self::MAX );
		$this->assertSame( array( 'links_this_year' ), array_keys( $groups ) );
		$group = $groups['links_this_year'];
		$this->assertSame( 'shows', $group['tab'] );
		$this->assertSame( 'year', $group['icon'] );
		$this->assertFalse( $group['family'] );
		$this->assertFalse( $group['counted'] );
		$this->assertSame( 1961, $group['years']['min'] );
		$this->assertSame( self::MAX, $group['years']['max'] );
		$this->assertSame( '/this-year/%d/', $group['years']['url'] );
	}

	public function test_a_phrase_with_no_year_is_this_year(): void {
		$this->assertSame( array( 'New shows this year /this-year/new-shows/' ), self::find( 'new shows' ) );
		$this->assertSame( array( 'Canceled shows this year /this-year/canceled-shows/' ), self::find( 'cancelled shows' ) );
		$this->assertSame( array( 'Shows on air this year /this-year/shows-on-air/' ), self::find( 'on air' ) );
		$this->assertSame( array( 'This year on LezWatch.TV /this-year/' ), self::find( 'this year' ) );
	}

	public function test_a_year_at_either_end_goes_to_that_year(): void {
		foreach ( array( 'new shows 2025', '2025 new shows', 'New Shows (2025)', 'new-shows-2025' ) as $q ) {
			$this->assertSame( array( 'New shows in 2025 /this-year/2025/new-shows/' ), self::find( $q ), $q );
		}
		$this->assertSame( array( 'Canceled shows in 1999 /this-year/1999/canceled-shows/' ), self::find( 'canceled 1999' ) );
		$this->assertSame( array( 'Shows on air in 2027 /this-year/2027/shows-on-air/' ), self::find( 'shows on air 2027' ) );
		$this->assertSame( array( '2025 on LezWatch.TV /this-year/2025/' ), self::find( 'this year 2025' ) );
	}

	public function test_a_bare_year_links_to_its_overview(): void {
		$this->assertSame( array( '2025 on LezWatch.TV /this-year/2025/' ), self::find( '2025' ) );
		$this->assertSame( array( '1961 on LezWatch.TV /this-year/1961/' ), self::find( '1961' ) );
	}

	public function test_years_out_of_range_find_nothing(): void {
		foreach ( array( '1960', '2028', 'new shows 1960', 'new shows 2028', '12025', 'new shows 20252026' ) as $q ) {
			$this->assertSame( array(), self::find( $q ), $q );
		}
	}

	public function test_a_year_never_finds_other_groups(): void {
		// Only This Year rows take a year: "bbc 2025" isn't BBC One.
		$this->assertSame( array(), self::find( 'bbc one 2025' ) );
		$this->assertSame( array(), self::find( 'news 2025' ) );
	}

	public function test_this_year_rows_show_on_any_tab(): void {
		$this->assertSame( array( 'New shows in 2025 /this-year/2025/new-shows/' ), self::find( 'new shows 2025', 'characters' ) );
	}

	public function test_other_searches_are_unchanged(): void {
		$this->assertSame( array( 'Shows on BBC One ' ), self::find( 'bbc one' ) );
		$this->assertSame( array( 'Journalist Type characters ' ), self::find( 'news' ) );
		$this->assertSame( array(), self::find( 'new' ) );
	}
}
