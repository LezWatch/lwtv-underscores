<?php
/**
 * Unit tests for the search log CSV rows.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Csv;

class SearchLogCsvTest extends TestCase {

	private function row( string $term ): array {
		return array(
			'created_at'       => '2026-11-30 05:30:00',
			'query_term'       => $term,
			'index_scope'      => 'shows',
			'hits'             => '12',
			'response_time_ms' => '88',
			'fallback'         => '1',
		);
	}

	public function test_csv_rows(): void {
		$tz  = new \DateTimeZone( 'America/New_York' );
		$out = Search_Log_Csv::rows( array( $this->row( 'supergirl' ) ), $tz );

		$this->assertSame( array( 'searched_at', 'term', 'scope', 'hits', 'response_ms', 'fallback' ), $out[0] );
		$this->assertSame( array( '2026-11-30 00:30:00', 'supergirl', 'shows', 12, 88, 'yes' ), $out[1] );
	}

	public function test_later_chunks_have_no_header(): void {
		$out = Search_Log_Csv::rows( array( $this->row( 'supergirl' ) ), new \DateTimeZone( 'UTC' ), false );

		$this->assertCount( 1, $out );
		$this->assertSame( 'supergirl', $out[0][1] );
		$this->assertSame( array(), Search_Log_Csv::rows( array(), new \DateTimeZone( 'UTC' ), false ) );
	}

	public function test_fallback_no(): void {
		$row             = $this->row( 'x' );
		$row['fallback'] = '0';
		$out             = Search_Log_Csv::rows( array( $row ), new \DateTimeZone( 'UTC' ) );

		$this->assertSame( 'no', $out[1][5] );
	}

	public function test_formula_terms_are_prefixed(): void {
		$tz = new \DateTimeZone( 'UTC' );

		$this->assertSame( "'=HYPERLINK(\"x\")", Search_Log_Csv::rows( array( $this->row( '=HYPERLINK("x")' ) ), $tz )[1][1] );
		$this->assertSame( "'+1", Search_Log_Csv::rows( array( $this->row( '+1' ) ), $tz )[1][1] );
		$this->assertSame( "'-x", Search_Log_Csv::rows( array( $this->row( '-x' ) ), $tz )[1][1] );
		$this->assertSame( "'@x", Search_Log_Csv::rows( array( $this->row( '@x' ) ), $tz )[1][1] );
		$this->assertSame( 'a=b', Search_Log_Csv::rows( array( $this->row( 'a=b' ) ), $tz )[1][1] );
	}
}
