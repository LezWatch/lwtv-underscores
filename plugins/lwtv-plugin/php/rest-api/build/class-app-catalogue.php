<?php
/**
 * Name: App Catalogue
 * Description: The catalogue body for lwtv/v2/app/catalogue: term dictionaries, show records and airing episodes.
 *
 * Pure: raw shows in, a body out. The envelope is added by the caller.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\CPTs\Shows\Scoring\Trope_Categories;

class App_Catalogue {

	/**
	 * Dictionary order in the response.
	 */
	const DICTIONARIES = array( 'tropes', 'genres', 'formats', 'countries', 'stations' );

	/**
	 * Build the catalogue body.
	 *
	 * @param array $raws             Raw shows, as App_Show_Record::build() takes them.
	 * @param array $airing           Airing entries, as App_Airing::build() returns them.
	 * @param array $trope_categories [ slug => category ], as Trope_Category_Store::map()
	 *                                returns it. A trope missing from it is 'na' (#911).
	 *
	 * @return array{terms: array<string, object>, shows: array<int, array>, airing: array<int, array>}
	 */
	public static function build( array $raws, array $airing = array(), array $trope_categories = array() ): array {
		$shows = array();
		$known = array();

		foreach ( $raws as $raw ) {
			$record                 = App_Show_Record::build( $raw );
			$shows[]                = $record;
			$known[ $record['id'] ] = true;
		}

		foreach ( $shows as $index => $record ) {
			$shows[ $index ]['similar'] = array_values(
				array_filter(
					$record['similar'],
					static fn( int $id ): bool => isset( $known[ $id ] )
				)
			);
		}

		usort( $shows, static fn( array $a, array $b ): int => $a['id'] <=> $b['id'] );

		return array(
			'terms'  => self::dictionaries( $raws, $trope_categories ),
			'shows'  => $shows,
			'airing' => array_values( $airing ),
		);
	}

	/**
	 * Dictionaries of the terms the given shows use, keyed by term id.
	 *
	 * Trope entries also carry their category, after name. The other
	 * dictionaries stay { slug, name }.
	 *
	 * @param array $raws             Raw shows.
	 * @param array $trope_categories [ slug => category ].
	 *
	 * @return array<string, object>
	 */
	private static function dictionaries( array $raws, array $trope_categories ): array {
		$maps = array_fill_keys( self::DICTIONARIES, array() );

		foreach ( $raws as $raw ) {
			$terms = is_array( $raw['terms'] ?? null ) ? $raw['terms'] : array();

			foreach ( self::DICTIONARIES as $field ) {
				$rows = is_array( $terms[ $field ] ?? null ) ? $terms[ $field ] : array();

				foreach ( $rows as $term_id => $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}

					$entry = array(
						'slug' => (string) ( $row['slug'] ?? '' ),
						'name' => App_Envelope::plain_text( (string) ( $row['name'] ?? '' ) ),
					);

					if ( 'tropes' === $field ) {
						$entry['category'] = Trope_Categories::category_for( $entry['slug'], $trope_categories );
					}

					$maps[ $field ][ (int) $term_id ] = $entry;
				}
			}
		}

		return array_map(
			static function ( array $map ): object {
				ksort( $map );

				return App_Envelope::dict( $map );
			},
			$maps
		);
	}
}
