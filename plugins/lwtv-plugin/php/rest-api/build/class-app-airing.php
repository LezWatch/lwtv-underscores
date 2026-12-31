<?php
/**
 * Name: App Airing
 * Description: The `airing` list for lwtv/v2/app/catalogue: episodes of catalogue shows airing today through the next 7 days.
 *
 * Pure: stored TVMaze episode rows (Calendar\Build\Airing_Episode) and a
 * show map in, a sorted list out. The window is worked out from $now in
 * site time, so it moves each time the catalogue is rebuilt.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class App_Airing {

	/**
	 * Days in the window: today plus the next 7.
	 */
	const WINDOW_DAYS = 8;

	/**
	 * Least cache lifetime seconds_to_midnight() returns.
	 */
	const MIN_TTL = 60;

	/**
	 * Keys every stored row must carry.
	 */
	const ROW_KEYS = array( 'episode_id', 'tvmaze_show_id', 'show_name', 'airdate', 'airstamp', 'has_time', 'web_channel' );

	/**
	 * Build the airing list.
	 *
	 * An entry is all-day when TVMaze has no airtime, or when the show is a
	 * web channel release: TVMaze's times for those are made up. An all-day
	 * entry airs at 00:00 on its airdate in the show's timezone, and
	 * all_day_reason says which case it is: 'streaming' for a web channel
	 * release (even one with no airtime), else 'no_time'. Null when timed.
	 *
	 * The window is today plus the next 7 days in site time: timed entries
	 * by airs_at, all-day entries by air_date.
	 *
	 * @param array  $episodes Stored rows, as Airing_Episode::normalize() returns them.
	 * @param array  $show_map array{by_tvmaze: array<int,int>, by_name: array<string,int>, timezones: array<int,string>, catalogue: array<int,true>}.
	 * @param int    $now      Current timestamp.
	 * @param string $site_tz  Site timezone, for the window and as the last timezone fallback.
	 *
	 * @return array<int, array{show_id: int, airs_at: string, air_date: string, season: ?int, episode: ?int, episode_title: ?string, all_day: bool, all_day_reason: ?string}>
	 */
	public static function build( array $episodes, array $show_map, int $now, string $site_tz ): array {
		$site  = self::zone( $site_tz ) ?? new \DateTimeZone( 'UTC' );
		$start = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $site )->setTime( 0, 0 );
		$end   = $start->modify( '+' . self::WINDOW_DAYS . ' days' );
		$from  = $start->getTimestamp();
		$to    = $end->getTimestamp();

		// All-day entries are placed by air_date, so they're windowed by date:
		// a London drop's 00:00 is the evening before in New York.
		$first_day = $start->format( 'Y-m-d' );
		$last_day  = $end->format( 'Y-m-d' );

		$entries = array();
		$seen    = array();

		foreach ( $episodes as $row ) {
			if ( ! is_array( $row ) || array_diff( self::ROW_KEYS, array_keys( $row ) ) ) {
				continue;
			}

			$episode_id = (int) $row['episode_id'];
			if ( isset( $seen[ $episode_id ] ) ) {
				continue;
			}

			$show_id = self::show_id( $row, $show_map );
			if ( null === $show_id ) {
				continue;
			}

			// air_date ships on every entry, so it must be a real date even when the time comes from airstamp.
			$reason   = self::all_day_reason( (bool) $row['has_time'], (bool) $row['web_channel'] );
			$all_day  = null !== $reason;
			$midnight = self::midnight( (string) $row['airdate'], self::show_zone( $show_id, $row, $show_map ) ?? $site );
			$airs     = $all_day ? $midnight : self::stamp( (string) $row['airstamp'] );

			if ( null === $midnight || null === $airs ) {
				continue;
			}

			$in_window = $all_day
				? ( $row['airdate'] >= $first_day && $row['airdate'] < $last_day )
				: ( $airs >= $from && $airs < $to );
			if ( ! $in_window ) {
				continue;
			}

			$seen[ $episode_id ] = true;
			$entries[]           = array(
				'show_id'        => $show_id,
				'airs_at'        => gmdate( 'Y-m-d\TH:i:s\Z', $airs ),
				'air_date'       => (string) $row['airdate'],
				'season'         => self::int_or_null( $row['season'] ?? null ),
				'episode'        => self::int_or_null( $row['number'] ?? null ),
				'episode_title'  => self::title( $row['title'] ?? null ),
				'all_day'        => $all_day,
				'all_day_reason' => $reason,
			);
		}

		usort(
			$entries,
			static fn( array $a, array $b ): int => array( $a['airs_at'], $a['show_id'], $a['season'] ?? -1, $a['episode'] ?? -1 )
				<=> array( $b['airs_at'], $b['show_id'], $b['season'] ?? -1, $b['episode'] ?? -1 )
		);

		return $entries;
	}

	/**
	 * Why an entry is all-day, or null when it isn't.
	 *
	 * Streaming wins over a missing airtime: a web channel drop has no real
	 * slot either way, and the app words the two cases differently.
	 *
	 * @param bool $has_time    TVMaze gave an airtime.
	 * @param bool $web_channel The show is a TVMaze web channel release.
	 *
	 * @return string|null 'streaming', 'no_time' or null.
	 */
	private static function all_day_reason( bool $has_time, bool $web_channel ): ?string {
		if ( $web_channel ) {
			return 'streaming';
		}

		return $has_time ? null : 'no_time';
	}

	/**
	 * Seconds until the next 00:00 in the site timezone, at least MIN_TTL.
	 *
	 * The catalogue cache ends there, so the window's "today" is right
	 * after a cold rebuild.
	 *
	 * @param int    $now     Current timestamp.
	 * @param string $site_tz Site timezone.
	 *
	 * @return int
	 */
	public static function seconds_to_midnight( int $now, string $site_tz ): int {
		$site     = self::zone( $site_tz ) ?? new \DateTimeZone( 'UTC' );
		$midnight = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $site )->setTime( 0, 0 )->modify( '+1 day' );

		return max( self::MIN_TTL, $midnight->getTimestamp() - $now );
	}

	/**
	 * The catalogue show a row belongs to: by TVMaze id, else by ICS name.
	 *
	 * @param array $row      Stored row.
	 * @param array $show_map Show map.
	 *
	 * @return int|null Null when it matches no catalogue show.
	 */
	private static function show_id( array $row, array $show_map ): ?int {
		$by_tvmaze = is_array( $show_map['by_tvmaze'] ?? null ) ? $show_map['by_tvmaze'] : array();
		$by_name   = is_array( $show_map['by_name'] ?? null ) ? $show_map['by_name'] : array();
		$catalogue = is_array( $show_map['catalogue'] ?? null ) ? $show_map['catalogue'] : array();

		$show_id = $by_tvmaze[ (int) $row['tvmaze_show_id'] ] ?? $by_name[ (string) $row['show_name'] ] ?? 0;
		$show_id = (int) $show_id;

		return ( $show_id > 0 && isset( $catalogue[ $show_id ] ) ) ? $show_id : null;
	}

	/**
	 * The show's timezone: its meta, else TVMaze's, else null.
	 *
	 * @param int   $show_id  Catalogue show id.
	 * @param array $row      Stored row.
	 * @param array $show_map Show map.
	 *
	 * @return \DateTimeZone|null
	 */
	private static function show_zone( int $show_id, array $row, array $show_map ): ?\DateTimeZone {
		$meta = $show_map['timezones'][ $show_id ] ?? '';

		return self::zone( is_string( $meta ) ? $meta : '' ) ?? self::zone( is_string( $row['show_tz'] ?? null ) ? $row['show_tz'] : '' );
	}

	/**
	 * A timezone, or null when the name isn't one.
	 *
	 * @param string $name Timezone name.
	 *
	 * @return \DateTimeZone|null
	 */
	private static function zone( string $name ): ?\DateTimeZone {
		if ( '' === $name ) {
			return null;
		}

		try {
			return new \DateTimeZone( $name );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * 00:00 on a Y-m-d date in a zone, as a timestamp.
	 *
	 * @param string        $date Y-m-d.
	 * @param \DateTimeZone $zone Zone.
	 *
	 * @return int|null Null for an invalid date.
	 */
	private static function midnight( string $date, \DateTimeZone $zone ): ?int {
		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $zone );

		return ( false !== $parsed && $parsed->format( 'Y-m-d' ) === $date ) ? $parsed->getTimestamp() : null;
	}

	/**
	 * An ISO 8601 timestamp with offset, as a timestamp.
	 *
	 * @param string $stamp Timestamp.
	 *
	 * @return int|null Null when it doesn't parse.
	 */
	private static function stamp( string $stamp ): ?int {
		$parsed = \DateTimeImmutable::createFromFormat( \DateTimeInterface::ATOM, $stamp );

		return false === $parsed ? null : $parsed->getTimestamp();
	}

	/**
	 * An int, or null.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int|null
	 */
	private static function int_or_null( $value ): ?int {
		return is_int( $value ) ? $value : null;
	}

	/**
	 * Episode title as plain text; empty and TVMaze's "TBA" placeholder are null.
	 *
	 * @param mixed $title Raw title.
	 *
	 * @return string|null
	 */
	private static function title( $title ): ?string {
		if ( ! is_string( $title ) ) {
			return null;
		}

		$title = App_Envelope::plain_text( $title );

		return ( '' === $title || 'TBA' === $title ) ? null : $title;
	}
}
