<?php
/**
 * Name: BYQ Schema
 * Description: Args and response schemas for /last-death, /on-this-day and
 * /when-died (the "Bury Your Queers" routes).
 *
 * Pure: no WordPress calls, so it is unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Schemas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Rest_API\Build\Route_Args;
use LWTV\Rest_API\Build\Schema;

class BYQ_Schema {

	/**
	 * /last-death response.
	 *
	 * @return array
	 */
	public static function last_death(): array {
		return Schema::route(
			__( 'Last Death', 'lwtv-underscores' ),
			__( 'The most recent queer character death.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'id'    => Schema::scalar( 'integer', __( 'Character post ID.', 'lwtv-underscores' ) ),
					'slug'  => Schema::scalar( 'string' ),
					'name'  => Schema::scalar( 'string' ),
					'url'   => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
					'shows' => Schema::list_of( Schema::scalar( 'string' ), __( 'Show post IDs, as strings.', 'lwtv-underscores' ) ),
					'died'  => Schema::scalar( 'integer', __( 'Unix timestamp of the death date.', 'lwtv-underscores' ) ),
					'date'  => Schema::list_of( Schema::scalar( 'string' ), __( 'Death dates as Ymd (20260628).', 'lwtv-underscores' ) ),
					'since' => Schema::scalar( 'integer', __( 'Seconds since the death.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /on-this-day/{date} args.
	 *
	 * @return array
	 */
	public static function on_this_day_args(): array {
		return array(
			'date' => Route_Args::path(
				'string',
				__( 'Month and day as MM-DD (12-25 is 25 December). Defaults to today, in the site timezone.', 'lwtv-underscores' )
			),
		);
	}

	/**
	 * /on-this-day response.
	 *
	 * @return array
	 */
	public static function on_this_day(): array {
		return Schema::route(
			__( 'On This Day', 'lwtv-underscores' ),
			__( 'Characters who died on a month and day, in any year. When nobody did, the only key is "none", with id 0 and the name "No One".', 'lwtv-underscores' ),
			self::on_this_day_body()
		);
	}

	/**
	 * The /on-this-day body, shared with /of-the-day/death.
	 *
	 * @return array
	 */
	public static function on_this_day_body(): array {
		return Schema::keyed(
			Schema::obj(
				array(
					'id'   => Schema::scalar( array( 'string', 'integer' ), __( 'Character post ID (a string), or 0 for "none".', 'lwtv-underscores' ) ),
					'name' => Schema::scalar( 'string' ),
					'url'  => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
					'died' => Schema::scalar( array( 'integer', 'string' ), __( 'Year of death, or "n/a" for "none".', 'lwtv-underscores' ) ),
				)
			),
			__( 'Keyed by character slug.', 'lwtv-underscores' )
		);
	}

	/**
	 * /when-died/{name} args.
	 *
	 * @return array
	 */
	public static function when_died_args(): array {
		return array(
			'name' => Route_Args::path( 'string', __( 'Character slug.', 'lwtv-underscores' ) ),
		);
	}

	/**
	 * /when-died response.
	 *
	 * @return array
	 */
	public static function when_died(): array {
		return Schema::route(
			__( 'When Died', 'lwtv-underscores' ),
			__( 'When one character died. A slug that matches no dead character answers 200 with id 0 and the name "No Name".', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'id'    => Schema::scalar( array( 'string', 'integer' ), __( 'Character post ID (a string), or 0 when not found.', 'lwtv-underscores' ) ),
					'name'  => Schema::scalar( 'string' ),
					'shows' => Schema::scalar( 'string', __( 'Show names, comma-separated, or "None".', 'lwtv-underscores' ) ),
					'url'   => Schema::scalar( 'string', __( 'Character URL, or "None".', 'lwtv-underscores' ) ),
					'died'  => Schema::scalar( 'string', __( 'Death date as Y-m-d, or "None".', 'lwtv-underscores' ) ),
				)
			)
		);
	}
}
