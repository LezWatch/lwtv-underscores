<?php
/*
 * WP CLI Commands for the viewer score.
 * See docs/superpowers/specs/2026-12-18-viewer-score-ingest-design.md.
 */

// Bail if directly accessed
if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_CLI' ) ) {
	die();
}

use LWTV\Admin_Menu\Pwa_Settings;
use LWTV\Schedulers\Viewer_Score_Task;

/**
 * LezWatch.TV commands for the viewer score from the PWA's ratings.
 */
class WP_CLI_LWTV_Viewer_Score {

	/**
	 * Pull the viewer score now, or show how the last pull went.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : What to do.
	 *   - pull: fetch the ratings totals from the PWA now, in this process, and
	 *     write them, instead of waiting for Sunday. A failed pull changes nothing.
	 *   - status: the last pull's outcome, the URL and the minimum. No request.
	 * ---
	 * options:
	 *   - pull
	 *   - status
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *    wp lwtv viewer-score pull
	 *    wp lwtv viewer-score status
	 *
	 * @param array $args Positional arguments.
	 */
	public function __invoke( $args ) {
		$action = $args[0] ?? 'status';

		if ( 'pull' === $action ) {
			$this->show( ( new Viewer_Score_Task() )->pull() );
			return;
		}

		\WP_CLI::log( 'URL: ' . Viewer_Score_Task::url() );
		\WP_CLI::log( 'Secret: ' . ( defined( 'LWTV_RATINGS_SECRET' ) && '' !== (string) LWTV_RATINGS_SECRET ? 'set' : 'NOT SET' ) );
		\WP_CLI::log( 'Minimum viewer ratings: ' . Pwa_Settings::viewer_min_votes() );

		$last = Viewer_Score_Task::last_pull();
		if ( null === $last ) {
			\WP_CLI::log( 'Last pull: none yet.' );
			return;
		}

		$this->show( $last );
	}

	/**
	 * Print a pull's outcome.
	 *
	 * @param array $result Viewer_Score_Task::pull() or last_pull().
	 */
	private function show( array $result ) {
		$when = wp_date( 'Y-m-d H:i:s T', (int) $result['time'] );

		if ( ! $result['ok'] ) {
			\WP_CLI::error( sprintf( 'Pull at %s failed: %s Scores from the previous pull are unchanged.', $when, $result['error'] ) );
		}

		\WP_CLI::success(
			sprintf(
				'Pull at %s: %d shows listed, %d with a published score, %d scores removed.',
				$when,
				(int) $result['listed'],
				(int) $result['published'],
				(int) $result['unpublished']
			)
		);

		\WP_CLI::log( sprintf( 'Held for an editor: %d. Slack digest: %s.', (int) ( $result['held'] ?? 0 ), ( $result['digest'] ?? '' ) ? $result['digest'] : 'not recorded' ) );
	}
}

\WP_CLI::add_command( 'lwtv viewer-score', 'WP_CLI_LWTV_Viewer_Score' );
