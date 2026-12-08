<?php
/**
 * Name: Stats Schema
 * Description: Args and response schema for /lwtv/v1/stats/.
 *
 * TYPES and FORMATS are the lists Stats_JSON validates against, so the
 * documented enum and the accepted values can't drift apart. Every
 * type/format pair has a response branch; StatsSchemaTest checks that.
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

class Stats_Schema {

	/**
	 * Statistics groups. `none` (also what /stats/ serves) is the
	 * characters summary.
	 */
	const TYPES = array( 'characters', 'actors', 'shows', 'death', 'years', 'first-year', 'stations', 'nations', 'none' );

	/**
	 * Formats each group accepts. Groups not listed ignore the format.
	 */
	const FORMATS = array(
		'characters' => array( 'simple', 'complex', 'sexuality', 'gender', 'romantic', 'cliches', 'on-air', 'id' ),
		'actors'     => array( 'simple', 'complex', 'sexuality', 'gender', 'queer-irl', 'id' ),
		'shows'      => array( 'simple', 'complex', 'nations', 'formats', 'stars', 'triggers', 'loved', 'we-love-it', 'worth-it', 'tropes', 'genres', 'intersections', 'on-air', 'id', 'name' ),
		'death'      => array( 'simple', 'complex', 'years', 'years-keyed', 'list' ),
	);

	/**
	 * Formats that read the {page} segment, and what it means for each.
	 */
	const PAGE_FORMATS = array( 'complex', 'id', 'name' );

	/**
	 * Every format any group accepts, in a stable order.
	 *
	 * @return string[]
	 */
	public static function all_formats(): array {
		return array_values( array_unique( array_merge( ...array_values( self::FORMATS ) ) ) );
	}

	/**
	 * Args for one of the four stats routes.
	 *
	 * @param string[] $segments Path segments the route has: type, format, page.
	 * @return array
	 */
	public static function args( array $segments ): array {
		$args = array();

		if ( in_array( 'type', $segments, true ) ) {
			$args['type'] = Route_Args::path(
				'string',
				__( 'Statistics group. Unknown groups answer 404.', 'lwtv-underscores' ),
				array( 'enum' => self::TYPES )
			);
		}

		if ( in_array( 'format', $segments, true ) ) {
			$args['format'] = Route_Args::path(
				'string',
				__( 'Which breakdown to return. characters: simple, complex, sexuality, gender, romantic, cliches, on-air, id. actors: simple, complex, sexuality, gender, queer-irl, id. shows: simple, complex, nations, formats, stars, triggers, loved (or we-love-it), worth-it, tropes, genres, intersections, on-air, id, name. death: simple, complex, years, years-keyed, list. Other groups ignore it. A format the group does not have answers 404.', 'lwtv-underscores' ),
				array( 'enum' => self::all_formats() )
			);
		}

		$page = __( 'For complex: the page number (100 per page). For id: a post ID. For shows/name: a show slug.', 'lwtv-underscores' );
		if ( in_array( 'page', $segments, true ) ) {
			$args['page'] = Route_Args::path( 'string', $page );
		} elseif ( in_array( 'format', $segments, true ) ) {
			// Without the segment, ?page= is read the same way.
			$args['page'] = Route_Args::documented( array( 'integer', 'string' ), $page, array( 'default' => 1 ) );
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
			__( 'Statistics', 'lwtv-underscores' ),
			__( 'Counts and breakdowns for characters, actors, shows and deaths. The shape depends on the group and format; each branch below is titled group/format. /stats/ alone is characters/simple.', 'lwtv-underscores' ),
			Schema::variants( self::branches() )
		);
	}

	/**
	 * Response shape for every group/format pair, keyed `group/format`.
	 * Groups without formats are keyed by the group alone.
	 *
	 * @return array<string,array>
	 */
	public static function branches(): array {
		$term       = self::term_count();
		$name_count = Schema::obj(
			array(
				'name'  => Schema::scalar( 'string' ),
				'count' => Schema::scalar( 'integer' ),
			)
		);
		$year_count = Schema::keyed(
			Schema::obj(
				array(
					'name'  => Schema::scalar( 'integer', __( 'The year.', 'lwtv-underscores' ) ),
					'count' => Schema::scalar( 'integer' ),
					'url'   => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
				)
			),
			__( 'Keyed by year.', 'lwtv-underscores' )
		);
		$taxonomy   = Schema::list_of(
			Schema::obj(
				array(
					'slug'            => Schema::scalar( 'string' ),
					'name'            => Schema::scalar( 'string' ),
					'show_count'      => Schema::scalar( 'string', __( 'A number, sent as a string.', 'lwtv-underscores' ) ),
					'character_count' => Schema::scalar( 'string', __( 'A number, sent as a string.', 'lwtv-underscores' ) ),
					'dead_count'      => Schema::scalar( 'string', __( 'A number, sent as a string.', 'lwtv-underscores' ) ),
				)
			)
		);

		$character = array(
			'id'        => Schema::scalar( 'integer' ),
			'died'      => Schema::list_of( Schema::scalar( 'string' ), __( 'Death dates, Y-m-d.', 'lwtv-underscores' ) ),
			'actors'    => Schema::scalar( 'integer' ),
			'shows'     => Schema::scalar( 'integer' ),
			'gender'    => Schema::scalar( 'string' ),
			'sexuality' => Schema::scalar( 'string' ),
			'url'       => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
		);
		$actor     = array(
			'id'         => Schema::scalar( 'integer' ),
			'characters' => Schema::scalar( 'string', __( 'Number of characters, sent as a string.', 'lwtv-underscores' ) ),
			'dead_chars' => Schema::scalar( 'string', __( 'Number of dead characters, sent as a string.', 'lwtv-underscores' ) ),
			'gender'     => Schema::scalar( 'string' ),
			'sexuality'  => Schema::scalar( 'string' ),
			'queer'      => Schema::scalar( 'string', '', array( 'enum' => array( 'yes', 'no' ) ) ),
			'url'        => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
		);
		$show      = array(
			'id'              => Schema::scalar( 'integer' ),
			'nations'         => Schema::scalar( 'string', __( 'Comma-separated.', 'lwtv-underscores' ) ),
			'stations'        => Schema::scalar( 'string', __( 'Comma-separated.', 'lwtv-underscores' ) ),
			'worth_it'        => Schema::scalar( 'string' ),
			'trigger'         => Schema::scalar( 'string' ),
			'star'            => Schema::scalar( 'string' ),
			'loved'           => Schema::scalar( 'string' ),
			'chars_total'     => Schema::scalar( 'string', __( 'A number, sent as a string.', 'lwtv-underscores' ) ),
			'chars_dead'      => Schema::scalar( 'string', __( 'A number, sent as a string.', 'lwtv-underscores' ) ),
			'chars_sexuality' => Schema::keyed( Schema::scalar( 'integer' ), __( 'Character count keyed by sexuality slug.', 'lwtv-underscores' ) ),
			'chars_gender'    => Schema::keyed( Schema::scalar( 'integer' ), __( 'Character count keyed by gender slug.', 'lwtv-underscores' ) ),
			'url'             => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
		);

		$by_post  = __( 'Keyed by post slug (unique), 100 per page. The title is in each entry as name.', 'lwtv-underscores' );
		$named    = fn( array $fields ) => Schema::obj( array( 'name' => Schema::scalar( 'string', __( 'The post title.', 'lwtv-underscores' ) ) ) + $fields );
		$by_slug  = __( 'Keyed by term slug.', 'lwtv-underscores' );
		$summary  = Schema::obj(
			array(
				'total'                => Schema::scalar( 'integer' ),
				'dead'                 => Schema::scalar( 'integer' ),
				'genders'              => Schema::scalar( 'integer' ),
				'sexualities'          => Schema::scalar( 'integer' ),
				'romantic_orientation' => Schema::scalar( 'integer' ),
				'cliches'              => Schema::scalar( 'integer' ),
			)
		);
		$wrap     = fn( string $key, array $inner ) => Schema::obj( array( $key => $inner ) );
		$on_air   = $wrap( 'on_air', $year_count );
		$string_n = Schema::scalar( 'string', __( 'A number, sent as a string.', 'lwtv-underscores' ) );

		return array(
			'characters/simple'    => $summary,
			'characters/complex'   => Schema::keyed( $named( $character ), $by_post ),
			'characters/sexuality' => $wrap( 'characters', Schema::keyed( $term, $by_slug ) ),
			'characters/gender'    => $wrap( 'characters', Schema::keyed( $term, $by_slug ) ),
			'characters/romantic'  => $wrap( 'characters', Schema::keyed( $term, $by_slug ) ),
			'characters/cliches'   => $wrap( 'characters', Schema::keyed( $term, $by_slug ) ),
			'characters/on-air'    => $on_air,
			'characters/id'        => Schema::obj( array( 'name' => Schema::scalar( 'string' ) ) + $character ),

			'actors/simple'        => Schema::obj(
				array(
					'total'     => $string_n,
					'gender'    => $string_n,
					'sexuality' => $string_n,
				)
			),
			'actors/complex'       => Schema::keyed( $named( $actor ), $by_post ),
			'actors/sexuality'     => $wrap( 'actors', Schema::keyed( $term, $by_slug ) ),
			'actors/gender'        => $wrap( 'actors', Schema::keyed( $term, $by_slug ) ),
			'actors/queer-irl'     => $wrap(
				'queer_irl',
				Schema::obj(
					array(
						'queer'     => $term,
						'not_queer' => $term,
					)
				)
			),
			'actors/id'            => Schema::obj( array( 'name' => Schema::scalar( 'string' ) ) + $actor ),

			'shows/simple'         => Schema::obj(
				array(
					'total'    => $string_n,
					'stations' => $string_n,
					'nations'  => $string_n,
					'formats'  => $string_n,
					'genres'   => $string_n,
				)
			),
			'shows/complex'        => Schema::keyed( $named( $show ), $by_post ),
			'shows/nations'        => $taxonomy,
			'shows/formats'        => $wrap(
				'shows',
				Schema::list_of(
					Schema::obj(
						array(
							'slug'  => Schema::scalar( 'string' ),
							'name'  => Schema::scalar( 'string' ),
							'count' => $string_n,
						)
					)
				)
			),
			'shows/stars'          => $wrap( 'shows', Schema::keyed( $term, __( 'Keyed by star: gold, silver, bronze, anti.', 'lwtv-underscores' ) ) ),
			'shows/triggers'       => $wrap( 'shows', Schema::keyed( $term, __( 'Keyed by level: high, medium, low.', 'lwtv-underscores' ) ) ),
			'shows/loved'          => $wrap( 'we_love_it', Schema::keyed( $term, __( 'we_love and we_do_not_love.', 'lwtv-underscores' ) ) ),
			'shows/we-love-it'     => $wrap( 'we_love_it', Schema::keyed( $term, __( 'we_love and we_do_not_love.', 'lwtv-underscores' ) ) ),
			'shows/worth-it'       => $wrap( 'worth_it', Schema::keyed( $term, __( 'Keyed by rating: yes, meh, no, tbd.', 'lwtv-underscores' ) ) ),
			'shows/tropes'         => $wrap( 'shows', Schema::keyed( $term, $by_slug ) ),
			'shows/genres'         => $wrap( 'shows', Schema::keyed( $term, $by_slug ) ),
			'shows/intersections'  => $wrap( 'shows', Schema::keyed( $term, $by_slug ) ),
			'shows/on-air'         => $on_air,
			'shows/id'             => Schema::obj( array( 'title' => Schema::scalar( 'string' ) ) + $show ),
			'shows/name'           => Schema::obj( array( 'title' => Schema::scalar( 'string' ) ) + $show ),

			'death/simple'         => Schema::obj(
				array(
					'characters' => Schema::obj(
						array(
							'dead'  => Schema::scalar( 'integer' ),
							'alive' => Schema::scalar( 'integer' ),
						)
					),
					'shows'      => Schema::obj(
						array(
							'death'    => Schema::scalar( 'integer', __( 'Shows with at least one dead character.', 'lwtv-underscores' ) ),
							'no-death' => Schema::scalar( 'integer' ),
						)
					),
				)
			),
			'death/complex'        => Schema::obj(
				array(
					'shows'     => Schema::keyed( $name_count, __( 'all_dead, some_dead, no_dead.', 'lwtv-underscores' ) ),
					'sexuality' => Schema::keyed( $name_count, $by_slug ),
					'gender'    => Schema::keyed( $name_count, $by_slug ),
				)
			),
			'death/years'          => Schema::list_of(
				Schema::obj(
					array(
						'death_year'  => Schema::scalar( 'integer' ),
						'death_count' => Schema::scalar( 'integer' ),
					)
				),
				__( 'Only years with deaths.', 'lwtv-underscores' )
			),
			'death/years-keyed'    => $year_count,
			'death/list'           => Schema::keyed(
				Schema::obj(
					array(
						'date'  => Schema::scalar( 'string', __( 'Y-m-d.', 'lwtv-underscores' ) ),
						'chars' => Schema::keyed(
							Schema::obj(
								array(
									'name' => Schema::scalar( 'string' ),
									'url'  => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
								)
							),
							__( 'Keyed by character post ID.', 'lwtv-underscores' )
						),
						'since' => Schema::scalar( 'string', __( 'Time since the previous death.', 'lwtv-underscores' ) ),
						'most'  => Schema::scalar( 'integer' ),
					)
				),
				__( 'Keyed by death date, newest first.', 'lwtv-underscores' )
			),

			'years'                => self::with_description( $year_count, __( 'Every year from the first queer character to now, newest first, including years with no deaths.', 'lwtv-underscores' ) ),
			'first-year'           => Schema::obj( array( 'first' => Schema::scalar( 'string', __( 'The year of the first queer character on TV.', 'lwtv-underscores' ) ) ) ),
			'stations'             => $taxonomy,
			'nations'              => $taxonomy,
			'none'                 => $summary,
		);
	}

	/**
	 * A `{count, name, url}` term breakdown entry.
	 *
	 * @return array
	 */
	private static function term_count(): array {
		return Schema::obj(
			array(
				'count' => Schema::scalar( 'integer' ),
				'name'  => Schema::scalar( 'string' ),
				'url'   => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
			)
		);
	}

	/**
	 * Set a schema's description.
	 *
	 * @param array  $schema      Schema node.
	 * @param string $description Description.
	 * @return array
	 */
	private static function with_description( array $schema, string $description ): array {
		$schema['description'] = $description;
		return $schema;
	}
}
