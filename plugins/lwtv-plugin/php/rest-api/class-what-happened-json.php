<?php
/**
 * Description: REST-API: What Happened
 *
 * The code that runs the What Happened API service
 * - What Happened: Outputs data based on what happened in a given year.
 */

namespace LWTV\Rest_API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Queeries\Post_Meta_And_Tax;
use LWTV\Queeries\Post_Type;
use LWTV\Rest_API\Build\Death_Month_Count;
use LWTV\CPTs\Actors as CPT_Actors;
use LWTV\CPTs\Characters as CPT_Characters;
use LWTV\CPTs\Shows as CPT_Shows;
use LWTV\CPTs\Shows\Airdates;
use LWTV\Statistics\Build\Dead;
use LWTV\Rest_API\Schemas\Global_Schema;

class What_Happened_JSON {

	/**
	 * How many shows to prime the meta cache for at a time.
	 *
	 * Matches the debugger collectors. Large enough that the per-batch query
	 * count is negligible, small enough that the primed cache does not hold
	 * every show's meta at once.
	 */
	const META_BATCH = 200;

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'rest_api_init' ) );
	}

	/**
	 * Rest API init
	 *
	 * Creates callbacks
	 *   - /lwtv/v1/what-happened/
	 *   - /lwtv/v1/what-happened/YYYY-MM-DD
	 *   - /lwtv/v1/what-happened/YYYY-MM
	 *   - /lwtv/v1/what-happened/YYYY
	 */
	public function rest_api_init() {
		register_rest_route(
			'lwtv/v1',
			'/what-happened/',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'what_happened_rest_api_callback' ),
					'permission_callback' => '__return_true',
				),
				'schema' => array( Global_Schema::class, 'what_happened' ),
			)
		);
		register_rest_route(
			'lwtv/v1',
			'/what-happened/(?P<date>[\d]{4}-[\d]{2}-[\d]{2})',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'what_happened_rest_api_callback' ),
					'permission_callback' => '__return_true',
					'args'                => Global_Schema::what_happened_args(),
				),
				'schema' => array( Global_Schema::class, 'what_happened' ),
			)
		);
		register_rest_route(
			'lwtv/v1',
			'/what-happened/(?P<date>[\d]{4}-[\d]{2})',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'what_happened_rest_api_callback' ),
					'permission_callback' => '__return_true',
					'args'                => Global_Schema::what_happened_args(),
				),
				'schema' => array( Global_Schema::class, 'what_happened' ),
			)
		);
		register_rest_route(
			'lwtv/v1',
			'/what-happened/(?P<date>[\d]{4})',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'what_happened_rest_api_callback' ),
					'permission_callback' => '__return_true',
					'args'                => Global_Schema::what_happened_args(),
				),
				'schema' => array( Global_Schema::class, 'what_happened' ),
			)
		);
	}

	/**
	 * Rest API Callback for What Happened
	 */
	public function what_happened_rest_api_callback( $data ) {

		// Create the date with regards to timezones
		$timestamp = time();
		$dt        = new \DateTime( 'now', new \DateTimeZone( LWTV_TIMEZONE ) ); //first argument "must" be a string
		$dt->setTimestamp( $timestamp ); //adjust the object to correct timestamp

		$params   = $data->get_params();
		$the_date = ( isset( $params['date'] ) && '' !== $params['date'] ) ? $params['date'] : $dt->format( 'Y' );
		$response = $this->what_happened( $the_date );
		return $response;
	}

	public function what_happened( $date = false ) {

		// Create the date with regards to timezones
		$timestamp = time();
		$dt        = new \DateTime( 'now', new \DateTimeZone( LWTV_TIMEZONE ) ); //first argument "must" be a string
		$dt->setTimestamp( $timestamp ); //adjust the object to correct timestamp

		$date        = ( ! $date ) ? $dt->format( 'Y' ) : $date;
		$count_array = array();

		// Figure out what date we're working with here...
		if ( preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $date ) ) {
			$format   = 'day';
			$datetime = $dt->createFromFormat( 'Y-m-d', $date );
		}
		if ( preg_match( '/^[0-9]{4}-[0-9]{2}$/', $date ) ) {
			$format   = 'month';
			$datetime = $dt->createFromFormat( 'Y-m', $date );
		}
		if ( preg_match( '/^[0-9]{4}$/', $date ) ) {
			$format   = 'year';
			$datetime = $dt->createFromFormat( 'Y', $date );
		}

		if ( empty( $format ) || empty( $datetime ) ) {
			return new \WP_Error( 'invalid_date', 'The date provided is not valid.', array( 'status' => 400 ) );
		}

		// If it's the future, be smarter than Alexa...
		if ( $datetime->format( 'Y' ) > gmdate( 'Y' ) ) {
			$datetime->modify( '-1 year' );
		}

		// If it's before LWTV_FIRST_YEAR then we have issues....
		if ( $datetime->format( 'Y' ) < LWTV_FIRST_YEAR ) {
			return new \WP_Error( 'too_soon', 'This year is before the first year any queers were on TV.', array( 'status' => 400 ) );
		}

		// Calculate death
		$dead                     = new Dead();
		$death_query_year         = $dead->get_dead_characters_for_year( $datetime->format( 'Y' ) );
		$count_array['dead_year'] = count( $death_query_year );

		switch ( $format ) {
			case 'year':
				$count_array['dead'] = count( $death_query_year );
				break;
			case 'month':
				// Count the year's dead characters with a death in this month,
				// each once (#817). Same rows and same character set as the
				// year count, so the month can't come out larger.
				$count_array['dead'] = Death_Month_Count::count(
					$dead->get_death_date_rows(),
					wp_list_pluck( $death_query_year, 'ID' ),
					$datetime->format( 'Y-m' )
				);
				break;
			case 'day':
				global $wpdb;
				// ACF's date_picker stores raw postmeta as Ymd; legacy pre-migration
				// rows that haven't been re-saved may still be in Y-m-d format.
				$date_ymd      = $datetime->format( 'Ymd' );
				$date_legacy   = $datetime->format( 'Y-m-d' );
				$meta_key_like = $wpdb->esc_like( 'lezchars_death_year_' ) . '%' . $wpdb->esc_like( '_date' );
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$dead_ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
						INNER JOIN {$wpdb->term_relationships} tr ON pm.post_id = tr.object_id
						INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
						INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
						WHERE pm.meta_key LIKE %s
						AND pm.meta_value IN ( %s, %s )
						AND tt.taxonomy = 'lez_cliches' AND t.slug = 'dead'",
						$meta_key_like,
						$date_ymd,
						$date_legacy
					)
				);
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$count_array['dead'] = count( $dead_ids );
				break;
			default:
				$count_array['dead'] = 0;
		}

		// This is calculating how much content we've added since the site started.
		if ( $datetime->format( 'Y' ) > LWTV_CREATED_YEAR ) {
			// Calculate characters and shows
			$valid_post_types = array(
				'posts'      => 'post',
				'shows'      => CPT_Shows::SLUG,
				'characters' => CPT_Characters::SLUG,
				'actors'     => CPT_Actors::SLUG,
			);

			switch ( $format ) {
				case 'day':
					$date_args = array(
						'year'  => $datetime->format( 'Y' ),
						'month' => $datetime->format( 'm' ),
						'day'   => $datetime->format( 'd' ),
					);
					break;
				case 'month':
					$date_args = array(
						'year'  => $datetime->format( 'Y' ),
						'month' => $datetime->format( 'm' ),
					);
					break;
				default:
					$date_args = array(
						'year' => $datetime->format( 'Y' ),
					);
					break;
			}

			foreach ( $valid_post_types as $name => $type ) {
				$post_args            = array(
					'post_type'      => $type,
					'posts_per_page' => '-1',
					'orderby'        => 'date',
					'order'          => 'DESC',
					'date_query'     => array( $date_args ),
					'no_found_rows'  => true,
				);
				$queery               = new \WP_Query( $post_args );
				$count_array[ $name ] = $queery->post_count;
				wp_reset_postdata();
			}
		}

		// Information for shows
		$show_data = self::count_shows( $datetime->format( 'Y' ) );

		if ( is_null( $show_data ) ) {
			$show_data = array(
				'for_year' => $datetime->format( 'Y' ),
				'current'  => 0,
				'started'  => 0,
				'ended'    => 0,
			);
		}

		$count_array['on_air'] = array(
			'for_year' => $show_data['for_year'],
			'current'  => $show_data['current'],
			'started'  => $show_data['started'],
			'ended'    => $show_data['ended'],
		);

		return $count_array;
	}

	/**
	 * Count shows airing, starting, and ending in a given year.
	 *
	 * @param string|false $thisyear Four-digit year, or false for the current one.
	 *
	 * @return array{current: int, ended: int, started: int}
	 */
	public function count_shows( $thisyear = false ) {

		// Create the date with regards to timezones
		$timestamp = time();
		$dt        = new \DateTime( 'now', new \DateTimeZone( LWTV_TIMEZONE ) ); //first argument "must" be a string
		$dt->setTimestamp( $timestamp ); //adjust the object to correct timestamp

		$thisyear        = ( ! $thisyear ) ? $dt->format( 'Y' ) : $thisyear;
		$shows_this_year = array(
			'current' => 0,
			'ended'   => 0,
			'started' => 0,
		);

		/*
		 * IDs, not post objects. This loop reads nothing off the post -- only
		 * airdate meta -- so hydrating every published show, and serialising the
		 * whole WP_Query into a transient, would pay for data it never touches.
		 */
		$show_ids = ( new Post_Type() )->get_ids( CPT_Shows::SLUG );

		if ( empty( $show_ids ) ) {
			return $shows_this_year;
		}

		foreach ( array_chunk( $show_ids, self::META_BATCH ) as $batch ) {
			/*
			 * One meta query per batch rather than two or three per show. Both
			 * get_ids() and make() set update_post_meta_cache => false, so
			 * without this each get_post_meta() call would go to the database.
			 */
			update_postmeta_cache( $batch );

			foreach ( $batch as $show_id ) {
				// Airdates::get() is the canonical reader, legacy fallback and all.
				$airdates  = Airdates::get( (int) $show_id );
				$ad_start  = $airdates['start'];
				$ad_finish = $airdates['finish'];

				if ( '' === $ad_start || '' === $ad_finish ) {
					continue;
				}

				// Shows Currently Airing
				if (
					( Airdates::is_still_airing( $ad_finish ) && $thisyear === $dt->format( 'Y' ) )
					|| ( $ad_finish >= $thisyear && $ad_start <= $thisyear ) // Airdates between
				) {
					// Currently Airing Shows shows for the current year only
					++$shows_this_year['current'];
				}

				// Shows that ended this year
				if ( $ad_finish === $thisyear ) {
					++$shows_this_year['ended'];
				}

				// Shows that STARTED this year
				if ( $ad_start === $thisyear ) {
					++$shows_this_year['started'];
				}
			}
		}

		return $shows_this_year;
	}
}
