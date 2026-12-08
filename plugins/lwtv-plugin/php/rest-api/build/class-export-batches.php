<?php
/**
 * Name: Export Batches
 * Description: Walks a list of post IDs in fixed-size batches for /export/raw/.
 *
 * Pure: IDs and callables in, rows out. The WordPress work (priming caches,
 * building a row, releasing caches) is passed in, so the ordering and batching
 * are unit-tested without WordPress.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Export_Batches {

	/**
	 * Map every ID to a row, one batch at a time.
	 *
	 * For each batch: $before( $batch ), then $export( $id ) for each ID in
	 * order, then $after( $batch ). Rows come back in the same order as $ids,
	 * and empty rows are kept, because the raw export has always returned an
	 * empty entry for a private actor.
	 *
	 * @param array<int> $ids    Post IDs, in output order.
	 * @param int        $size   Batch size. Anything below 1 is treated as 1.
	 * @param callable   $export Maps one ID to its row.
	 * @param ?callable  $before Runs before a batch, given that batch's IDs.
	 * @param ?callable  $after  Runs after a batch, given that batch's IDs.
	 *
	 * @return array<int, mixed>
	 */
	public static function map( array $ids, int $size, callable $export, ?callable $before = null, ?callable $after = null ): array {
		$rows = array();

		foreach ( array_chunk( array_values( $ids ), max( 1, $size ) ) as $batch ) {
			if ( null !== $before ) {
				$before( $batch );
			}

			foreach ( $batch as $id ) {
				$rows[] = $export( $id );
			}

			if ( null !== $after ) {
				$after( $batch );
			}
		}

		return $rows;
	}
}
