<?php
/**
 * Unit tests for the search log dedupe rule.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Dedupe;
use LWTV\Meilisearch\Build\Search_Log_Mask;

class SearchLogDedupeTest extends TestCase {

	private function prev( string $term, int $at = 100 ): array {
		return array(
			'id'   => 7,
			'term' => $term,
			'at'   => $at,
		);
	}

	public function test_window(): void {
		$this->assertSame( 5, Search_Log_Dedupe::WINDOW );
	}

	public function test_no_previous_inserts(): void {
		$this->assertNull( Search_Log_Dedupe::decide( null, 'super', 100 ) );
	}

	public function test_extension_within_window_updates(): void {
		$this->assertSame( 7, Search_Log_Dedupe::decide( $this->prev( 'super' ), 'supergirl', 104 ) );
	}

	public function test_backspace_updates(): void {
		$this->assertSame( 7, Search_Log_Dedupe::decide( $this->prev( 'supergirl' ), 'super', 102 ) );
	}

	public function test_backspace_then_new_branch_updates(): void {
		$this->assertSame( 7, Search_Log_Dedupe::decide( $this->prev( 'super' ), 'superman', 102 ) );
	}

	public function test_unrelated_term_inserts(): void {
		$this->assertNull( Search_Log_Dedupe::decide( $this->prev( 'super' ), 'batwoman', 102 ) );
	}

	public function test_window_edge(): void {
		$this->assertNull( Search_Log_Dedupe::decide( $this->prev( 'super' ), 'supergirl', 105 ) );
		$this->assertSame( 7, Search_Log_Dedupe::decide( $this->prev( 'super' ), 'supergirl', 104 ) );
	}

	public function test_case_insensitive_prefix(): void {
		$this->assertSame( 7, Search_Log_Dedupe::decide( $this->prev( 'Super' ), 'supergirl', 101 ) );
	}

	public function test_masked_previous_never_merges(): void {
		$this->assertNull( Search_Log_Dedupe::decide( $this->prev( Search_Log_Mask::PLACEHOLDER ), '(hidden name) x', 101 ) );
	}

	public function test_malformed_previous_inserts(): void {
		$this->assertNull( Search_Log_Dedupe::decide( array(), 'super', 100 ) );
		$this->assertNull( Search_Log_Dedupe::decide( array( 'id' => 7 ), 'super', 100 ) );
		$this->assertNull(
			Search_Log_Dedupe::decide(
				array(
					'id'   => 'x',
					'term' => 'super',
					'at'   => 100,
				),
				'super',
				101
			)
		);
		$this->assertNull(
			Search_Log_Dedupe::decide(
				array(
					'id'   => 7,
					'term' => array( 'a' ),
					'at'   => 100,
				),
				'super',
				101
			)
		);
		$this->assertNull(
			Search_Log_Dedupe::decide(
				array(
					'id'   => 7,
					'term' => 'super',
					'at'   => null,
				),
				'super',
				101
			)
		);
	}
}
