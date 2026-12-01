<?php
/**
 * Unit tests for the app routes' page-cache purge list.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\App_Purge;

class AppPurgeTest extends TestCase {

	public function test_bare_url_and_schema_one_are_both_purged(): void {
		$this->assertSame(
			array(
				'https://example.test/wp-json/lwtv/v2/app/catalogue',
				'https://example.test/wp-json/lwtv/v2/app/catalogue?schema=1',
			),
			App_Purge::urls( 'https://example.test/wp-json/lwtv/v2/app/catalogue' )
		);
	}

	public function test_trailing_slash_and_existing_query_are_dropped_first(): void {
		$this->assertSame(
			array(
				'https://example.test/wp-json/lwtv/v2/app/availability',
				'https://example.test/wp-json/lwtv/v2/app/availability?schema=1',
			),
			App_Purge::urls( 'https://example.test/wp-json/lwtv/v2/app/availability/?schema=1' )
		);
	}

	public function test_every_schema_version_gets_a_variant(): void {
		$this->assertCount( 1 + count( App_Purge::SCHEMA_VARIANTS ), App_Purge::urls( 'https://example.test/x' ) );
		$this->assertSame( array( 1 ), App_Purge::SCHEMA_VARIANTS );
	}

	public function test_empty_url_purges_nothing(): void {
		$this->assertSame( array(), App_Purge::urls( '' ) );
	}
}
