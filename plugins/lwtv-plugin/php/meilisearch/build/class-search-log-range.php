<?php
/**
 * Name: Search Log Range
 * Description: Normalises the report range and turns it into UTC bounds
 * starting at site-time midnight.
 *
 * Pure: no WordPress, no I/O.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Range {

	/**
	 * Allowed ranges, in days. The first is the default.
	 */
	const DAYS = array( 7, 30, 90 );

	/**
	 * Normalise a raw range value.
	 *
	 * @param mixed $raw Raw value (query string, null, etc.).
	 * @return int One of self::DAYS.
	 */
	public static function days( $raw ): int {
		if ( is_int( $raw ) || ( is_string( $raw ) && ctype_digit( $raw ) ) ) {
			$days = (int) $raw;
			if ( in_array( $days, self::DAYS, true ) ) {
				return $days;
			}
		}

		return self::DAYS[0];
	}

	/**
	 * Compute the UTC bounds of a range.
	 *
	 * @param int           $days Range in days (as returned by days()).
	 * @param int           $now  Current Unix time.
	 * @param \DateTimeZone $tz   Site timezone.
	 * @return array{days:int, start:string, end:string} UTC `Y-m-d H:i:s`.
	 */
	public static function bounds( int $days, int $now, \DateTimeZone $tz ): array {
		$utc   = new \DateTimeZone( 'UTC' );
		$end   = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $utc );
		$start = ( new \DateTimeImmutable( '@' . $now ) )
			->setTimezone( $tz )
			->modify( 'midnight' )
			->modify( '-' . ( $days - 1 ) . ' days' )
			->setTimezone( $utc );

		return array(
			'days'  => $days,
			'start' => $start->format( 'Y-m-d H:i:s' ),
			'end'   => $end->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * The bounds of the period before: the same span, moved back by $days site
	 * days. It ends as far into its last day as now is into today, so a
	 * part-finished today compares with an equally part-finished day.
	 *
	 * @param int           $days Range in days (as returned by days()).
	 * @param int           $now  Current Unix time.
	 * @param \DateTimeZone $tz   Site timezone.
	 * @return array{days:int, start:string, end:string} UTC `Y-m-d H:i:s`.
	 */
	public static function previous( int $days, int $now, \DateTimeZone $tz ): array {
		// Moved in site wall time, so a DST change between the two periods doesn't shift it by an hour.
		$then = ( new \DateTimeImmutable( '@' . $now ) )
			->setTimezone( $tz )
			->modify( '-' . $days . ' days' )
			->getTimestamp();

		return self::bounds( $days, $then, $tz );
	}
}
