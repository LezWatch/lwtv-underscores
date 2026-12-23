<?php
/**
 * Calendar Builder
 *
 * Add the code to build the calendar.
 */

namespace LWTV\_Components;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Calendar\Build\Ics_Feed;
use LWTV\Calendar\Generate_Calendar;
use LWTV\Plugins\Cache;

class Calendar implements Component {
	/**
	 * Constructor
	 */
	public function init() {
		// Empty
	}

	/**
	 * Generate the calendar
	 *
	 * @param  string $when     string of a day [today, tomorrow]
	 * @param  string $timespan timespan of the calendar [week, month, etc]
	 *
	 * @return array        array of all the shows on that day
	 */
	public function generate_tvmaze_calendar( $when, $timespan = 'week' ): array {
		$tvmaze_url = $this->get_tvmaze_ics();
		if ( false === $tvmaze_url ) {
			lwtv_plugin()->debug_log( 'calendar', 'TVMaze ICS file not found or inaccessible' );
			return array();
		}

		// Check if file is readable and has content
		if ( ! is_readable( $tvmaze_url ) || filesize( $tvmaze_url ) === 0 ) {
			lwtv_plugin()->debug_log( 'calendar', 'TVMaze ICS file is not readable or empty' );
			return array();
		}

		$calendar_data = ( new Generate_Calendar() )->make( $tvmaze_url, $timespan, $when );

		// Log if no calendar data was generated
		if ( empty( $calendar_data ) ) {
			lwtv_plugin()->debug_log( 'calendar', 'No calendar data generated from TVMaze ICS file' );
		}

		return $calendar_data;
	}

	/**
	 * Get the TV Maze ICS file
	 *
	 * @return string|false
	 */
	public function get_tvmaze_ics() {
		$tvmaze_file = $this->tvmaze_ics_path();

		if ( ! file_exists( $tvmaze_file ) ) {
			return false;
		}

		return $tvmaze_file;
	}

	/**
	 * Where the TV Maze ICS file lives, whether or not it exists yet.
	 *
	 * @return string
	 */
	public function tvmaze_ics_path(): string {
		return wp_upload_dir()['basedir'] . '/tvmaze.ics';
	}

	/**
	 * Download TV Maze
	 *
	 * Saves the ICS data to a file so we're not overloading the API. The file
	 * is only replaced by a complete calendar with upcoming episodes: an error
	 * status, an error page, a cut-off body or a feed with nothing upcoming
	 * leaves the existing file alone.
	 *
	 * @param string|null $ics_file Location of ICS file (optional).
	 *
	 * @return bool True when the file was replaced with a fresh calendar.
	 */
	public function download_tvmaze( $ics_file = null ): bool {
		if ( ! defined( 'TV_MAZE' ) || ! TV_MAZE ) {
			lwtv_plugin()->error_log( 'tvmaze', 'TV_MAZE is not defined; cannot download the ICS file.' );
			return false;
		}

		// Create the file if it's missing, rather than giving up.
		$ics_file = $ics_file ?? $this->tvmaze_ics_path();

		$response = wp_remote_get( TV_MAZE, array( 'timeout' => 30 ) );
		if ( is_wp_error( $response ) ) {
			lwtv_plugin()->error_log( 'tvmaze', 'ICS download failed: ' . $response->get_error_message() );
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( ! Ics_Feed::is_valid_response( $code, $body ) ) {
			lwtv_plugin()->error_log( 'tvmaze', sprintf( 'ICS download returned HTTP %d without a complete calendar (%d bytes); kept the existing file.', $code, strlen( $body ) ) );
			return false;
		}

		// A well-formed but empty or broken feed would blank the calendar page.
		if ( 0 === Ics_Feed::upcoming_count( $body, time() ) ) {
			lwtv_plugin()->error_log( 'tvmaze', sprintf( 'ICS download has no upcoming episodes (%d bytes); kept the existing file.', strlen( $body ) ) );
			return false;
		}

		// Write beside the file, then rename, so a page load never reads half a calendar.
		// The new file keeps the old one's permissions.
		$tmp_file = $ics_file . '.tmp';
		$written  = file_put_contents( $tmp_file, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false !== $written && file_exists( $ics_file ) ) {
			chmod( $tmp_file, fileperms( $ics_file ) & 0777 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}
		if ( false === $written || ! rename( $tmp_file, $ics_file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $tmp_file );
			lwtv_plugin()->error_log( 'tvmaze', 'Could not write the ICS file to ' . $ics_file );
			return false;
		}

		// Clear the cache
		$calendar_urls = array(
			get_home_url( null, '/wp-content/uploads/tvmaze.ics' ),
			get_home_url( null, '/calendar/' ),
			get_home_url( null, '/about/calendar/' ),
		);

		( new Cache() )->clean_any_urls( $calendar_urls );

		return true;
	}
}
