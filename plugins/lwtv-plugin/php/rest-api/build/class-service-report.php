<?php
/**
 * Rows for the Streaming Services admin page (PWA Management).
 *
 * Takes the app's own availability response, decoded, and says for each
 * service which TMDB providers it holds, how each one got there, how many
 * LWTV shows and regions it covers, and anything an editor may want to check.
 * Pure: no WordPress calls. It reads the app's output and never changes it.
 *
 * See docs/architecture/app-api.md#streaming-services-page.
 *
 * @package lwtv-plugin
 */

namespace LWTV\Rest_API\Build;

use LWTV\_Helpers\Tmdb_Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Service_Report {

	/**
	 * Row flags, in the order a row lists them.
	 */
	const FLAG_FALLBACK      = 'fallback';
	const FLAG_TERM_FALLBACK = 'term_fallback';
	const FLAG_COLLISION     = 'collision';
	const FLAG_NO_TERM       = 'no_term';

	/**
	 * Build the report.
	 *
	 * @param array<string, mixed>                          $payload        The availability response, json_decode()d to arrays, envelope included.
	 * @param array<int, array{slug: string, name: string}> $overrides      Provider id => the service an editor assigned.
	 * @param array<string, int>                            $override_terms Service slug => the term that claims it.
	 *
	 * @return array{generated_at: string, totals: array{services: int, providers: int, regions: int, unassigned: int}, rows: list<array{slug: string, name: string, shows: int, regions: int, term_id: ?int, flags: list<string>, providers: list<array{id: int, name: string, reason: string, reseller: bool}>}>}
	 */
	public static function build( array $payload, array $overrides, array $override_terms ): array {
		$services  = self::dict( $payload['services'] ?? null );
		$providers = self::dict( $payload['providers'] ?? null );
		$regions   = self::dict( $payload['regions'] ?? null );
		$shows     = self::dict( $payload['shows'] ?? null );

		$names = array();
		foreach ( $providers as $id => $provider ) {
			$names[ (int) $id ] = array( 'name' => (string) ( is_array( $provider ) ? ( $provider['name'] ?? '' ) : '' ) );
		}
		$reasons = Service_Map::reasons( $names, $overrides );

		// Service slug => provider rows, and the count of providers with no service.
		$by_service = array();
		$unassigned = 0;
		foreach ( $names as $id => $name ) {
			$slug = is_array( $providers[ $id ] ?? null ) ? ( $providers[ $id ]['service'] ?? null ) : null;

			if ( ! is_string( $slug ) || '' === $slug ) {
				++$unassigned;
				continue;
			}

			$by_service[ $slug ][] = array(
				'id'       => $id,
				'name'     => $name['name'],
				'reason'   => $reasons[ $id ],
				'reseller' => 1 === preg_match( Tmdb_Providers::RESELLER_PATTERN, $name['name'] ),
			);
		}

		$show_counts   = self::show_counts( $shows, $providers );
		$region_counts = array();
		foreach ( $regions as $region ) {
			$list = is_array( $region ) && is_array( $region['services'] ?? null ) ? $region['services'] : array();
			foreach ( array_unique( array_map( 'strval', $list ) ) as $slug ) {
				$region_counts[ $slug ] = ( $region_counts[ $slug ] ?? 0 ) + 1;
			}
		}

		$rows = array();
		foreach ( $services as $slug => $service ) {
			$slug    = (string) $slug;
			$name    = (string) ( is_array( $service ) ? ( $service['name'] ?? '' ) : '' );
			$term_id = isset( $override_terms[ $slug ] ) ? (int) $override_terms[ $slug ] : null;

			$rows[] = array(
				'slug'      => $slug,
				'name'      => $name,
				'shows'     => $show_counts[ $slug ] ?? 0,
				'regions'   => $region_counts[ $slug ] ?? 0,
				'term_id'   => $term_id,
				'flags'     => self::flags( $slug, $name, $term_id ),
				'providers' => $by_service[ $slug ] ?? array(),
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return ( $b['shows'] <=> $a['shows'] )
					?: strnatcasecmp( $a['name'], $b['name'] )
					?: strcmp( $a['slug'], $b['slug'] );
			}
		);

		return array(
			'generated_at' => (string) ( $payload['generated_at'] ?? '' ),
			'totals'       => array(
				'services'   => count( $rows ),
				'providers'  => count( $names ),
				'regions'    => count( $regions ),
				'unassigned' => $unassigned,
			),
			'rows'         => $rows,
		);
	}

	/**
	 * Distinct shows per service, counting only the types the app treats as watchable.
	 *
	 * @param array<int|string, mixed> $shows     Show id => region => type => provider ids.
	 * @param array<int|string, mixed> $providers Provider id => its dictionary entry.
	 *
	 * @return array<string, int> Service slug => show count.
	 */
	private static function show_counts( array $shows, array $providers ): array {
		$seen = array();
		foreach ( $shows as $show_id => $by_region ) {
			if ( ! is_array( $by_region ) ) {
				continue;
			}

			foreach ( $by_region as $types ) {
				if ( ! is_array( $types ) ) {
					continue;
				}

				foreach ( Tmdb_Providers::DISPLAY_TYPES as $type ) {
					foreach ( (array) ( $types[ $type ] ?? array() ) as $id ) {
						$slug = is_array( $providers[ $id ] ?? null ) ? ( $providers[ $id ]['service'] ?? null ) : null;
						if ( is_string( $slug ) && '' !== $slug ) {
							$seen[ $slug ][ (string) $show_id ] = true;
						}
					}
				}
			}
		}

		return array_map( 'count', $seen );
	}

	/**
	 * What an editor may want to check about one service.
	 *
	 * @param string   $slug    The service's slug.
	 * @param string   $name    The service's name.
	 * @param int|null $term_id The term that claims it, if any.
	 *
	 * @return list<string>
	 */
	private static function flags( string $slug, string $name, ?int $term_id ): array {
		$expected = Service_Map::slug( $name );
		$flags    = array();

		if ( '' === $expected ) {
			$flags[] = null === $term_id ? self::FLAG_FALLBACK : self::FLAG_TERM_FALLBACK;
		} elseif ( null === $term_id && $slug !== $expected ) {
			$flags[] = self::FLAG_COLLISION;
		}

		if ( null === $term_id ) {
			$flags[] = self::FLAG_NO_TERM;
		}

		return $flags;
	}

	/**
	 * A decoded dictionary, or none. An empty `{}` decodes to `[]`.
	 *
	 * @param mixed $value Decoded value.
	 *
	 * @return array<int|string, mixed>
	 */
	private static function dict( $value ): array {
		return is_array( $value ) ? $value : array();
	}
}
