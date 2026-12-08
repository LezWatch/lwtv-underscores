<?php
/**
 * Name: Global Schema
 * Description: Args and response schemas for the smaller public routes:
 * /export, /imdb, /list, /of-the-day, /what-happened, /whats-on, /wikidata.
 *
 * Every arg is documented-only (Route_Args::documented), so the callbacks
 * keep answering exactly as they did before these were declared.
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

class Global_Schema {

	/**
	 * /export/{type} values.
	 */
	const EXPORT_TYPES = array( 'actor', 'actors', 'character', 'characters', 'show', 'shows', 'list', 'wiki', 'raw', 'full' );

	/**
	 * /export/full/characters/{tax} values.
	 */
	const EXPORT_TAXONOMIES = array( 'cliches', 'gender', 'sexuality', 'romantic' );

	/**
	 * /list/{type} and /export/{list|wiki|raw}/{item} values.
	 */
	const POST_TYPES = array( 'shows', 'characters', 'actors' );

	/**
	 * /of-the-day/{type} values. Anything else serves `character`.
	 */
	const OTD_TYPES = array( 'character', 'show', 'birthday', 'death' );

	/**
	 * /of-the-day/{type}/{format} values. `tweet` is the old name for
	 * socialmedia; anything else serves `default`.
	 */
	const OTD_FORMATS = array( 'default', 'socialmedia', 'json', 'table', 'tweet' );

	/**
	 * /whats-on/{when} values (a Y-m-d date also works).
	 */
	const WHATS_ON_WHEN = array( 'today', 'tonight', 'now', 'tomorrow', 'week', 'show' );

	/**
	 * Args for an /export route.
	 *
	 * @param string[] $segments Path segments the route has.
	 * @return array
	 */
	public static function export_args( array $segments ): array {
		$all = array(
			'type' => Route_Args::path(
				'string',
				__( 'actor, character or show: one record, named by {item}. list or wiki: every record of the post type in {item}, with a description. raw: every record of {item} with its fields. full: characters by taxonomy term. Unknown values answer 400.', 'lwtv-underscores' ),
				array( 'enum' => self::EXPORT_TYPES )
			),
			'item' => Route_Args::path(
				'string',
				__( 'For actor/character/show: the post slug. For list, wiki and raw: actors, characters or shows. For full: characters (the only one supported). Defaults to "unknown".', 'lwtv-underscores' )
			),
			'tax'  => Route_Args::path(
				'string',
				__( 'For full: the taxonomy. Without it, full answers the term count for each.', 'lwtv-underscores' ),
				array( 'enum' => self::EXPORT_TAXONOMIES )
			),
			'term' => Route_Args::path(
				'string',
				__( 'For full: a term slug in {tax}. Without it, full answers the character count per term.', 'lwtv-underscores' )
			),
		);
		return array_intersect_key( $all, array_flip( $segments ) );
	}

	/**
	 * /export response.
	 *
	 * @return array
	 */
	public static function export(): array {
		$record = Schema::obj(
			array(
				'uid'         => Schema::scalar( 'integer', __( 'Post ID.', 'lwtv-underscores' ) ),
				'id'          => Schema::scalar( 'string', __( 'Post slug.', 'lwtv-underscores' ) ),
				'name'        => Schema::scalar( 'string' ),
				'description' => Schema::scalar( 'string', __( 'One plain-English sentence.', 'lwtv-underscores' ) ),
			)
		);
		$base   = array(
			'uid'  => Schema::scalar( 'integer', __( 'Post ID.', 'lwtv-underscores' ) ),
			'id'   => Schema::scalar( 'string', __( 'Post slug.', 'lwtv-underscores' ) ),
			'name' => Schema::scalar( 'string' ),
		);
		$string = Schema::scalar( 'string' );
		$hidden = __( 'An entry can be an empty array when the record is hidden.', 'lwtv-underscores' );

		return Schema::route(
			__( 'Export', 'lwtv-underscores' ),
			__( 'Basic data on shows, actors and characters. The shape depends on {type}; each branch is titled with the request that produces it.', 'lwtv-underscores' ),
			Schema::variants(
				array(
					'actor, character, show'       => $record,
					'list, wiki'                   => Schema::list_of( $record ),
					'raw/actors'                   => Schema::list_of(
						Schema::obj(
							$base + array(
								'born'      => $string,
								'died'      => $string,
								'sexuality' => $string,
								'gender'    => $string,
								'website'   => $string,
								'imdb'      => $string,
								'wikipedia' => $string,
								'twitter'   => $string,
								'instagram' => $string,
							)
						),
						$hidden
					),
					'raw/characters'               => Schema::list_of(
						Schema::obj(
							$base + array(
								'sexuality' => $string,
								'gender'    => $string,
								'show'      => $string,
								'actor'     => $string,
							)
						),
						$hidden
					),
					'raw/shows'                    => Schema::list_of(
						Schema::obj(
							$base + array(
								'format'   => $string,
								'nation'   => $string,
								'airdates' => Schema::scalar( 'string', __( 'Start-end years, e.g. 2004-2009 or 2019-now.', 'lwtv-underscores' ) ),
								'stations' => $string,
								'imdb'     => Schema::scalar( 'string', __( 'IMDb URL, or empty.', 'lwtv-underscores' ) ),
							)
						),
						$hidden
					),
					'full/characters'              => Schema::keyed( Schema::scalar( 'string', __( 'A number, sent as a string.', 'lwtv-underscores' ) ), __( 'Term count per taxonomy: cliches, gender, sexuality, romantic.', 'lwtv-underscores' ) ),
					'full/characters/{tax}'        => Schema::keyed( Schema::scalar( 'integer' ), __( 'Character count keyed by term slug.', 'lwtv-underscores' ) ),
					'full/characters/{tax}/{term}' => Schema::keyed(
						Schema::obj(
							array(
								'id'        => Schema::scalar( 'integer' ),
								'name'      => $string,
								'url'       => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
								'image'     => Schema::scalar( array( 'string', 'boolean' ), __( 'Image URL, or false.', 'lwtv-underscores' ) ),
								'sexuality' => Schema::list_of( $string ),
								'gender'    => Schema::list_of( $string ),
								'cliches'   => Schema::scalar( 'string', __( 'Semicolon-separated.', 'lwtv-underscores' ) ),
								'shows'     => Schema::scalar( 'string', __( 'Show, role and years, e.g. "Show - recurring (2023)".', 'lwtv-underscores' ) ),
							)
						),
						__( 'Keyed by character slug.', 'lwtv-underscores' )
					),
				)
			)
		);
	}

	/**
	 * /imdb/{id} args.
	 *
	 * @return array
	 */
	public static function imdb_args(): array {
		return array(
			'id' => Route_Args::path( 'string', __( 'An IMDb ID: tt… for a show, nm… for an actor. Anything else answers 400.', 'lwtv-underscores' ) ),
		);
	}

	/**
	 * /imdb response.
	 *
	 * @return array
	 */
	public static function imdb(): array {
		return Schema::route(
			__( 'IMDb lookup', 'lwtv-underscores' ),
			__( 'The LezWatch.TV show or actor for an IMDb ID. /imdb with no ID answers 400.', 'lwtv-underscores' ),
			Schema::variants(
				array(
					'tt (show)'  => Schema::obj(
						array(
							'id'    => Schema::scalar( 'string', __( 'Post ID, as a string.', 'lwtv-underscores' ) ),
							'name'  => Schema::scalar( 'string' ),
							'url'   => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
							'score' => Schema::scalar( 'string', __( 'Show score, as a string.', 'lwtv-underscores' ) ),
						)
					),
					'nm (actor)' => Schema::obj(
						array(
							'id'   => Schema::scalar( 'integer', __( 'Post ID.', 'lwtv-underscores' ) ),
							'name' => Schema::scalar( 'string' ),
							'url'  => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
						)
					),
				)
			)
		);
	}

	/**
	 * /list/{type} args.
	 *
	 * @return array
	 */
	public static function list_args(): array {
		return array(
			'type' => Route_Args::path( 'string', __( 'Post type to list. Anything else answers 400; /list alone answers 400 too.', 'lwtv-underscores' ), array( 'enum' => self::POST_TYPES ) ),
		);
	}

	/**
	 * /list response.
	 *
	 * @return array
	 */
	public static function list_schema(): array {
		$entry = fn( string $flag, string $description ) => Schema::keyed(
			Schema::obj(
				array(
					'title' => Schema::scalar( 'string' ),
					'url'   => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
					$flag   => Schema::scalar( 'string', $description ),
				)
			),
			__( 'Keyed by post ID.', 'lwtv-underscores' )
		);

		return Schema::route(
			__( 'List', 'lwtv-underscores' ),
			__( 'Every published show, character or actor, with its URL.', 'lwtv-underscores' ),
			Schema::variants(
				array(
					'shows'      => $entry( 'onair', __( 'yes or no.', 'lwtv-underscores' ) ),
					'characters' => $entry( 'status', __( 'alive or dead.', 'lwtv-underscores' ) ),
					'actors'     => $entry( 'queer', __( 'yes or no.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * Args for an /of-the-day route.
	 *
	 * @param string[] $segments Path segments the route has.
	 * @return array
	 */
	public static function otd_args( array $segments ): array {
		$all = array(
			'type'   => Route_Args::path(
				'string',
				__( 'What to pick. Unknown values serve a character. /of-the-day alone is character.', 'lwtv-underscores' ),
				array( 'enum' => self::OTD_TYPES )
			),
			'format' => Route_Args::path(
				'string',
				__( 'Output style. socialmedia (or the older tweet) changes the birthday and death text; character and show answer the same shape whatever the format. Unknown values serve default.', 'lwtv-underscores' ),
				array( 'enum' => self::OTD_FORMATS )
			),
		);
		return array_intersect_key( $all, array_flip( $segments ) );
	}

	/**
	 * /of-the-day response.
	 *
	 * @return array
	 */
	public static function otd(): array {
		$string = Schema::scalar( 'string' );
		$common = array(
			'id'      => Schema::scalar( 'string', __( 'Post ID, as a string.', 'lwtv-underscores' ) ),
			'pid'     => Schema::scalar( 'string', __( 'Same as id.', 'lwtv-underscores' ) ),
			'name'    => $string,
			'url'     => Schema::scalar( 'string', '', array( 'format' => 'uri' ) ),
			'image'   => Schema::scalar( 'string', __( 'Image URL.', 'lwtv-underscores' ) ),
			'hashtag' => $string,
		);

		return Schema::route(
			__( 'Of The Day', 'lwtv-underscores' ),
			__( 'A character and a show are picked every day at midnight (site time), along with actors who have birthdays and characters who died on this day.', 'lwtv-underscores' ),
			Schema::variants(
				array(
					'character'         => Schema::obj(
						$common + array(
							'status' => Schema::scalar( 'string', __( 'alive or dead.', 'lwtv-underscores' ) ),
							'shows'  => Schema::scalar( 'string', __( 'Show names, comma-separated.', 'lwtv-underscores' ) ),
						)
					),
					'show'              => Schema::obj(
						$common + array(
							'loved'      => Schema::scalar( 'string', __( 'yes or no.', 'lwtv-underscores' ) ),
							'score'      => Schema::scalar( 'string', __( 'Show score, as a string.', 'lwtv-underscores' ) ),
							'characters' => Schema::scalar( 'string', __( 'Character count, as a string.', 'lwtv-underscores' ) ),
						)
					),
					'birthday'          => Schema::obj(
						array(
							'date'      => Schema::scalar( 'string', __( 'Today as MM-DD.', 'lwtv-underscores' ) ),
							'birthdays' => Schema::scalar( 'string', __( 'An HTML list by default; hashtags with ages for socialmedia.', 'lwtv-underscores' ) ),
						)
					),
					'death'             => BYQ_Schema::on_this_day_body(),
					'death/socialmedia' => Schema::obj( array( 'content' => Schema::scalar( 'string', __( 'Ready-to-post text, or NONE.', 'lwtv-underscores' ) ) ) ),
				)
			)
		);
	}

	/**
	 * /what-happened/{date} args.
	 *
	 * @return array
	 */
	public static function what_happened_args(): array {
		return array(
			'date' => Route_Args::path(
				'string',
				__( 'YYYY, YYYY-MM or YYYY-MM-DD. Defaults to the current year. A future year is treated as last year; a year before the first queer character answers 400.', 'lwtv-underscores' )
			),
		);
	}

	/**
	 * /what-happened response.
	 *
	 * @return array
	 */
	public static function what_happened(): array {
		$int = Schema::scalar( 'integer' );
		return Schema::route(
			__( 'What Happened', 'lwtv-underscores' ),
			__( 'Counts for a year, month or day.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'dead_year'  => Schema::scalar( 'integer', __( 'Characters who died in the year.', 'lwtv-underscores' ) ),
					'dead'       => Schema::scalar( 'integer', __( 'Characters who died in the period asked for.', 'lwtv-underscores' ) ),
					'posts'      => Schema::scalar( 'integer', __( 'Blog posts published.', 'lwtv-underscores' ) ),
					'shows'      => Schema::scalar( 'integer', __( 'Shows added.', 'lwtv-underscores' ) ),
					'characters' => Schema::scalar( 'integer', __( 'Characters added.', 'lwtv-underscores' ) ),
					'actors'     => Schema::scalar( 'integer', __( 'Actors added.', 'lwtv-underscores' ) ),
					'on_air'     => Schema::obj(
						array(
							'for_year' => Schema::scalar( array( 'integer', 'null' ) ),
							'current'  => $int,
							'started'  => $int,
							'ended'    => $int,
						)
					),
				)
			)
		);
	}

	/**
	 * Args for a /whats-on route.
	 *
	 * @param string[] $segments Path segments the route has.
	 * @return array
	 */
	public static function whats_on_args( array $segments ): array {
		$all = array(
			'when' => Route_Args::path(
				'string',
				__( 'today (also tonight, now), tomorrow, week, show, or a Y-m-d date. Anything else answers 200 with {"404": "No valid calendar found."}.', 'lwtv-underscores' )
			),
			'name' => Route_Args::path(
				'string',
				__( 'With show: the show slug. With week: a Y-m-d date in the week to list.', 'lwtv-underscores' )
			),
		);
		return array_intersect_key( $all, array_flip( $segments ) );
	}

	/**
	 * /whats-on response.
	 *
	 * @return array
	 */
	public static function whats_on(): array {
		$string = Schema::scalar( 'string' );
		return Schema::route(
			__( "What's On", 'lwtv-underscores' ),
			__( 'Episodes airing soon, from the TV calendar.', 'lwtv-underscores' ),
			Schema::variants(
				array(
					'today, tomorrow, week, date' => Schema::list_of(
						Schema::obj(
							array(
								'show'    => $string,
								'title'   => Schema::scalar( 'string', __( 'Episode title and number.', 'lwtv-underscores' ) ),
								'airdate' => Schema::scalar( 'string', __( 'e.g. December 08, 2026.', 'lwtv-underscores' ) ),
								'airtime' => Schema::scalar( 'string', __( 'e.g. 12:00 PM, in the site timezone.', 'lwtv-underscores' ) ),
								'nextep'  => $string,
								'count'   => Schema::scalar( 'integer' ),
							)
						)
					),
					'nothing on'                  => Schema::obj( array( 'none' => Schema::scalar( 'string', __( 'A sentence saying nothing is on.', 'lwtv-underscores' ) ) ) ),
					'show'                        => Schema::obj(
						array(
							'pretty'       => Schema::scalar( 'string', __( 'A sentence about the next episode in the next 30 days. The only key when there is none.', 'lwtv-underscores' ) ),
							'next'         => $string,
							'next_summary' => $string,
							'tvmaze'       => Schema::scalar( 'string', __( 'TVMaze episode URL.', 'lwtv-underscores' ) ),
						)
					),
					'unknown when'                => Schema::obj( array( '404' => $string ) ),
				)
			)
		);
	}

	/**
	 * /wikidata/{who_dat} args.
	 *
	 * @return array
	 */
	public static function wikidata_args(): array {
		return array(
			'who_dat' => Route_Args::path(
				'string',
				__( 'An actor: post ID, slug, IMDb ID (nm…) or WikiData QID (Q…).', 'lwtv-underscores' )
			),
		);
	}

	/**
	 * /wikidata response.
	 *
	 * @return array
	 */
	public static function wikidata(): array {
		return Schema::route(
			__( 'WikiData', 'lwtv-underscores' ),
			__( 'The WikiData record LezWatch.TV holds for an actor. Every miss, including /wikidata alone, answers 200 with an "error" key.', 'lwtv-underscores' ),
			Schema::variants(
				array(
					'found'     => Schema::list_of(
						Schema::keyed(
							Schema::obj(
								array(
									'id'       => Schema::scalar( 'string', __( 'Post ID, as a string.', 'lwtv-underscores' ) ),
									'name'     => Schema::scalar( 'string' ),
									'wikidata' => Schema::scalar( 'string', __( 'WikiData QID.', 'lwtv-underscores' ) ),
								)
							),
							__( 'Keyed by post ID.', 'lwtv-underscores' )
						)
					),
					'not found' => Schema::obj( array( 'error' => Schema::scalar( 'string' ) ) ),
				)
			)
		);
	}
}
