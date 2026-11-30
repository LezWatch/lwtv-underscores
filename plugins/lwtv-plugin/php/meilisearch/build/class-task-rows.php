<?php
/**
 * Name: Task Rows
 * Description: Meilisearch tasks as rows for the Status tab's task history.
 *
 * Pure. `/tasks` is global to the server, so only tasks of this site's
 * indexes are kept, and only the fields the table shows: a task's
 * `details` can hold whole settings payloads, so it never leaves the server.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Task_Rows {

	/**
	 * How many tasks the history shows.
	 */
	const LIMIT = 15;

	/**
	 * The rows, newest first as Meilisearch returns them.
	 *
	 * @param mixed                 $response A decoded GET /tasks response.
	 * @param array<string, string> $labels   This site's index uids => labels.
	 * @return array<int, array{uid: int, index: string, index_uid: string, type: string, status: string, duration_ms: int|null, enqueued_at: string, finished_at: string|null, error: array{code: string, message: string}|null}>
	 */
	public static function rows( mixed $response, array $labels ): array {
		if ( ! is_array( $response ) || ! is_array( $response['results'] ?? null ) ) {
			return array();
		}

		$rows = array();
		foreach ( $response['results'] as $task ) {
			if ( ! is_array( $task ) ) {
				continue;
			}
			$uid = is_string( $task['indexUid'] ?? null ) ? $task['indexUid'] : '';
			if ( ! isset( $labels[ $uid ] ) ) {
				continue;
			}

			$error  = is_array( $task['error'] ?? null ) ? $task['error'] : null;
			$rows[] = array(
				'uid'         => (int) ( $task['uid'] ?? 0 ),
				'index'       => (string) $labels[ $uid ],
				'index_uid'   => $uid,
				'type'        => self::text( $task['type'] ?? '' ),
				'status'      => self::text( $task['status'] ?? '' ),
				'duration_ms' => self::duration_ms( $task['duration'] ?? null ),
				'enqueued_at' => self::text( $task['enqueuedAt'] ?? '' ),
				'finished_at' => is_string( $task['finishedAt'] ?? null ) ? $task['finishedAt'] : null,
				'error'       => null === $error ? null : array(
					'code'    => self::text( $error['code'] ?? '' ),
					'message' => self::text( $error['message'] ?? '' ),
				),
			);
		}

		return $rows;
	}

	/**
	 * An ISO 8601 duration (PT#H#M#.#S, as Meilisearch writes it) in milliseconds.
	 *
	 * @param mixed $iso Duration.
	 * @return int|null Null when it isn't a duration.
	 */
	public static function duration_ms( mixed $iso ): ?int {
		if ( ! is_string( $iso ) || ! preg_match( '/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?$/', $iso, $m ) || 'PT' === $iso ) {
			return null;
		}

		$seconds = (int) ( $m[1] ?? 0 ) * 3600 + (int) ( $m[2] ?? 0 ) * 60 + (float) ( $m[3] ?? 0 );

		return (int) round( $seconds * 1000 );
	}

	/**
	 * A scalar as a string; anything else as ''.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( mixed $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
