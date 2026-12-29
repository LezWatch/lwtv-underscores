<?php
/**
 * Name: Airing
 * Description: Resolves the TVMaze ICS episodes for the app catalogue's `airing` list.
 *
 * Runs after the daily ICS download. Each episode in the ICS is looked up at
 * /episodes/<id>?embed=show, because the ICS has no show id, no web channel
 * and no way to tell a real airtime from one TVMaze filled in. The resolved
 * rows are stored in one option; the catalogue build turns them into
 * `airing` (Rest_API\Build\App_Airing), so no request ever calls TVMaze.
 *
 * The refresh runs in CLI, which on production has no Redis while web
 * requests do, so the option goes through Uncached_Option and the catalogue
 * cache also checks the stored `refreshed` stamp (App_JSON::catalogue()).
 * See docs/architecture/caching.md#cli-and-web-cache-tiers.
 *
 * @package LWTV
 */

namespace LWTV\Calendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\_Components\Calendar;
use LWTV\_Helpers\Uncached_Option;
use LWTV\Calendar\Build\Airing_Episode;
use LWTV\Calendar\Build\Ics_Feed;
use LWTV\Rest_API\App_JSON;

class Airing {

	/**
	 * Option holding array{refreshed: int, episodes: list<row>}. Not autoloaded.
	 */
	const OPTION = 'lwtv_app_airing';

	/**
	 * Transient prefix for one episode's resolved row.
	 */
	const LOOKUP_PREFIX = 'lwtv_tvmaze_episode_';

	/**
	 * How long a resolved episode is reused. Under a day, so each daily run
	 * picks up title and time changes but one run never asks twice.
	 */
	const LOOKUP_TTL = 20 * HOUR_IN_SECONDS;

	/**
	 * Pause between uncached lookups, in microseconds: TVMaze allows 20 calls per 10 seconds.
	 */
	const THROTTLE_US = 500000;

	/**
	 * Consecutive outage-shaped failures (no response, or a 5xx) before the
	 * run stops calling TVMaze. A down API would otherwise cost one timeout
	 * per episode in the daily cron.
	 */
	const BREAKER = 3;

	/**
	 * Days before today the stored rows start from, so a catalogue built a little late still has today.
	 */
	const DAYS_BEFORE = 1;

	/**
	 * Days after today the stored rows run to: the 8-day window plus slack.
	 */
	const DAYS_AFTER = 10;

	/**
	 * Resolve the ICS episodes, store them and flush the catalogue.
	 *
	 * A failed lookup is skipped and not cached, so it is retried next run.
	 * When every lookup fails the stored rows are kept as they were.
	 *
	 * @return array{ok: bool, stored: int, failed: int}
	 */
	public function refresh(): array {
		$result = array(
			'ok'     => false,
			'stored' => 0,
			'failed' => 0,
		);

		if ( ! defined( 'TV_MAZE' ) || ! TV_MAZE ) {
			return $result;
		}

		$ics = ( new Calendar() )->get_tvmaze_ics();
		if ( false === $ics ) {
			return $result;
		}

		$body = file_get_contents( $ics );
		if ( false === $body ) {
			lwtv_plugin()->error_log( 'tvmaze', 'Airing: could not read the ICS file.' );
			return $result;
		}

		$today  = new \DateTimeImmutable( 'today', new \DateTimeZone( LWTV_TIMEZONE ) );
		$events = Ics_Feed::episodes(
			$body,
			$today->modify( '-' . self::DAYS_BEFORE . ' days' )->getTimestamp(),
			$today->modify( '+' . self::DAYS_AFTER . ' days' )->getTimestamp()
		);

		$rows    = array();
		$tried   = array();
		$called  = false;
		$outages = 0;
		foreach ( $events as $event ) {
			$id = $event['episode_id'];
			if ( isset( $tried[ $id ] ) ) {
				continue;
			}
			$tried[ $id ] = true;

			$row = lwtv_plugin()->get_transient( self::LOOKUP_PREFIX . $id );
			if ( ! is_array( $row ) ) {
				// TVMaze looks down: count the rest as failed without calling.
				if ( $outages >= self::BREAKER ) {
					++$result['failed'];
					continue;
				}
				if ( $called ) {
					usleep( self::THROTTLE_US );
				}
				$called  = true;
				$outage  = false;
				$row     = $this->look_up( $id, $event['show_name'], $outage );
				$outages = $outage ? $outages + 1 : 0;
			}

			if ( null === $row ) {
				++$result['failed'];
				continue;
			}

			$rows[ $id ] = $row;
		}

		if ( $outages >= self::BREAKER ) {
			lwtv_plugin()->error_log( 'tvmaze', sprintf( 'Airing: TVMaze stopped answering after %d failed lookups in a row; skipped the rest.', self::BREAKER ) );
		}

		if ( array() === $rows && $result['failed'] > 0 ) {
			lwtv_plugin()->error_log( 'tvmaze', sprintf( 'Airing: all %d episode lookups failed; kept the stored list.', $result['failed'] ) );
			return $result;
		}

		Uncached_Option::set(
			self::OPTION,
			array(
				'refreshed' => time(),
				'episodes'  => array_values( $rows ),
			)
		);
		( new App_JSON() )->flush_catalogue();

		if ( $result['failed'] > 0 ) {
			lwtv_plugin()->error_log( 'tvmaze', sprintf( 'Airing: %d of %d episode lookups failed; they are left out until the next run.', $result['failed'], $result['failed'] + count( $rows ) ) );
		}

		$result['ok']     = true;
		$result['stored'] = count( $rows );

		return $result;
	}

	/**
	 * The stored rows and when they were refreshed, read from the database.
	 *
	 * Missing or malformed reads as no rows, refreshed 0.
	 *
	 * @return array{refreshed: int, episodes: array<int, mixed>}
	 */
	public static function stored(): array {
		$stored = Uncached_Option::get( self::OPTION, array() );

		if ( ! is_array( $stored ) || ! is_array( $stored['episodes'] ?? null ) ) {
			return array(
				'refreshed' => 0,
				'episodes'  => array(),
			);
		}

		return array(
			'refreshed' => (int) ( $stored['refreshed'] ?? 0 ),
			'episodes'  => array_values( $stored['episodes'] ),
		);
	}

	/**
	 * Look one episode up on TVMaze and cache the resolved row.
	 *
	 * @param int    $episode_id TVMaze episode id.
	 * @param string $show_name  Show name from the ICS.
	 * @param bool   $outage     Set true when the failure looks like TVMaze being down (no response, or a 5xx).
	 *
	 * @return array|null Null when the lookup failed.
	 */
	private function look_up( int $episode_id, string $show_name, bool &$outage ): ?array {
		$outage   = false;
		$response = wp_remote_get( TVMaze::TVMAZE_URL . '/episodes/' . $episode_id . '?embed=show', array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) ) {
			$outage = true;
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$outage = $code >= 500;
			return null;
		}

		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$row  = is_array( $json ) ? Airing_Episode::normalize( $json, $show_name ) : null;

		if ( null !== $row ) {
			lwtv_plugin()->set_transient( self::LOOKUP_PREFIX . $episode_id, $row, self::LOOKUP_TTL );
		}

		return $row;
	}
}
