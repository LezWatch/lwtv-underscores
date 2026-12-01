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
}
