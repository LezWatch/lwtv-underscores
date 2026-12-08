<?php
/**
 * Name: This Year Schema
 * Description: Args and response schema for /lwtv/v1/this-year/.
 *
 * SLICES must match the keys of This_Year_JSON::SLICES, and every type
 * needs a response branch. ThisYearSchemaTest checks both.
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

class This_Year_Schema {

	/**
	 * Count views.
	 */
	const COUNT_TYPES = array( 'year', 'ten-years' );

	/**
	 * Full-list views (This_Year_JSON::SLICES keys).
	 */
	const SLICES = array( 'characters', 'dead', 'shows', 'started', 'canceled' );

	/**
	 * Args for one of the This Year routes.
	 *
	 * @param string[] $segments Path segments the route has: type, year.
	 * @return array
	 */
	public static function args( array $segments ): array {
		$args = array();

		if ( in_array( 'type', $segments, true ) ) {
			$args['type'] = Route_Args::path(
				'string',
				__( 'year: counts for the year. ten-years: counts for the eleven years ending in {year}. characters, dead, shows, started, canceled: the full list for that year. Unknown values answer 404.', 'lwtv-underscores' ),
				array( 'enum' => array_merge( self::COUNT_TYPES, self::SLICES ) )
			);
		}

		if ( in_array( 'year', $segments, true ) ) {
			$args['year'] = Route_Args::path(
				'integer',
				__( 'A four-digit year from the first year with a queer character on TV to the current year. Defaults to the current year; out of range answers 400.', 'lwtv-underscores' )
			);
		}

		return $args;
	}

	/**
	 * Route schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return Schema::route(
			__( 'This Year', 'lwtv-underscores' ),
			__( 'What happened on TV in one year: counts by default, or a full list for one slice. Each branch is titled with the type that produces it.', 'lwtv-underscores' ),
			Schema::variants( self::branches() )
		);
	}

	/**
	 * Response shape per type.
	 *
	 * @return array<string,array>
	 */
	public static function branches(): array {
		$counts = array(
			'characters' => Schema::scalar( 'integer', __( 'Characters on air.', 'lwtv-underscores' ) ),
			'dead'       => Schema::scalar( 'integer', __( 'Characters who died.', 'lwtv-underscores' ) ),
			'shows'      => Schema::scalar( 'integer', __( 'Shows on air.', 'lwtv-underscores' ) ),
			'started'    => Schema::scalar( 'integer', __( 'Shows that started.', 'lwtv-underscores' ) ),
			'canceled'   => Schema::scalar( 'integer', __( 'Shows that ended.', 'lwtv-underscores' ) ),
		);

		$character = Schema::obj(
			array(
				'slug'        => Schema::scalar( 'string' ),
				'name'        => Schema::scalar( 'string' ),
				'dead'        => Schema::scalar( 'boolean' ),
				'death_years' => Schema::list_of( Schema::scalar( 'string' ) ),
				'last_death'  => Schema::scalar( 'string' ),
			)
		);
		$show      = Schema::obj(
			array(
				'slug'    => Schema::scalar( 'string' ),
				'name'    => Schema::scalar( 'string' ),
				'started' => Schema::scalar( 'boolean', __( 'Started this year.', 'lwtv-underscores' ) ),
				'ended'   => Schema::scalar( 'boolean', __( 'Ended this year.', 'lwtv-underscores' ) ),
			)
		);
		$year      = Schema::scalar( 'integer' );
		$slice     = fn( string $key, array $items ) => Schema::obj(
			array(
				'year' => $year,
				$key   => $items,
			)
		);

		return array(
			'year'       => Schema::obj( array( 'year' => $year ) + $counts ),
			'ten-years'  => Schema::keyed( Schema::obj( $counts ), __( 'Keyed by year, oldest first.', 'lwtv-underscores' ) ),
			'characters' => $slice( 'characters', Schema::keyed( $character, __( 'Keyed by character slug.', 'lwtv-underscores' ) ) ),
			'dead'       => $slice( 'dead', Schema::list_of( $character ) ),
			'shows'      => $slice( 'shows', Schema::list_of( $show ) ),
			'started'    => $slice( 'started', Schema::list_of( $show ) ),
			'canceled'   => $slice( 'canceled', Schema::list_of( $show ) ),
		);
	}
}
