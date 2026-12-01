<?php
/**
 * Name: Search Log Dedupe
 * Description: Decides whether a search term continues the previous one typed
 * by the same browser (so the row is updated) or starts a new search (insert).
 *
 * Pure: no WordPress, no I/O.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Dedupe {

	/**
	 * Seconds within which a prefix-related term replaces the previous row.
	 */
	const WINDOW = 5;

	/**
	 * Decide what to do with a new term.
	 *
	 * @param array|null $prev Last row for this token: array{id:int, term:string, at:int}.
	 * @param string     $term New term.
	 * @param int        $now  Current Unix time.
	 * @return int|null Row id to update, or null to insert.
	 */
	public static function decide( ?array $prev, string $term, int $now ): ?int {
		if ( null === $prev
			|| ! isset( $prev['id'], $prev['term'], $prev['at'] )
			|| ! is_int( $prev['id'] )
			|| ! is_string( $prev['term'] )
			|| ! is_int( $prev['at'] )
		) {
			return null;
		}

		if ( Search_Log_Mask::PLACEHOLDER === $prev['term'] ) {
			return null;
		}

		if ( $now - $prev['at'] >= self::WINDOW ) {
			return null;
		}

		$old = mb_strtolower( $prev['term'] );
		$new = mb_strtolower( $term );

		if ( '' === $old || '' === $new ) {
			return null;
		}

		if ( str_starts_with( $new, $old ) || str_starts_with( $old, $new ) ) {
			return $prev['id'];
		}

		return null;
	}
}
