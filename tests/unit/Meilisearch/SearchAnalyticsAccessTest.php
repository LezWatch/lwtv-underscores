<?php
/**
 * Unit tests for what the Search Analytics screen gets for admins and editors.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Analytics_Access;

class SearchAnalyticsAccessTest extends TestCase {

	/**
	 * Everything the page sends an admin.
	 *
	 * @return array
	 */
	private function full(): array {
		return array(
			'restPath'   => 'lwtv/v1/meili-analytics',
			'csvUrl'     => 'https://example.test/wp-admin/admin-post.php?action=lwtv_search_log_csv&_wpnonce=abc',
			'rulesUrl'   => 'https://example.test/wp-admin/admin.php?page=lwtv_meili_rules',
			'compareUrl' => 'https://example.test/wp-admin/admin.php?page=lwtv_meili_compare',
			'showsUrl'   => 'https://example.test/wp-admin/edit.php?post_type=post_type_shows&post_status=all',
			'dismissals' => 'lwtv/v1/meili-analytics/dismissals',
			'ranges'     => array( 7, 30, 90 ),
		);
	}

	public function test_admins_keep_every_value_and_can_manage(): void {
		$out = Search_Analytics_Access::screen_config( $this->full(), true );

		$this->assertTrue( $out['canManage'] );
		foreach ( $this->full() as $key => $value ) {
			$this->assertSame( $value, $out[ $key ], $key );
		}
	}

	public function test_editors_lose_the_admin_only_links(): void {
		$out = Search_Analytics_Access::screen_config( $this->full(), false );

		$this->assertFalse( $out['canManage'] );
		// The CSV nonce, Synonyms and Compare are admins only: never sent to an editor.
		$this->assertArrayNotHasKey( 'csvUrl', $out );
		$this->assertArrayNotHasKey( 'rulesUrl', $out );
		$this->assertArrayNotHasKey( 'compareUrl', $out );
	}

	public function test_editors_keep_what_reading_needs(): void {
		$out = Search_Analytics_Access::screen_config( $this->full(), false );

		$this->assertSame( 'lwtv/v1/meili-analytics', $out['restPath'] );
		$this->assertSame( 'lwtv/v1/meili-analytics/dismissals', $out['dismissals'] );
		$this->assertSame( array( 7, 30, 90 ), $out['ranges'] );
		// Editors can already edit shows.
		$this->assertArrayHasKey( 'showsUrl', $out );
	}

	public function test_a_passed_can_manage_is_overridden(): void {
		$in              = $this->full();
		$in['canManage'] = true;

		$this->assertFalse( Search_Analytics_Access::screen_config( $in, false )['canManage'] );
	}
}
