<?php
/**
 * Unit tests for the failed-search worklist.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Mask;
use LWTV\Meilisearch\Build\Search_Log_Worklist;

class SearchLogWorklistTest extends TestCase {

	/**
	 * A grouped SQL row, as $wpdb returns it (numbers as strings).
	 *
	 * @param string      $term         Term.
	 * @param string      $scope        Scope.
	 * @param int         $zero         Non-fallback searches with no hits.
	 * @param int         $hit_searches Non-fallback searches with hits.
	 * @param string|null $avg_hits     Average hits over the searches with hits.
	 * @param string|null $last_zero_at Latest zero-hit search, UTC.
	 * @return array
	 */
	private function row( string $term, string $scope, int $zero, int $hit_searches = 0, ?string $avg_hits = null, ?string $last_zero_at = '2026-12-06 12:00:00' ): array {
		return array(
			'query_term'   => $term,
			'index_scope'  => $scope,
			'zero'         => (string) $zero,
			'hit_searches' => (string) $hit_searches,
			'avg_hits'     => $avg_hits,
			'last_zero_at' => $zero > 0 ? $last_zero_at : null,
		);
	}

	public function test_constants(): void {
		$this->assertSame( 30, Search_Log_Worklist::RESURFACE_DAYS );
		$this->assertSame( 3, Search_Log_Worklist::MIN_LETTERS );
	}

	public function test_key_folds_case_and_spacing(): void {
		$this->assertSame( 'the hunting wives', Search_Log_Worklist::key( '  The   Hunting Wives ' ) );
		$this->assertSame( 'тело', Search_Log_Worklist::key( 'Тело' ) );
	}

	public function test_merges_scopes_of_one_term(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'aptycial', 'all', 3 ),
				$this->row( 'aptycial', 'shows', 2 ),
			)
		);

		$this->assertCount( 1, $out['items'] );
		$item = $out['items'][0];
		$this->assertSame( 'aptycial', $item['term'] );
		$this->assertSame( 5, $item['searches'] );
		$this->assertSame(
			array(
				array(
					'scope'    => 'all',
					'searches' => 3,
				),
				array(
					'scope'    => 'shows',
					'searches' => 2,
				),
			),
			$item['scopes']
		);
		$this->assertSame( 'never', $item['group'] );
	}

	public function test_merges_case_variants_and_shows_the_most_searched_spelling(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'renako', 'shows', 1 ),
				$this->row( 'Renako', 'characters', 3 ),
			)
		);

		$this->assertCount( 1, $out['items'] );
		$this->assertSame( 'Renako', $out['items'][0]['term'] );
		$this->assertSame( 'renako', $out['items'][0]['key'] );
		$this->assertSame( 4, $out['items'][0]['searches'] );
		// Scopes are ordered most searched first.
		$this->assertSame( 'characters', $out['items'][0]['scopes'][0]['scope'] );
	}

	public function test_found_elsewhere_when_another_scope_has_hits(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'the hunting wives', 'shows', 8 ),
				$this->row( 'The hunting wives', 'all', 0, 20, '42.0' ),
			)
		);

		$item = $out['items'][0];
		$this->assertSame( 'elsewhere', $item['group'] );
		$this->assertSame( 8, $item['searches'] );
		$this->assertSame(
			array(
				array(
					'scope'    => 'shows',
					'searches' => 8,
				),
			),
			$item['scopes']
		);
		$this->assertSame(
			array(
				array(
					'scope'    => 'all',
					'avg_hits' => 42.0,
				),
			),
			$item['found_in']
		);
	}

	public function test_hits_in_the_same_scope_are_not_elsewhere(): void {
		// Some searches in Shows found nothing, others in Shows found it: not a scope miss.
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'wildwitch', 'shows', 3, 1, '1.0' ),
			)
		);

		$this->assertSame( 'never', $out['items'][0]['group'] );
		$this->assertSame( array(), $out['items'][0]['found_in'] );
	}

	public function test_terms_without_zero_searches_are_left_out(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'Black doves', 'all', 0, 14, '544.0' ),
			)
		);

		$this->assertSame( array(), $out['items'] );
		$this->assertSame( 0, $out['counts']['all'] );
	}

	public function test_noise_is_digits_symbols_or_under_three_letters(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( '00000', 'all', 1 ),
				$this->row( '4911', 'all', 1 ),
				$this->row( 'ab', 'all', 1 ),
				$this->row( '!!?', 'all', 1 ),
				$this->row( 'Liget29', 'all', 2 ),
				$this->row( 'Dig', 'all', 1 ),
			)
		);

		$groups = array_column( $out['items'], 'group', 'term' );
		$this->assertSame( 'noise', $groups['00000'] );
		$this->assertSame( 'noise', $groups['4911'] );
		$this->assertSame( 'noise', $groups['ab'] );
		$this->assertSame( 'noise', $groups['!!?'] );
		$this->assertSame( 'never', $groups['Liget29'] );
		$this->assertSame( 'never', $groups['Dig'] );
	}

	public function test_counts_leave_noise_out_of_all(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'the hunting wives', 'shows', 8 ),
				$this->row( 'the hunting wives', 'all', 0, 20, '42.0' ),
				$this->row( 'Dustfall', 'all', 3 ),
				$this->row( 'visionquest', 'all', 3 ),
				$this->row( '00000', 'all', 1 ),
			)
		);

		$this->assertSame(
			array(
				'all'       => 3,
				'elsewhere' => 1,
				'never'     => 2,
				'noise'     => 1,
			),
			$out['counts']
		);
	}

	public function test_sorted_by_searches_then_term(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'visionquest', 'all', 3 ),
				$this->row( 'alef', 'all', 2 ),
				$this->row( 'Dustfall', 'all', 3 ),
				$this->row( 'aptycial', 'all', 5 ),
			)
		);

		$this->assertSame( array( 'aptycial', 'Dustfall', 'visionquest', 'alef' ), array_column( $out['items'], 'term' ) );
	}

	public function test_masked_terms_never_appear_or_count(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( Search_Log_Mask::PLACEHOLDER, 'actors', 9 ),
				$this->row( 'Dustfall', 'all', 3 ),
			)
		);

		$this->assertSame( array( 'Dustfall' ), array_column( $out['items'], 'term' ) );
		$this->assertSame( 1, $out['counts']['all'] );
	}

	public function test_new_when_not_failed_in_the_previous_period(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'Dustfall', 'all', 3 ),
				$this->row( 'aptycial', 'all', 5 ),
			),
			array( 'previous' => array( 'Aptycial' ) )
		);

		$new = array_column( $out['items'], 'new', 'term' );
		$this->assertTrue( $new['Dustfall'] );
		$this->assertFalse( $new['aptycial'] );
	}

	public function test_dismissed_terms_are_hidden_and_counted(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'Dustfall', 'all', 3, 0, null, '2026-12-06 12:00:00' ),
				$this->row( 'aptycial', 'all', 5 ),
			),
			array( 'dismissed' => array( 'dustfall' => '2026-12-01 09:00:00' ) )
		);

		$this->assertSame( array( 'aptycial' ), array_column( $out['items'], 'term' ) );
		$this->assertSame( 1, $out['counts']['all'] );
		$this->assertSame( 1, $out['dismissed'] );
	}

	public function test_dismissed_term_resurfaces_when_it_fails_after_30_days(): void {
		$out = Search_Log_Worklist::build(
			array(
				// Last failed 31 days after it was dismissed.
				$this->row( 'Dustfall', 'all', 3, 0, null, '2026-12-02 09:00:01' ),
			),
			array( 'dismissed' => array( 'dustfall' => '2026-11-01 09:00:00' ) )
		);

		$this->assertSame( array( 'Dustfall' ), array_column( $out['items'], 'term' ) );
		$this->assertSame( 0, $out['dismissed'] );
	}

	public function test_dismissed_term_stays_hidden_within_30_days(): void {
		$out = Search_Log_Worklist::build(
			array(
				// Exactly 30 days after: still hidden.
				$this->row( 'Dustfall', 'all', 3, 0, null, '2026-12-01 09:00:00' ),
			),
			array( 'dismissed' => array( 'dustfall' => '2026-11-01 09:00:00' ) )
		);

		$this->assertSame( array(), $out['items'] );
		$this->assertSame( 1, $out['dismissed'] );
	}

	public function test_resurfacing_uses_the_latest_failure_across_scopes(): void {
		$out = Search_Log_Worklist::build(
			array(
				$this->row( 'Dustfall', 'all', 1, 0, null, '2026-11-05 09:00:00' ),
				$this->row( 'Dustfall', 'shows', 1, 0, null, '2026-12-10 09:00:00' ),
			),
			array( 'dismissed' => array( 'dustfall' => '2026-11-01 09:00:00' ) )
		);

		$this->assertSame( array( 'Dustfall' ), array_column( $out['items'], 'term' ) );
	}

	public function test_dismissed_keys_are_folded_too(): void {
		$out = Search_Log_Worklist::build(
			array( $this->row( 'Dustfall', 'all', 3 ) ),
			array( 'dismissed' => array( 'DUSTFALL ' => '2026-12-05 09:00:00' ) )
		);

		$this->assertSame( array(), $out['items'] );
	}

	public function test_empty_input(): void {
		$this->assertSame(
			array(
				'items'     => array(),
				'counts'    => array(
					'all'       => 0,
					'elsewhere' => 0,
					'never'     => 0,
					'noise'     => 0,
				),
				'dismissed' => 0,
			),
			Search_Log_Worklist::build( array() )
		);
	}
}
