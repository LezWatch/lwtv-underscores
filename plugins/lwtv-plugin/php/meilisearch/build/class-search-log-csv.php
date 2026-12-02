<?php
/**
 * Name: Search Log Csv
 * Description: Builds the rows of the search log CSV export (header first).
 * Terms that a spreadsheet would read as a formula are prefixed with an
 * apostrophe.
 *
 * Pure: no WordPress, no output.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Csv {

	/**
	 * Column headings.
	 */
	const HEADER = array( 'searched_at', 'term', 'scope', 'hits', 'response_ms', 'fallback' );

	/**
	 * Build CSV rows.
	 *
	 * @param array         $rows   DB rows (created_at in UTC).
	 * @param \DateTimeZone $tz     Site timezone.
	 * @param bool          $header Whether to start with the header row (false for a later chunk).
	 * @return array The header row if asked for, then one list per DB row.
	 */
	public static function rows( array $rows, \DateTimeZone $tz, bool $header = true ): array {
		$out = $header ? array( self::HEADER ) : array();
		$utc = new \DateTimeZone( 'UTC' );

		foreach ( $rows as $row ) {
			$when = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) ( $row['created_at'] ?? '' ), $utc );
			$term = (string) ( $row['query_term'] ?? '' );

			if ( '' !== $term && in_array( $term[0], array( '=', '+', '-', '@' ), true ) ) {
				$term = "'" . $term;
			}

			$out[] = array(
				$when ? $when->setTimezone( $tz )->format( 'Y-m-d H:i:s' ) : '',
				$term,
				(string) ( $row['index_scope'] ?? '' ),
				(int) ( $row['hits'] ?? 0 ),
				(int) ( $row['response_time_ms'] ?? 0 ),
				! empty( $row['fallback'] ) ? 'yes' : 'no',
			);
		}

		return $out;
	}
}
