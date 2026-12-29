<?php
/**
 * Name: App Schema
 * Description: Response schemas for the lwtv/v2 app routes.
 *
 * The full contract belongs to the app (docs/api/app-catalogue-v1.md in
 * LezWatch/pwa, see docs/architecture/app-api.md). This only describes the
 * envelope and the top-level keys, so the generated reference points at
 * the contract instead of copying it.
 *
 * Pure: no WordPress calls, so it is unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Schemas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Rest_API\Build\Schema;

class App_Schema {

	/**
	 * Description for the `schema` query arg.
	 *
	 * @return string
	 */
	public static function schema_arg_description(): string {
		return __( 'Contract version. Only 1 exists; leave it out or send 1. Anything else answers 400 rest_invalid_param.', 'lwtv-underscores' );
	}

	/**
	 * /app/catalogue response.
	 *
	 * @return array
	 */
	public static function catalogue(): array {
		return Schema::route(
			__( 'App catalogue', 'lwtv-underscores' ),
			__( 'Every published show, and the episodes airing this week, for the LezWatch.TV app. Field-level contract: docs/api/app-catalogue-v1.md in LezWatch/pwa.', 'lwtv-underscores' ),
			self::envelope(
				array(
					'terms'  => Schema::scalar( 'object', __( 'Dictionaries of the tropes, genres, formats, countries and stations the returned shows use.', 'lwtv-underscores' ) ),
					'shows'  => Schema::list_of( Schema::scalar( 'object' ), __( 'Show records, sorted by id.', 'lwtv-underscores' ) ),
					'airing' => Schema::list_of( Schema::scalar( 'object' ), __( 'Episodes airing today through the next 7 days (site time), sorted by airs_at. Field contract: docs/api/app-catalogue-v1.md in LezWatch/pwa.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /app/availability response.
	 *
	 * @return array
	 */
	public static function availability(): array {
		return Schema::route(
			__( 'App availability', 'lwtv-underscores' ),
			__( 'Where each show streams, for the LezWatch.TV app. Field-level contract: docs/api/app-catalogue-v1.md in LezWatch/pwa.', 'lwtv-underscores' ),
			self::envelope(
				array(
					'attribution' => Schema::scalar( 'object', __( 'Credit for the streaming data source.', 'lwtv-underscores' ) ),
					'services'    => Schema::scalar( 'object' ),
					'providers'   => Schema::scalar( 'object' ),
					'regions'     => Schema::scalar( 'object' ),
					'shows'       => Schema::scalar( 'object', __( 'Show id, then region, then offer type, then provider ids.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * The envelope every app response starts with.
	 *
	 * @param array $body Body properties.
	 * @return array
	 */
	private static function envelope( array $body ): array {
		return Schema::obj(
			array(
				'schema_version' => Schema::scalar( 'integer', __( 'Always 1.', 'lwtv-underscores' ) ),
				'generated_at'   => Schema::scalar( 'string', __( 'UTC, Y-m-d\TH:i:s\Z.', 'lwtv-underscores' ), array( 'format' => 'date-time' ) ),
				'data_version'   => Schema::scalar( 'string', __( 'Twelve hex characters; changes when the data does.', 'lwtv-underscores' ) ),
			) + $body
		);
	}
}
