<?php
/**
 * Unit tests for the search log report shapes.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Mask;
use LWTV\Meilisearch\Build\Search_Log_Report;

class SearchLogReportTest extends TestCase {

	public function test_constants(): void {
		$this->assertSame( 50, Search_Log_Report::LIMIT );
		$this->assertSame( 1500, Search_Log_Report::SLOW_MS );
	}

	public function test_summary_rates(): void {
		$out = Search_Log_Report::summary(
			array(
				'total'        => '10',
				'zero'         => '2',
				'non_fallback' => '8',
				'fallback'     => '2',
				'avg_ms'       => '345.6',
			)
		);

		$this->assertSame(
			array(
				'total'         => 10,
				'zero_rate'     => 25.0,
				'avg_ms'        => 346,
				'fallback_rate' => 20.0,
			),
			$out
		);
	}

	public function test_summary_empty(): void {
		$out = Search_Log_Report::summary(
			array(
				'total'        => '0',
				'zero'         => '0',
				'non_fallback' => '0',
				'fallback'     => '0',
				'avg_ms'       => null,
			)
		);

		$this->assertSame(
			array(
				'total'         => 0,
				'zero_rate'     => null,
				'avg_ms'        => null,
				'fallback_rate' => null,
			),
			$out
		);
	}

	public function test_rows_shapes_and_flags_masked(): void {
		$out = Search_Log_Report::rows(
			array(
				array(
					'query_term'  => Search_Log_Mask::PLACEHOLDER,
					'index_scope' => 'actors',
					'searches'    => '4',
					'avg_hits'    => '2.345',
					'avg_ms'      => '1500.5',
					'fallbacks'   => '1',
				),
				array(
					'query_term'  => 'supergirl',
					'index_scope' => 'shows',
					'searches'    => '3',
				),
			)
		);

		$this->assertSame(
			array(
				'term'      => '(hidden name)',
				'scope'     => 'actors',
				'searches'  => 4,
				'avg_hits'  => 2.3,
				'avg_ms'    => 1501,
				'fallbacks' => 1,
				'masked'    => true,
			),
			$out[0]
		);
		$this->assertSame(
			array(
				'term'     => 'supergirl',
				'scope'    => 'shows',
				'searches' => 3,
				'masked'   => false,
			),
			$out[1]
		);
	}

	public function test_rows_keeps_null_avg_hits_for_all_fallback_group(): void {
		// AVG( CASE WHEN used_fallback = 0 ... ) is NULL when every row fell back.
		$out = Search_Log_Report::rows(
			array(
				array(
					'query_term'  => 'supergirl',
					'index_scope' => 'all',
					'searches'    => '2',
					'avg_hits'    => null,
				),
			)
		);

		$this->assertArrayHasKey( 'avg_hits', $out[0] );
		$this->assertNull( $out[0]['avg_hits'] );
		$this->assertSame(
			array(
				'term'     => 'supergirl',
				'scope'    => 'all',
				'searches' => 2,
				'avg_hits' => null,
				'masked'   => false,
			),
			$out[0]
		);
	}
}
