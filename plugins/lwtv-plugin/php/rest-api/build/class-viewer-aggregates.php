<?php
/**
 * Name: Viewer Aggregates
 * Description: Checks the PWA's ratings aggregates and plans the viewer score meta writes.
 *
 * Pure: a decoded response body in, a plan out. Fetching the body and writing
 * the meta are Schedulers\Viewer_Score_Task's job. The shape is the PWA's
 * GET /api/ratings/aggregates (LezWatch/pwa docs/api/ratings-v1.md). See
 * docs/superpowers/specs/2026-12-18-viewer-score-ingest-design.md.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Viewer_Aggregates {

	/**
	 * The only schema_version this reads.
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * The PWA never lists a show with fewer votes, and the minimum setting
	 * never goes below it.
	 */
	const FLOOR = 5;

	/**
	 * Minimum viewer ratings when the setting has never been saved.
	 */
	const DEFAULT_MIN_VOTES = 10;

	/**
	 * Fields every listed show has.
	 */
	const SHOW_FIELDS = array( 'show_id', 'votes', 'average', 'low', 'high', 'controversial' );

	/**
	 * The Minimum viewer ratings setting as a whole number, never below FLOOR.
	 * A blank or garbled value is FLOOR, not 0.
	 *
	 * @param mixed $value Saved or posted value.
	 *
	 * @return int
	 */
	public static function min_votes( $value ): int {
		$int = is_numeric( $value ) ? (int) $value : 0;

		return max( self::FLOOR, $int );
	}

	/**
	 * Check a decoded response body. Anything unexpected is an error and lists
	 * no shows, so a bad answer never changes a score.
	 *
	 * @param mixed $body Decoded JSON.
	 *
	 * @return array{error: string, floor: int, shows: array<int, array{votes: int, average: float, low: int, high: int, controversial: bool}>}
	 */
	public static function parse( $body ): array {
		$fail = static function ( string $error ): array {
			return array(
				'error' => $error,
				'floor' => self::FLOOR,
				'shows' => array(),
			);
		};

		if ( ! is_array( $body ) ) {
			return $fail( 'The response is not a JSON object.' );
		}

		if ( self::SCHEMA_VERSION !== ( $body['schema_version'] ?? null ) ) {
			return $fail( 'Unknown schema_version.' );
		}

		$floor = $body['floor'] ?? null;
		if ( ! is_int( $floor ) || $floor < self::FLOOR ) {
			return $fail( 'floor must be a whole number of at least ' . self::FLOOR . '.' );
		}

		$list = $body['shows'] ?? null;
		if ( ! is_array( $list ) || ! array_is_list( $list ) ) {
			return $fail( 'shows must be a list.' );
		}

		$shows = array();
		foreach ( $list as $index => $show ) {
			$error = self::show_error( $show, $floor );
			if ( '' !== $error ) {
				return $fail( sprintf( 'shows[%d]: %s', $index, $error ) );
			}

			$id = $show['show_id'];
			if ( isset( $shows[ $id ] ) ) {
				return $fail( sprintf( 'shows[%d]: show %d is listed twice.', $index, $id ) );
			}

			$shows[ $id ] = array(
				'votes'         => $show['votes'],
				'average'       => round( (float) $show['average'], 2 ),
				'low'           => $show['low'],
				'high'          => $show['high'],
				'controversial' => $show['controversial'],
			);
		}

		return array(
			'error' => '',
			'floor' => $floor,
			'shows' => $shows,
		);
	}

	/**
	 * What to write, per show. Kept apart from the writing so a later hold
	 * guard (#757 part C) can sit between the plan and the meta.
	 *
	 * - publish: listed shows at or above $min_votes get score and votes.
	 * - unpublish: listed shows below it, and shows with viewer meta that are
	 *   no longer listed, lose score and votes.
	 * - split: every listed show's low, high and controversial, for editors.
	 * - clear_split: shows with viewer meta that are no longer listed lose those.
	 *
	 * An id that isn't a published show is skipped.
	 *
	 * @param array $shows      parse()'s shows.
	 * @param int   $min_votes  The Minimum viewer ratings setting.
	 * @param int[] $published  Ids of published shows.
	 * @param int[] $had_meta   Ids of shows that have any viewer meta now.
	 *
	 * @return array{publish: array<int, array{score: float, votes: int}>, unpublish: int[], split: array<int, array{low: int, high: int, controversial: bool}>, clear_split: int[]}
	 */
	public static function plan( array $shows, int $min_votes, array $published, array $had_meta ): array {
		$min_votes = self::min_votes( $min_votes );
		$published = array_flip( array_map( 'intval', $published ) );
		$plan      = array(
			'publish'     => array(),
			'unpublish'   => array(),
			'split'       => array(),
			'clear_split' => array(),
		);

		foreach ( $shows as $id => $show ) {
			if ( ! isset( $published[ $id ] ) ) {
				continue;
			}

			if ( $show['votes'] >= $min_votes ) {
				$plan['publish'][ $id ] = array(
					'score' => $show['average'],
					'votes' => $show['votes'],
				);
			} else {
				$plan['unpublish'][] = $id;
			}

			$plan['split'][ $id ] = array(
				'low'           => $show['low'],
				'high'          => $show['high'],
				'controversial' => $show['controversial'],
			);
		}

		foreach ( array_map( 'intval', $had_meta ) as $id ) {
			if ( ! isset( $shows[ $id ] ) ) {
				$plan['unpublish'][]   = $id;
				$plan['clear_split'][] = $id;
			}
		}

		ksort( $plan['publish'] );
		ksort( $plan['split'] );
		$plan['unpublish']   = array_values( array_unique( $plan['unpublish'] ) );
		$plan['clear_split'] = array_values( array_unique( $plan['clear_split'] ) );
		sort( $plan['unpublish'] );
		sort( $plan['clear_split'] );

		return $plan;
	}

	/**
	 * Why one listed show is malformed, or '' if it's fine.
	 *
	 * @param mixed $show  One entry of shows.
	 * @param int   $floor The response's floor.
	 *
	 * @return string
	 */
	private static function show_error( $show, int $floor ): string {
		if ( ! is_array( $show ) ) {
			return 'not an object.';
		}

		foreach ( self::SHOW_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $show ) ) {
				return "missing {$field}.";
			}
		}

		foreach ( array( 'show_id', 'votes', 'low', 'high' ) as $field ) {
			if ( ! is_int( $show[ $field ] ) || $show[ $field ] < 0 ) {
				return "{$field} must be a whole number.";
			}
		}

		if ( $show['show_id'] < 1 ) {
			return 'show_id must be positive.';
		}

		if ( $show['votes'] < $floor ) {
			return 'votes is below floor.';
		}

		if ( $show['low'] + $show['high'] > $show['votes'] ) {
			return 'low and high add up to more than votes.';
		}

		$average = $show['average'];
		if ( ! ( is_int( $average ) || is_float( $average ) ) || $average < 1 || $average > 5 ) {
			return 'average must be a number from 1 to 5.';
		}

		if ( ! is_bool( $show['controversial'] ) ) {
			return 'controversial must be true or false.';
		}

		return '';
	}
}
