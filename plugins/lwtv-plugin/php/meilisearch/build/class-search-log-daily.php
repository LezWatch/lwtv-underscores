<?php
/**
 * Name: Search Log Daily
 * Description: Turns time-bucketed search log counts into one point per site
 * day (or per week, for long ranges), with empty days filled in.
 *
 * Pure: no WordPress, no I/O. The query buckets rows by UTC time (15 minutes
 * is fine-grained enough for every real timezone offset); this class moves each
 * bucket onto its site-time day, so days follow the site's timezone and DST.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Daily {

	/**
	 * Ranges longer than this many days are shown by week.
	 */
	const WEEKLY_AFTER = 30;

	/**
	 * Build the series for a range ending now.
	 *
	 * @param array         $rows Rows of {bucket (UTC `Y-m-d H:i:s`), total, zero, non_fallback}.
	 * @param int           $days Range in days (Search_Log_Range::days()).
	 * @param int           $now  Current Unix time.
	 * @param \DateTimeZone $tz   Site timezone.
	 * @return array{unit: string, points: array} unit is 'day' or 'week'; each point is
	 *     {start, end (site dates, `Y-m-d`), total, zero_rate (percent, one decimal, or null)}.
	 */
	public static function series( array $rows, int $days, int $now, \DateTimeZone $tz ): array {
		$today = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->setTime( 0, 0 );

		// Every site day in the range, oldest first, empty.
		$daily = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$daily[ $today->modify( '-' . $i . ' days' )->format( 'Y-m-d' ) ] = array(
				'total'        => 0,
				'zero'         => 0,
				'non_fallback' => 0,
			);
		}

		$utc = new \DateTimeZone( 'UTC' );
		foreach ( $rows as $row ) {
			try {
				$day = ( new \DateTimeImmutable( (string) ( $row['bucket'] ?? '' ), $utc ) )->setTimezone( $tz )->format( 'Y-m-d' );
			} catch ( \Exception $e ) {
				continue;
			}
			if ( ! isset( $daily[ $day ] ) ) {
				continue;
			}
			$daily[ $day ]['total']        += (int) ( $row['total'] ?? 0 );
			$daily[ $day ]['zero']         += (int) ( $row['zero'] ?? 0 );
			$daily[ $day ]['non_fallback'] += (int) ( $row['non_fallback'] ?? 0 );
		}

		$weekly = $days > self::WEEKLY_AFTER;
		$chunks = $weekly ? self::weeks( array_keys( $daily ) ) : array_map(
			static function ( string $day ): array {
				return array( $day );
			},
			array_keys( $daily )
		);

		$points = array();
		foreach ( $chunks as $chunk ) {
			$sum = array(
				'total'        => 0,
				'zero'         => 0,
				'non_fallback' => 0,
			);
			foreach ( $chunk as $day ) {
				foreach ( $sum as $field => $n ) {
					$sum[ $field ] = $n + $daily[ $day ][ $field ];
				}
			}

			$points[] = array(
				'start'     => $chunk[0],
				'end'       => $chunk[ count( $chunk ) - 1 ],
				'total'     => $sum['total'],
				'zero_rate' => $sum['non_fallback'] > 0 ? round( $sum['zero'] / $sum['non_fallback'] * 100, 1 ) : null,
			);
		}

		return array(
			'unit'   => $weekly ? 'week' : 'day',
			'points' => $points,
		);
	}

	/**
	 * Split days into weeks that end on the last day, so only the oldest week
	 * can be short.
	 *
	 * @param string[] $days Days, oldest first.
	 * @return array List of lists of days.
	 */
	private static function weeks( array $days ): array {
		$first = count( $days ) % 7;
		$weeks = $first > 0 ? array( array_slice( $days, 0, $first ) ) : array();

		return array_merge( $weeks, array_chunk( array_slice( $days, $first ), 7 ) );
	}
}
