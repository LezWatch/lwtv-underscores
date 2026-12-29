<?php
/*
 * WP CLI Commands for LezWatch.TV
 *
 * These commands are 'generation' tools.
 */

use LWTV\_Components\Calendar;
use LWTV\Calendar\Airing;
use LWTV\Calendar\Build\Ics_Feed;
use LWTV\_Components\Of_The_Day;
use LWTV\Debugger\Actors as Actors_Debugger;
use LWTV\Debugger\Characters as Characters_Debugger;
use LWTV\Debugger\Shows as Shows_Debugger;
use LWTV\Debugger\Dupes as Dupes_Debugger;
use LWTV\Debugger\Queers as Queers_Debugger;
use LWTV\Debugger\Watch_Host_Collisions;
use LWTV\Debugger\OnAir as OnAir_Debugger;
use LWTV\Debugger\Watch_URLs as Watch_URLs_Debugger;
use LWTV\Debugger\Log;
use LWTV\Debugger\Media as Media_Debugger;
use LWTV\Features\Missed_Schedule;
use LWTV\Meilisearch\Client as Meili_Client;
use LWTV\Meilisearch\Config as Meili_Config;
use LWTV\Meilisearch\Count_Check;
use LWTV\Meilisearch\Indexes as Meili_Indexes;
use LWTV\Meilisearch\Search_Log_Store;
use LWTV\Rest_API\BYQ;
use LWTV\CPTs\Shows as CPT_Shows;
use LWTV\CPTs\Actors as CPT_Actors;
use LWTV\Schedulers\Statistics_Cache_Warming;
use LWTV\Schedulers\Viewer_Score_Task;
use LWTV\Schedulers\Watch_Providers_Task;

// Bail if directly accessed
if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_CLI' ) ) {
	die();
}

/**
 * LezWatch.TV commands to regenerate content.
 */
class WP_CLI_LWTV_Generate {

	/**
	 * @var string
	 */
	public $format;

	/**
	 * @var string
	 */
	public $gen_type;

	/**
	 * @var string
	 */
	public $second;

	/**
	 * Construct to block facet from munging results.
	 */
	public function __construct() {
		// phpcs:disable
		// Remove <!--fwp-loop--> from output
		add_filter( 'facetwp_is_main_query', function( $is_main_query, $query ) {
			return false;
		}, 10, 2 );
		// phpcs:enable
	}

	/**
	 * Generate files or abnormal code settings.
	 *
	 * ## OPTIONS
	 *
	 * <type>
	 * : Type to content to generate (i.e. 'TVmaze').
	 * options:
	 * - tvmaze
	 * - otd
	 * - lists
	 * - debug
	 * - cron
	 * ---
	 *
	 * [<second>]
	 * : Optional. Secondary data. OTD uses [show|character], debug uses [mon|tue|wed|thu|fri|sat|sun], cron uses [daily|hourly].
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate TV Maze
	 *     $ wp lwtv generate tvmaze
	 *     Success: TVMaze updated successfully.
	 *
	 *     # Generate OTD for shows
	 *     $ wp lwtv generate otd show
	 *     Success: The show "Of the Day" has been set.
	 *
	 *     # Generate lists
	 *     $ wp lwtv generate lists
	 *     Success: The lists have been updated.
	 *
	 *     # Generate debug for Monday
	 *     $ wp lwtv generate debug mon
	 *     Success: Debug checker ran successfully. Day: Mon
	 *
	 *     # Generate cron daily
	 *     $ wp lwtv generate cron daily
	 *     Success: Cron jobs triggered successfully.
	 *
	 *     # Generate cron hourly (includes the missed-schedule check)
	 *     $ wp lwtv generate cron hourly
	 *     Success: Cron jobs triggered successfully.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 */
	public function __invoke( array $args, array $assoc_args = array() ) {

		$this->format   = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$this->gen_type = $args[0];
		$this->second   = ( isset( $args[1] ) ) ? $args[1] : null;

		try {
			$this->run_generator( $this->gen_type, $this->second );
		} catch ( Exception $exception ) {
			\WP_CLI::error( $exception->getMessage(), false );
		}
	}

	/**
	 * Build it!
	 *
	 * @param string $type   Type of content to generate
	 * @param string $second Secondary data (may not be used)
	 */
	public function run_generator( $type, $second ) {
		// Determine the appropriate checker:
		$build_it = match ( $type ) {
			'tvmaze' => $this->run_tvmaze(),
			'otd'    => $this->run_otd( $second ),
			'lists'  => $this->run_update_lists(),
			'debug'  => $this->run_debug_checker( $second ),
			'cron'   => $this->run_cron_jobs( $second ),
			default  => 'none',
		};

		if ( 'none' === $build_it ) {
			\WP_CLI::error( 'You picked an invalid tool to generate. ' . $type . ' does not exist.' );
		}

		if ( false === $build_it ) {
			\WP_CLI::error( 'There was an error running the ' . $type . ' generator.' );
		}

		\WP_CLI::success( 'The ' . $type . ' generator ran successfully.' );
	}

	/**
	 * Run the cron jobs.
	 */
	public function run_cron_jobs( $second = null ) {

		switch ( $second ) {
			case 'daily':
				\WP_CLI::log( 'Prepping DAILY cron.' );
				$this->run_cron_daily();
				break;
			case 'hourly':
			default:
				\WP_CLI::log( 'Prepping HOURLY cron.' );
				$this->run_cron_hourly();
				break;
		}

		\WP_CLI::success( 'Cron jobs triggered successfully.' );
	}

	/**
	 * Run the hourly cron jobs.
	 */
	public function run_cron_hourly() {
		// Check missed schedule:
		\WP_CLI::log( 'Attempting to publish all posts that have missed schedule.' );
		$missed_schedule = new Missed_Schedule();

		// Show scheduler status
		$status = $missed_schedule->get_scheduler_status();
		\WP_CLI::log( 'Missed Schedule Status: ' . $status['current_method'] );

		if ( $status['action_scheduler_available'] && $status['next_scheduled_check'] ) {
			\WP_CLI::log( 'Next scheduled check: ' . gmdate( 'Y-m-d H:i:s', $status['next_scheduled_check'] ) );
		}

		$result = $missed_schedule->missed_schedule();
		if ( ! empty( $result ) ) {
			\WP_CLI::log( $result );
		}
	}

	/**
	 * Run the daily cron jobs.
	 */
	public function run_cron_daily() {
		// Run the update lists
		\WP_CLI::log( 'Updating the lists...' );
		$this->run_update_lists();

		// Steps that fail don't stop the rest of the run. They're collected here
		// and fail the command once, at the end, so the daily ping reports them.
		// See docs/operations/cron-schedule.md#daily-run.
		$failed = array();

		// Refresh BYQ (Bury Your Queers) caches daily to ensure fresh death data
		\WP_CLI::log( 'Refreshing BYQ death caches...' );
		if ( ( new BYQ() )->daily_cache_refresh() ) {
			\WP_CLI::success( 'BYQ caches refreshed successfully.' );
		} else {
			\WP_CLI::warning( 'BYQ cache refresh failed: the death list or last death came back empty.' );
			$failed[] = 'BYQ cache refresh';
		}

		// Build tv maze.
		\WP_CLI::log( 'Downloading the TV Maze ICS.' );
		if ( ! $this->run_tvmaze() ) {
			$failed[] = 'TVMaze ICS update';
		}

		// Size-based rotation, before the day's check adds to the log;
		// Log::append() has its own backstop. See docs/operations/cron-schedule.md#log-rotation.
		$rotated = Log::rotate();
		if ( '' !== $rotated ) {
			\WP_CLI::log( sprintf( 'Rotated the debug log to %s.', basename( $rotated ) ) );
		}

		// Run the debug of the day:
		$day = gmdate( 'D' );
		\WP_CLI::log( sprintf( 'Running the debug checker. Day: %s ...', $day ) );
		$this->run_debug_checker( $day );

		// The checks walk whole post types and can leave tens of MB of posts and
		// meta in the in-process object cache, which the warm-up below would
		// otherwise start on top of. Runtime only: a persistent cache (Redis)
		// keeps its data. See docs/operations/cron-schedule.md#daily-run.
		wp_cache_flush_runtime();

		// Search analytics keep 90 days. One DELETE, no HTTP.
		\WP_CLI::log( sprintf( 'Pruned %d search log rows.', Search_Log_Store::prune( time() ) ) );

		// A failed sync task only logs, so search can quietly miss posts.
		\WP_CLI::log( 'Checking the Meilisearch index counts...' );
		if ( ! $this->run_meili_counts() ) {
			$failed[] = 'Meilisearch index counts (run `wp lwtv meili counts`)';
		}

		// Only schedules: the requests run on Action Scheduler, not in this cron run.
		// Daily with a 7-day TTL spreads the shows over the week.
		// See docs/operations/cron-schedule.md#daily-run.
		if ( ( new Watch_Providers_Task() )->schedule() ) {
			\WP_CLI::log( 'Scheduled the watch providers refresh.' );
		}

		// Sundays only. Also only schedules: the one request to the PWA runs on
		// Action Scheduler. See docs/operations/cron-schedule.md#daily-run.
		if ( 'Sun' === gmdate( 'D' ) && ( new Viewer_Score_Task() )->schedule() ) {
			\WP_CLI::log( 'Scheduled the weekly viewer score pull.' );
		}

		// Warm the statistics caches so they're never stale for long with no edits.
		\WP_CLI::log( 'Warming statistics caches...' );
		$failed_warm_steps = ( new Statistics_Cache_Warming() )->warm_all();
		if ( empty( $failed_warm_steps ) ) {
			\WP_CLI::success( 'Statistics caches warmed.' );
		} else {
			\WP_CLI::warning( 'Statistics cache warm-up failed in: ' . implode( ', ', $failed_warm_steps ) . ' (see the [Statistics] lines in the PHP error log).' );
			$failed[] = 'statistics cache warm-up (' . implode( ', ', $failed_warm_steps ) . ')';
		}

		if ( ! empty( $failed ) ) {
			\WP_CLI::error( 'The daily run finished, but these steps failed: ' . implode( '; ', $failed ) . '.' );
		}
	}

	/**
	 * Compare each Meilisearch index's document count with the posts it
	 * should hold. Skipped (and passing) where Meilisearch isn't configured.
	 *
	 * @return bool False when an index drifted, is missing or can't be read.
	 */
	public function run_meili_counts(): bool {
		$config = Meili_Config::load();
		if ( ! $config->is_configured() ) {
			\WP_CLI::log( 'Meilisearch is not configured here; skipped.' );
			return true;
		}

		$client = new Meili_Client( $config );
		$ok     = true;
		foreach ( ( new Count_Check( new Meili_Indexes( $client, $config ), $client ) )->run() as $row ) {
			if ( $row['failed'] ) {
				$ok = false;
				\WP_CLI::warning( $row['line'] );
			} else {
				\WP_CLI::log( $row['line'] );
			}
		}

		return $ok;
	}

	/**
	 * Run a different debug checker based on what day it is.
	 *
	 * @param array $day Which 'day' are we running?
	 */
	public function run_debug_checker( $day = null ) {
		// If we got here without a Day, it's today.
		$day = ( ! isset( $day ) || is_null( $day ) ) ? gmdate( 'D' ) : $day;

		// Run a different check each day.
		switch ( strtolower( $day ) ) {
			case 'mon':
				\WP_CLI::log( 'Debugger: Checking queer characters...' );
				( new Queers_Debugger() )->find_queer_chars();
				break;
			case 'tue':
				\WP_CLI::log( 'Debugger: Checking for BYQ issues...' );
				( new Characters_Debugger() )->find_byq_problems();
				break;
			case 'wed':
				\WP_CLI::log( 'Debugger: Checking dupes...' );
				( new Dupes_Debugger() )->find_duplicates();
				\WP_CLI::log( 'Debugger: Checking on air status...' );
				( new OnAir_Debugger() )->find_on_air_problems();

				// Name new provider hosts. One of only two HTTP jobs, kept off
				// Sunday; via __invoke() so cron takes the human path.
				// See docs/operations/cron-schedule.md#why-the-http-jobs-are-spread-out.
				\WP_CLI::log( 'Ways to Watch: Naming any new provider hosts...' );
				( new \WP_CLI_LWTV_WaysToWatch() )->__invoke( array( 'enrich' ), array() );

				// Two queries, no requests. Catches a second provider term on a host.
				\WP_CLI::log( 'Debugger: Checking for contested watch hosts...' );
				( new Watch_Host_Collisions() )->find_host_collisions();
				break;
			case 'thu':
				\WP_CLI::log( 'Debugger: Checking all actors...' );
				( new Actors_Debugger() )->find_actors_problems();
				\WP_CLI::log( 'Debugger: Checking actors for iMDB...' );
				( new Actors_Debugger() )->find_actors_no_imdb();
				\WP_CLI::log( 'Debugger: Checking actors for photos and bios...' );
				( new Actors_Debugger() )->find_actors_incomplete();
				break;
			case 'fri':
				\WP_CLI::log( 'Debugger: Checking all characters...' );
				( new Characters_Debugger() )->find_characters_problems();
				// One indexed query. Uploads and answers also re-run it (Media\Ai_Check),
				// but a quiet week needs this slot or Data Health calls it stale.
				\WP_CLI::log( 'Debugger: Checking AI images...' );
				( new Media_Debugger() )->find_ai_images();
				break;
			case 'sat':
				\WP_CLI::log( 'Debugger: Checking all shows...' );
				( new Shows_Debugger() )->find_shows_problems();
				\WP_CLI::log( 'Debugger: Checking shows for iMDB...' );
				( new Shows_Debugger() )->find_shows_no_imdb();
				break;
			case 'sun':
				\WP_CLI::log( 'Debugger: Force re-indexing FacetWP...' );
				if ( function_exists( 'FWP' ) ) {
					FWP()->indexer->index();
					\WP_CLI::log( 'FacetWP re-index complete.' );
				} else {
					\WP_CLI::warning( 'FacetWP is not active; skipping reindex.' );
				}

				// Slowest job (one request per provider URL), so it runs last:
				// a timeout here leaves everything above finished.
				\WP_CLI::log( 'Debugger: Checking watch provider URLs...' );
				( new Watch_URLs_Debugger() )->find_bad_watch_urls();
				break;
			default:
				\WP_CLI::warning( 'You must provide a valid day of the week. Use the THREE letter version (Mon, Tue, etc)' );
		}

		\WP_CLI::success( 'Debug checker ran successfully.' );
	}

	/**
	 * Regenerate the TV Maze ICS file.
	 *
	 * Passes only when this run rewrote the file. A failed download keeps the
	 * old file in use, so the warning says how old it is.
	 *
	 * @return bool True when the file was updated.
	 */
	public function run_tvmaze(): bool {
		$calendar = new Calendar();
		$started  = time();

		$downloaded = $calendar->download_tvmaze();

		// file_exists() and filemtime() read PHP's stat cache; clear it first.
		clearstatcache( true, $calendar->tvmaze_ics_path() );
		$ics_file = $calendar->get_tvmaze_ics();
		$mtime    = ( false === $ics_file ) ? 0 : (int) filemtime( $ics_file );

		// The app's airing list comes from whatever ICS we have, fresh or not,
		// so the catalogue still gets its daily flush. It only warns.
		if ( false !== $ics_file ) {
			$this->run_airing();
		}

		if ( $downloaded && $mtime >= $started ) {
			\WP_CLI::success( 'TVMaze updated successfully.' );
			return true;
		}

		if ( 0 === $mtime ) {
			\WP_CLI::warning( 'TVMaze download failed and there is no ICS file. The calendar is empty. Check the tvmaze error log.' );
		} else {
			\WP_CLI::warning(
				sprintf(
					'TVMaze download failed. The ICS file was last updated %s UTC%s. Check the tvmaze error log.',
					gmdate( 'Y-m-d H:i', $mtime ),
					Ics_Feed::is_stale( $mtime, time() ) ? ' and is stale' : ''
				)
			);
		}

		return false;
	}

	/**
	 * Refresh the app catalogue's airing episodes from the ICS file.
	 *
	 * A failure is a warning, never a failed run: the stored list stays.
	 */
	private function run_airing(): void {
		$result = ( new Airing() )->refresh();

		if ( $result['ok'] ) {
			\WP_CLI::log( sprintf( 'Airing: stored %d episodes (%d failed).', $result['stored'], $result['failed'] ) );
		} else {
			\WP_CLI::warning( sprintf( 'Airing: not refreshed (%d lookups failed); the stored list is unchanged. Check the tvmaze error log.', $result['failed'] ) );
		}
	}

	/**
	 * Set "Of the Day" for the day.
	 *
	 * @param array $otd Which 'of the day' are we making.
	 */
	public function run_otd( $otd = null ) {
		// Valid things to find...
		$valid_otd = array( 'character', 'show' );

		// Check for valid arguments and post types
		if ( ! empty( $otd ) && ! in_array( $otd, $valid_otd, true ) ) {
			\WP_CLI::warning( 'You must provide a valid type of item to set for "Of the Day": ' . implode( ', ', $valid_otd ) );
		}

		if ( empty( $otd ) ) {
			$to_do = $valid_otd;
		} else {
			$to_do = array( $otd );
		}

		// Set it!
		foreach ( $to_do as $otd ) {
			\WP_CLI::log( 'Setting the ' . $otd . ' "Of the Day"...' );
			$new_otd = ( new Of_The_Day() )->set_of_the_day( $otd );

			if ( null === $new_otd || is_wp_error( $new_otd ) ) {
				\WP_CLI::error( 'There was an error setting the ' . $otd . ' "Of the Day": ' . wp_json_encode( $new_otd ) );
			}

			$post_id = $new_otd['pid'] ?? $new_otd['id'] ?? null;

			if ( empty( $post_id ) ) {
				\WP_CLI::error( 'The ' . $otd . ' "Of the Day" has no post ID and cannot be set: ' . wp_json_encode( $new_otd ) );
			}

			\WP_CLI::success( 'The ' . $otd . ' "Of the Day" has been set: ' . get_the_title( $post_id ) . ' (' . $post_id . ')' );
		}
	}

	/**
	 * Update Lists
	 *
	 * Update lists of shows and actors as transients to speed up queeries
	 * and make them cacheable.
	 *
	 * @access public
	 * @return void
	 */
	public function run_update_lists() {
		$count_shows = lwtv_plugin()->get_transient( 'lwtv_count_shows' );
		if ( false === $count_shows ) {
			$count_shows = wp_count_posts( CPT_Shows::SLUG )->publish;
			lwtv_plugin()->set_transient( 'lwtv_count_shows', $count_shows, 24 * HOUR_IN_SECONDS );
		}

		\WP_CLI::success( 'Updated the show count -- ' . $count_shows . ' shows.' );

		$count_actors = lwtv_plugin()->get_transient( 'lwtv_count_actors' );
		if ( false === $count_actors ) {
			$count_actors = wp_count_posts( CPT_Actors::SLUG )->publish;
			lwtv_plugin()->set_transient( 'lwtv_count_actors', $count_actors, 24 * HOUR_IN_SECONDS );
		}

		\WP_CLI::success( 'Updated the actor count -- ' . $count_actors . ' actors.' );
	}
}

\WP_CLI::add_command( 'lwtv generate', 'WP_CLI_LWTV_Generate' );
