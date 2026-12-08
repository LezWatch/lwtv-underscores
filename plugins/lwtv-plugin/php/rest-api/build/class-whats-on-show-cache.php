<?php
/**
 * Name: What's On Show Cache
 * Description: Rules for the per-show What's On cache (key, freshness, TTL).
 *
 * Whats_On_JSON::get_show_details() caches the array make_show_array() builds
 * in a transient until its 'time' (tomorrow 01:00). That includes the default
 * array returned when TVMaze has no match, so a show with no match is not
 * looked up again until then.
 *
 * Pure: no WordPress calls, so it is unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Whats_On_Show_Cache {

	/**
	 * Transient name prefix; the show's post ID is appended.
	 */
	public const PREFIX = 'lwtv_whats_on_show_';

	/**
	 * Longest TTL we will set. 'tomorrow 01:00' is at most 25 hours away
	 * (DST), so anything beyond that is a bad stored time.
	 */
	public const MAX_TTL = DAY_IN_SECONDS + 3600;

	/**
	 * Transient name for a show.
	 *
	 * @param int $show_id Show post ID.
	 * @return string
	 */
	public static function key( int $show_id ): string {
		return self::PREFIX . $show_id;
	}

	/**
	 * Whether a cached value can be served as-is.
	 *
	 * Fresh means an array with an integer 'time' still in the future. A
	 * transient miss (false) or anything malformed is stale.
	 *
	 * @param mixed $cached The cached value.
	 * @param int   $now    Current Unix time.
	 * @return bool
	 */
	public static function is_fresh( $cached, int $now ): bool {
		return is_array( $cached )
			&& isset( $cached['time'] )
			&& is_int( $cached['time'] )
			&& $now < $cached['time'];
	}

	/**
	 * Seconds to keep a freshly built array.
	 *
	 * Runs until the array's own 'time', at least 1 (set_transient() treats 0
	 * as "never expire") and at most MAX_TTL.
	 *
	 * @param array $show_array The array from make_show_array().
	 * @param int   $now        Current Unix time.
	 * @return int
	 */
	public static function ttl( array $show_array, int $now ): int {
		$expires = ( isset( $show_array['time'] ) && is_int( $show_array['time'] ) ) ? $show_array['time'] : $now;

		return max( 1, min( self::MAX_TTL, $expires - $now ) );
	}
}
