<?php
/**
 * Name: Death Month Count
 * Description: How many characters died in one month, for /what-happened/YYYY-MM.
 *
 * Pure: death-date rows in, a count out. No WordPress calls, so it is
 * unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Death_Month_Count {

	/**
	 * Count the characters with at least one death in $year_month.
	 *
	 * Each character counts once, however many of its deaths fall in the
	 * month. Every death date is checked, not only the latest, so a character
	 * who died in the month and again later still counts. Only IDs in
	 * $eligible_ids are counted: pass the year's dead characters, and the
	 * month can never come out larger than the year.
	 *
	 * @param array  $rows         Rows of array{post_id:int|string, meta_value:string}.
	 *                             meta_value is a raw ACF date: Ymd, or Y-m-d on
	 *                             legacy rows.
	 * @param array  $eligible_ids Character IDs that may be counted.
	 * @param string $year_month   The month, as YYYY-MM.
	 *
	 * @return int
	 */
	public static function count( array $rows, array $eligible_ids, string $year_month ): int {
		$target   = str_replace( '-', '', $year_month );
		$eligible = array_flip( array_map( 'intval', $eligible_ids ) );
		$counted  = array();

		foreach ( $rows as $row ) {
			$post_id = (int) ( $row['post_id'] ?? 0 );
			if ( ! isset( $eligible[ $post_id ] ) ) {
				continue;
			}

			// Strip the dashes so Ymd and Y-m-d compare the same way.
			$digits = preg_replace( '/\D/', '', (string) ( $row['meta_value'] ?? '' ) );
			if ( 8 !== strlen( $digits ) ) {
				continue;
			}

			if ( substr( $digits, 0, 6 ) === $target ) {
				$counted[ $post_id ] = true;
			}
		}

		return count( $counted );
	}
}
