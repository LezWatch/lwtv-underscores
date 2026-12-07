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

	public function test_percentile_from_counts_nearest_rank(): void {
		// 10 searches: 100 ms x5, 200 ms x3, 900 ms x1, 2000 ms x1.
		$counts = array(
			array(
				'ms' => '200',
				'n'  => '3',
			),
			array(
				'ms' => '100',
				'n'  => '5',
			),
			array(
				'ms' => '2000',
				'n'  => '1',
			),
			array(
				'ms' => '900',
				'n'  => '1',
			),
		);

		$this->assertSame( 100, Search_Log_Report::percentile( $counts, 50 ) );
		$this->assertSame( 200, Search_Log_Report::percentile( $counts, 60 ) );
		$this->assertSame( 2000, Search_Log_Report::percentile( $counts, 95 ) );
		$this->assertSame( 100, Search_Log_Report::percentile( $counts, 0 ) );
		$this->assertSame( 2000, Search_Log_Report::percentile( $counts, 100 ) );
	}

	public function test_percentile_of_nothing_is_null(): void {
		$this->assertNull( Search_Log_Report::percentile( array(), 50 ) );
		$this->assertNull(
			Search_Log_Report::percentile(
				array(
					array(
						'ms' => '100',
						'n'  => '0',
					),
				),
				50
			)
		);
	}

	public function test_timing(): void {
		$this->assertSame(
			array(
				'p50_ms' => 370,
				'p95_ms' => 1200,
			),
			Search_Log_Report::timing(
				array(
					array(
						'ms' => '370',
						'n'  => '18',
					),
					array(
						'ms' => '1200',
						'n'  => '2',
					),
				)
			)
		);
	}

	public function test_change_against_previous_period(): void {
		$out = Search_Log_Report::change(
			array(
				'total'         => 1366,
				'zero_rate'     => 3.8,
				'p50_ms'        => 370,
				'fallback_rate' => 0.5,
			),
			array(
				'total'         => 1220,
				'zero_rate'     => 4.4,
				'p50_ms'        => 330,
				'fallback_rate' => 0.5,
			)
		);

		$this->assertSame(
			array(
				'total_pct'         => 12.0,
				'zero_rate_pts'     => -0.6,
				'p50_ms'            => 40,
				'fallback_rate_pts' => 0.0,
			),
			$out
		);
	}

	public function test_change_is_null_where_either_side_is_missing(): void {
		$out = Search_Log_Report::change(
			array(
				'total'         => 5,
				'zero_rate'     => 20.0,
				'p50_ms'        => 300,
				'fallback_rate' => 0.0,
			),
			array(
				'total'         => 0,
				'zero_rate'     => null,
				'p50_ms'        => null,
				'fallback_rate' => null,
			)
		);

		$this->assertSame(
			array(
				'total_pct'         => null,
				'zero_rate_pts'     => null,
				'p50_ms'            => null,
				'fallback_rate_pts' => null,
			),
			$out
		);
	}
}
