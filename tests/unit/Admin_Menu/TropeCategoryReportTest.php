<?php
/**
 * Unit tests for the Trope Categories admin page builder (#910).
 *
 * Pins the totals, the category filter, the row order, which tropes are
 * flagged as needing a category, the own-rule tags and the source column.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Admin_Menu;

use PHPUnit\Framework\TestCase;
use LWTV\Admin_Menu\Build\Trope_Category_Report;

class TropeCategoryReportTest extends TestCase {

	private static function term( int $id, string $name, string $slug, int $count, ?string $stored ): array {
		return array(
			'term_id' => $id,
			'name'    => $name,
			'slug'    => $slug,
			'count'   => $count,
			'stored'  => $stored,
		);
	}

	private static function terms(): array {
		return array(
			self::term( 1, 'Subtext', 'subtext', 40, 'maybe' ),
			self::term( 2, 'Literary Inspired', 'literary-inspired', 493, null ),
			self::term( 3, 'Bury Your Queers', 'dead-queers', 430, null ),
			self::term( 4, 'None!', 'none', 224, null ),
			self::term( 5, 'Cliffhanger', 'cliffhanger', 27, null ),
			self::term( 6, 'Happy Ending', 'happy-ending', 90, 'good' ),
			self::term( 7, 'Gal Pals', 'gal-pals', 50, 'na' ),
		);
	}

	private static function row( array $report, string $slug ): array {
		foreach ( $report['rows'] as $row ) {
			if ( $row['slug'] === $slug ) {
				return $row;
			}
		}
		self::fail( "No row for $slug" );
	}

	public function test_totals_count_every_category_and_all(): void {
		$report = Trope_Category_Report::build( self::terms(), 'all' );
		$this->assertSame(
			array(
				'all'   => 7,
				'good'  => 1,
				'bad'   => 1,
				'maybe' => 1,
				'ploy'  => 0,
				'na'    => 4,
			),
			$report['totals']
		);
	}

	public function test_rows_resolve_the_category_from_the_seed_when_nothing_is_stored(): void {
		$report = Trope_Category_Report::build( self::terms(), 'all' );
		$this->assertSame( 'bad', self::row( $report, 'dead-queers' )['category'] );
		$this->assertSame( 'default', self::row( $report, 'dead-queers' )['source'] );
		$this->assertSame( 'na', self::row( $report, 'literary-inspired' )['category'] );
	}

	public function test_a_stored_value_is_marked_stored(): void {
		$report = Trope_Category_Report::build( self::terms(), 'all' );
		$this->assertSame( 'stored', self::row( $report, 'subtext' )['source'] );
		$this->assertSame( 'stored', self::row( $report, 'gal-pals' )['source'] );
	}

	public function test_an_empty_stored_value_reads_as_default(): void {
		$report = Trope_Category_Report::build( array( self::term( 1, 'Subtext', 'subtext', 1, '' ) ), 'all' );
		$this->assertSame( 'default', $report['rows'][0]['source'] );
		$this->assertSame( 'maybe', $report['rows'][0]['category'] );
	}

	public function test_rows_are_most_shows_first_then_by_name(): void {
		$terms   = self::terms();
		$terms[] = self::term( 8, 'Fake Relationship', 'fake-relationship', 50, null );
		$report  = Trope_Category_Report::build( $terms, 'all' );
		$this->assertSame(
			array( 'literary-inspired', 'dead-queers', 'none', 'happy-ending', 'fake-relationship', 'gal-pals', 'subtext', 'cliffhanger' ),
			array_column( $report['rows'], 'slug' )
		);
	}

	public function test_filter_keeps_one_category_but_totals_stay_whole(): void {
		$report = Trope_Category_Report::build( self::terms(), 'na' );
		$this->assertSame( 'na', $report['filter'] );
		$this->assertSame( array( 'literary-inspired', 'none', 'gal-pals', 'cliffhanger' ), array_column( $report['rows'], 'slug' ) );
		$this->assertSame( 7, $report['totals']['all'] );
	}

	public function test_an_unknown_filter_means_all(): void {
		$report = Trope_Category_Report::build( self::terms(), 'nonsense' );
		$this->assertSame( 'all', $report['filter'] );
		$this->assertCount( 7, $report['rows'] );
	}

	public function test_na_tropes_at_the_threshold_need_a_category(): void {
		$report = Trope_Category_Report::build( self::terms(), 'all' );
		$this->assertSame( 50, Trope_Category_Report::GAP_THRESHOLD );
		$this->assertTrue( self::row( $report, 'literary-inspired' )['gap'] );
		$this->assertTrue( self::row( $report, 'gal-pals' )['gap'] );
	}

	public function test_na_tropes_below_the_threshold_are_not_flagged(): void {
		$report = Trope_Category_Report::build( self::terms(), 'all' );
		$this->assertFalse( self::row( $report, 'cliffhanger' )['gap'] );
	}

	public function test_categorised_tropes_are_never_flagged(): void {
		$report = Trope_Category_Report::build( self::terms(), 'all' );
		$this->assertFalse( self::row( $report, 'dead-queers' )['gap'] );
		$this->assertFalse( self::row( $report, 'happy-ending' )['gap'] );
	}

	public function test_none_is_never_flagged(): void {
		$report = Trope_Category_Report::build( self::terms(), 'all' );
		$this->assertFalse( self::row( $report, 'none' )['gap'] );
	}

	public function test_own_rule_tags(): void {
		$report = Trope_Category_Report::build( self::terms(), 'all' );
		$this->assertSame( 'death', self::row( $report, 'dead-queers' )['own_rule'] );
		$this->assertSame( 'happy', self::row( $report, 'happy-ending' )['own_rule'] );
		$this->assertSame( 'none', self::row( $report, 'none' )['own_rule'] );
		$this->assertNull( self::row( $report, 'subtext' )['own_rule'] );
	}

	public function test_gap_count_covers_every_trope_whatever_the_filter(): void {
		$report = Trope_Category_Report::build( self::terms(), 'good' );
		$this->assertSame( 2, $report['gaps'] );
	}
}
