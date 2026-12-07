<?php
/**
 * Name: Search Log Report
 * Description: Shapes SQL aggregates and rows into the admin report payloads.
 *
 * Pure: no WordPress, no I/O. Inputs come from $wpdb, so numbers arrive as
 * strings.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Report {

	/**
	 * Rows per table.
	 */
	const LIMIT = 50;

	/**
	 * Response time above which a search counts as slow.
	 */
	const SLOW_MS = 1500;

	/**
	 * Summary tiles. The zero rate is measured over non-fallback searches
	 * (zero / non_fallback); the fallback rate over all searches (fallback / total).
	 *
	 * @param array $agg {total, zero, non_fallback, fallback, avg_ms}.
	 * @return array{total:int, zero_rate:?float, avg_ms:?int, fallback_rate:?float}
	 */
	public static function summary( array $agg ): array {
		$total        = (int) ( $agg['total'] ?? 0 );
		$zero         = (int) ( $agg['zero'] ?? 0 );
		$non_fallback = (int) ( $agg['non_fallback'] ?? 0 );
		$fallback     = (int) ( $agg['fallback'] ?? 0 );

		return array(
			'total'         => $total,
			'zero_rate'     => $non_fallback > 0 ? round( $zero / $non_fallback * 100, 1 ) : null,
			'avg_ms'        => $total > 0 && isset( $agg['avg_ms'] ) ? (int) round( (float) $agg['avg_ms'] ) : null,
			'fallback_rate' => $total > 0 ? round( $fallback / $total * 100, 1 ) : null,
		);
	}

	/**
	 * Shape table rows.
	 *
	 * @param array $rows SQL rows.
	 * @return array List of {term, scope, searches, avg_hits? (float|null), avg_ms?, fallbacks?, masked}.
	 */
	public static function rows( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			$term = (string) ( $row['query_term'] ?? '' );
			$item = array(
				'term'     => $term,
				'scope'    => (string) ( $row['index_scope'] ?? '' ),
				'searches' => (int) ( $row['searches'] ?? 0 ),
			);

			// Present but null when every row in the group fell back (no meaningful hits).
			if ( array_key_exists( 'avg_hits', $row ) ) {
				$item['avg_hits'] = null === $row['avg_hits'] ? null : round( (float) $row['avg_hits'], 1 );
			}
			if ( isset( $row['avg_ms'] ) ) {
				$item['avg_ms'] = (int) round( (float) $row['avg_ms'] );
			}
			if ( isset( $row['fallbacks'] ) ) {
				$item['fallbacks'] = (int) $row['fallbacks'];
			}

			$item['masked'] = Search_Log_Mask::PLACEHOLDER === $term;
			$out[]          = $item;
		}

		return $out;
	}

	/**
	 * A percentile of response times, nearest-rank.
	 *
	 * @param array $counts Rows of {ms, n}: how many searches took each time, in any order.
	 * @param float $p      Percentile, 0 to 100.
	 * @return int|null Milliseconds, or null with no searches.
	 */
	public static function percentile( array $counts, float $p ): ?int {
		$times = array();
		foreach ( $counts as $row ) {
			$n = (int) ( $row['n'] ?? 0 );
			if ( $n > 0 ) {
				$ms           = (int) ( $row['ms'] ?? 0 );
				$times[ $ms ] = ( $times[ $ms ] ?? 0 ) + $n;
			}
		}

		$total = array_sum( $times );
		if ( 0 === $total ) {
			return null;
		}

		ksort( $times );
		$rank = max( 1, (int) ceil( max( 0.0, min( 100.0, $p ) ) / 100 * $total ) );
		$seen = 0;
		foreach ( $times as $ms => $n ) {
			$seen += $n;
			if ( $seen >= $rank ) {
				return (int) $ms;
			}
		}

		return (int) array_key_last( $times );
	}

	/**
	 * The median and 95th-percentile response times.
	 *
	 * @param array $counts Rows of {ms, n}.
	 * @return array{p50_ms:?int, p95_ms:?int}
	 */
	public static function timing( array $counts ): array {
		return array(
			'p50_ms' => self::percentile( $counts, 50 ),
			'p95_ms' => self::percentile( $counts, 95 ),
		);
	}

	/**
	 * How the summary changed since the previous period. Each change is null
	 * when either period can't give it.
	 *
	 * @param array $current  {total, zero_rate, p50_ms, fallback_rate}.
	 * @param array $previous The same, for the previous period.
	 * @return array{total_pct:?float, zero_rate_pts:?float, p50_ms:?int, fallback_rate_pts:?float}
	 *     total_pct is the percent change in searches; the rates change in percentage points.
	 */
	public static function change( array $current, array $previous ): array {
		$before = (int) ( $previous['total'] ?? 0 );

		return array(
			'total_pct'         => $before > 0 ? round( ( (int) ( $current['total'] ?? 0 ) - $before ) / $before * 100, 1 ) : null,
			'zero_rate_pts'     => self::difference( $current['zero_rate'] ?? null, $previous['zero_rate'] ?? null ),
			'p50_ms'            => isset( $current['p50_ms'], $previous['p50_ms'] ) ? (int) $current['p50_ms'] - (int) $previous['p50_ms'] : null,
			'fallback_rate_pts' => self::difference( $current['fallback_rate'] ?? null, $previous['fallback_rate'] ?? null ),
		);
	}

	/**
	 * A difference in percentage points, or null.
	 *
	 * @param mixed $now    Current rate.
	 * @param mixed $before Previous rate.
	 * @return float|null One decimal.
	 */
	private static function difference( $now, $before ): ?float {
		if ( null === $now || null === $before ) {
			return null;
		}

		// round() of a -0.0 result would print as "-0".
		return round( (float) $now - (float) $before, 1 ) + 0.0;
	}
}
