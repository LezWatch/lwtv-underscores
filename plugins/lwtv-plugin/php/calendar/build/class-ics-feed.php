<?php
/**
 * TVMaze ICS feed checks
 *
 * Pure checks for the nightly TVMaze download: whether a response is a whole
 * calendar worth saving, and whether the saved file is too old. No WordPress
 * globals, no HTTP, no file access.
 *
 * @package lwtv-plugin
 */

namespace LWTV\Calendar\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Ics_Feed
 */
class Ics_Feed {

	/**
	 * How old the saved file can get before it counts as stale.
	 *
	 * A day plus an hour, so a daily run that starts a little later than the
	 * day before isn't flagged.
	 *
	 * @var int
	 */
	public const STALE_AFTER = DAY_IN_SECONDS + HOUR_IN_SECONDS;

	/**
	 * Whether a download response is a complete calendar.
	 *
	 * Anything else (an error status, an HTML error page, a cut-off body) must
	 * not replace the file we already have.
	 *
	 * @param  int    $code HTTP status code.
	 * @param  string $body Response body.
	 * @return bool
	 */
	public static function is_valid_response( int $code, string $body ): bool {
		if ( 200 !== $code ) {
			return false;
		}

		// Strip a UTF-8 byte order mark and leading whitespace.
		$body = ltrim( preg_replace( '/^\xEF\xBB\xBF/', '', $body ) ?? $body );

		// iCalendar property names are case-insensitive (RFC 5545 §2).
		return 0 === stripos( $body, 'BEGIN:VCALENDAR' )
			&& false !== stripos( $body, 'END:VCALENDAR' );
	}

	/**
	 * How many events start at or after $now.
	 *
	 * The feed runs from about a month back to a few months ahead, so a
	 * working feed always has some. None at all means the feed is broken or
	 * empty, which a well-formed body alone doesn't show. A local-time start
	 * (TZID) is read as UTC: hours off at most, which doesn't matter here.
	 *
	 * @param  string $body ICS body.
	 * @param  int    $now  Current timestamp.
	 * @return int
	 */
	public static function upcoming_count( string $body, int $now ): int {
		if ( ! preg_match_all( '/^DTSTART[^:\r\n]*:(\d{8})(?:T(\d{6}))?/mi', $body, $matches, PREG_SET_ORDER ) ) {
			return 0;
		}

		$utc   = new \DateTimeZone( 'UTC' );
		$count = 0;
		foreach ( $matches as $match ) {
			$start = \DateTimeImmutable::createFromFormat( '!Ymd His', $match[1] . ' ' . ( ( $match[2] ?? '' ) ?: '000000' ), $utc );
			if ( false !== $start && $start->getTimestamp() >= $now ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Whether the saved file is older than STALE_AFTER.
	 *
	 * @param  int $mtime File modification time; 0 when the file is missing.
	 * @param  int $now   Current timestamp.
	 * @return bool
	 */
	public static function is_stale( int $mtime, int $now ): bool {
		return $mtime <= 0 || ( $now - $mtime ) > self::STALE_AFTER;
	}
}
