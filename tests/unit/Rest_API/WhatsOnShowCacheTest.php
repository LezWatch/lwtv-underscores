<?php
/**
 * Unit tests for the What's On per-show cache rules.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\Whats_On_Show_Cache;

class WhatsOnShowCacheTest extends TestCase {

	private const NOW = 1_800_000_000;

	public function test_key_is_prefixed_and_keyed_on_the_show_id(): void {
		$this->assertSame( 'lwtv_whats_on_show_123', Whats_On_Show_Cache::key( 123 ) );
	}

	public function test_an_array_whose_time_is_ahead_is_fresh(): void {
		$this->assertTrue( Whats_On_Show_Cache::is_fresh( array( 'time' => self::NOW + 1 ), self::NOW ) );
	}

	public function test_the_default_no_match_array_is_fresh_too(): void {
		// make_show_array() returns this when TVMaze has nothing. Caching it is
		// what stops a show with no match being re-requested until 01:00.
		$no_match = array(
			'time' => self::NOW + 3600,
			'name' => 'Some Show',
			'url'  => 'https://lezwatchtv.com/show/some-show/',
		);
		$this->assertTrue( Whats_On_Show_Cache::is_fresh( $no_match, self::NOW ) );
	}

	public function test_an_array_whose_time_has_come_is_stale(): void {
		$this->assertFalse( Whats_On_Show_Cache::is_fresh( array( 'time' => self::NOW ), self::NOW ) );
		$this->assertFalse( Whats_On_Show_Cache::is_fresh( array( 'time' => self::NOW - 1 ), self::NOW ) );
	}

	public function test_a_missing_or_malformed_value_is_stale(): void {
		// false is what get_transient() returns on a miss, and always under
		// LWTV_DISABLE_TRANSIENTS.
		$this->assertFalse( Whats_On_Show_Cache::is_fresh( false, self::NOW ) );
		$this->assertFalse( Whats_On_Show_Cache::is_fresh( '', self::NOW ) );
		$this->assertFalse( Whats_On_Show_Cache::is_fresh( array( 'next' => 'x' ), self::NOW ) );
		$this->assertFalse( Whats_On_Show_Cache::is_fresh( array( 'time' => 'soon' ), self::NOW ) );
		$this->assertFalse( Whats_On_Show_Cache::is_fresh( array( 'time' => false ), self::NOW ) );
	}

	public function test_ttl_runs_until_the_stored_time(): void {
		$this->assertSame( 3600, Whats_On_Show_Cache::ttl( array( 'time' => self::NOW + 3600 ), self::NOW ) );
	}

	public function test_ttl_is_never_zero_because_zero_means_never_expire(): void {
		// set_transient( $key, $value, 0 ) keeps the value forever.
		$this->assertSame( 1, Whats_On_Show_Cache::ttl( array( 'time' => self::NOW ), self::NOW ) );
		$this->assertSame( 1, Whats_On_Show_Cache::ttl( array( 'time' => self::NOW - 50 ), self::NOW ) );
		$this->assertSame( 1, Whats_On_Show_Cache::ttl( array(), self::NOW ) );
	}

	public function test_ttl_is_capped_at_a_day(): void {
		// 'tomorrow 01:00' is at most ~25 hours away (DST); a bad clock or
		// stored time shouldn't pin a value for longer than that.
		$this->assertSame( DAY_IN_SECONDS + 3600, Whats_On_Show_Cache::ttl( array( 'time' => self::NOW + 10 * DAY_IN_SECONDS ), self::NOW ) );
	}
}
