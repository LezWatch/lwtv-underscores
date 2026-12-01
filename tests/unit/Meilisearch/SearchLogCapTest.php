<?php
/**
 * Unit tests for the search-log per-minute cap.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Cap;

class SearchLogCapTest extends TestCase {

	public function test_allow_below_cap(): void {
		$this->assertTrue( Search_Log_Cap::allow( 119 ) );
		$this->assertFalse( Search_Log_Cap::allow( 120 ) );
	}
}
