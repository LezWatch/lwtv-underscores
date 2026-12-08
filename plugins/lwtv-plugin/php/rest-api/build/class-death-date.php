<?php
/**
 * Name: Death Date
 * Description: Parse one stored character death date for Bury Your Queers.
 *
 * ACF's date_picker stores raw postmeta as Ymd; legacy rows that predate the
 * ACF migration and were never re-saved are still Y-m-d. Both are accepted,
 * and nothing else is. This replaces date_parse_from_format( 'Y-m-d', … ),
 * which only read Ymd values because PHP fills in the fields and reports
 * the mismatch in error_count, which nobody checked (#823).
 *
 * Stricter than Death_Month_Count, which strips every non-digit: this only
 * allows the two real formats, so "2016/01/05" or "2016-0105" are rejected
 * rather than read. An impossible date such as 20160231 is rejected too,
 * where mktime() would have rolled it over into March.
 *
 * Pure: a string in, an array out. No WordPress calls, so it is unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Death_Date {

	/**
	 * Ymd, or Y-m-d with both dashes. Never a mix of the two.
	 */
	const PATTERN = '/^(\d{4})(?:(\d{2})(\d{2})|-(\d{2})-(\d{2}))$/';

	/**
	 * Parse a raw death date.
	 *
	 * @param mixed $raw A stored death date: Ymd or Y-m-d.
	 *
	 * @return array{year:int, month:int, day:int}|null Null when $raw is not
	 *                                                  a string in one of the
	 *                                                  two formats, or is not
	 *                                                  a real calendar date.
	 */
	public static function parse( $raw ): ?array {
		if ( ! is_string( $raw ) || ! preg_match( self::PATTERN, $raw, $m ) ) {
			return null;
		}

		// Groups 2 and 3 hold Ymd; groups 4 and 5 hold Y-m-d.
		$year  = (int) $m[1];
		$month = (int) ( '' !== $m[2] ? $m[2] : $m[4] );
		$day   = (int) ( '' !== $m[2] ? $m[3] : $m[5] );

		if ( ! checkdate( $month, $day, $year ) ) {
			return null;
		}

		return array(
			'year'  => $year,
			'month' => $month,
			'day'   => $day,
		);
	}

	/**
	 * Unix timestamp for a death date, at 8pm (prime time) server-local.
	 *
	 * @param mixed $raw A stored death date: Ymd or Y-m-d.
	 *
	 * @return int|null Null when the date does not parse.
	 */
	public static function timestamp( $raw ): ?int {
		$date = self::parse( $raw );
		if ( null === $date ) {
			return null;
		}

		$timestamp = mktime( 20, 0, 0, $date['month'], $date['day'], $date['year'] );

		return false === $timestamp ? null : $timestamp;
	}
}
