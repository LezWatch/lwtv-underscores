<?php
/**
 * Unit tests for the Status tab's task history rows.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Task_Rows;

class TaskRowsTest extends TestCase {

	private const LABELS = array(
		'local_shows'   => 'Shows',
		'local_content' => 'Content',
	);

	private const KEYS = array( 'uid', 'index', 'index_uid', 'type', 'status', 'duration_ms', 'enqueued_at', 'finished_at', 'error' );

	/**
	 * A /tasks response shaped like lwtv.local's.
	 *
	 * @return array
	 */
	private static function response(): array {
		return array(
			'results' => array(
				array(
					'uid'        => 546,
					'batchUid'   => 546,
					'indexUid'   => 'local_content',
					'status'     => 'failed',
					'type'       => 'documentAdditionOrUpdate',
					'canceledBy' => null,
					'details'    => array(
						'receivedDocuments' => 501,
						'indexedDocuments'  => 0,
					),
					'error'      => array(
						'message' => 'Document identifier is invalid.',
						'code'    => 'invalid_document_id',
						'type'    => 'invalid_request',
						'link'    => 'https://docs.meilisearch.com/errors#invalid_document_id',
					),
					'duration'   => 'PT0.007971117S',
					'enqueuedAt' => '2026-11-26T23:12:03.641629099Z',
					'startedAt'  => '2026-11-26T23:12:03.653443779Z',
					'finishedAt' => '2026-11-26T23:12:03.661414896Z',
				),
				array(
					'uid'        => 545,
					'indexUid'   => 'local_shows',
					'status'     => 'succeeded',
					'type'       => 'settingsUpdate',
					'details'    => array( 'synonyms' => array( 'secretword' => array( 'x' ) ) ),
					'error'      => null,
					'duration'   => 'PT1M2.5S',
					'enqueuedAt' => '2026-11-26T23:10:00Z',
					'finishedAt' => '2026-11-26T23:11:02.5Z',
				),
				array(
					'uid'        => 544,
					'indexUid'   => 'local_nope',
					'status'     => 'succeeded',
					'type'       => 'indexCreation',
					'duration'   => 'PT0.1S',
					'enqueuedAt' => '2026-11-26T23:09:00Z',
					'finishedAt' => '2026-11-26T23:09:00.1Z',
				),
				array(
					'uid'        => 543,
					'indexUid'   => 'local_shows',
					'status'     => 'enqueued',
					'type'       => 'settingsUpdate',
					'duration'   => null,
					'enqueuedAt' => '2026-11-26T23:08:00Z',
					'finishedAt' => null,
				),
			),
			'total'   => 4,
			'limit'   => 15,
		);
	}

	public function test_rows_keep_only_whitelisted_fields(): void {
		$rows = Task_Rows::rows( self::response(), self::LABELS );

		foreach ( $rows as $row ) {
			$this->assertSame( self::KEYS, array_keys( $row ) );
		}
		$json = (string) json_encode( $rows ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- No WP in unit tests.
		$this->assertStringNotContainsString( 'details', $json );
		$this->assertStringNotContainsString( 'secretword', $json );
		$this->assertStringNotContainsString( 'batchUid', $json );
		$this->assertStringNotContainsString( 'docs.meilisearch.com', $json );
	}

	public function test_tasks_of_other_indexes_are_dropped(): void {
		$uids = array_column( Task_Rows::rows( self::response(), self::LABELS ), 'index_uid' );

		$this->assertNotContains( 'local_nope', $uids );
	}

	public function test_index_label_comes_from_labels(): void {
		$rows = Task_Rows::rows( self::response(), self::LABELS );

		$this->assertSame( 'Content', $rows[0]['index'] );
		$this->assertSame( 'Shows', $rows[1]['index'] );
	}

	public function test_failed_task_has_code_and_message(): void {
		$rows = Task_Rows::rows( self::response(), self::LABELS );

		$this->assertSame(
			array(
				'code'    => 'invalid_document_id',
				'message' => 'Document identifier is invalid.',
			),
			$rows[0]['error']
		);
		$this->assertSame( 'failed', $rows[0]['status'] );
		$this->assertSame( 'documentAdditionOrUpdate', $rows[0]['type'] );
		$this->assertSame( '2026-11-26T23:12:03.661414896Z', $rows[0]['finished_at'] );
	}

	public function test_succeeded_task_has_null_error(): void {
		$this->assertNull( Task_Rows::rows( self::response(), self::LABELS )[1]['error'] );
	}

	public function test_duration_is_parsed_to_ms(): void {
		$this->assertSame( 8, Task_Rows::duration_ms( 'PT0.007971117S' ) );
		$this->assertSame( 62500, Task_Rows::duration_ms( 'PT1M2.5S' ) );
		$this->assertSame( 3600000, Task_Rows::duration_ms( 'PT1H' ) );
		$this->assertNull( Task_Rows::duration_ms( null ) );
		$this->assertNull( Task_Rows::duration_ms( 'garbage' ) );
		$this->assertNull( Task_Rows::duration_ms( 'PT' ) );
	}

	public function test_order_is_kept(): void {
		$this->assertSame( array( 546, 545, 543 ), array_column( Task_Rows::rows( self::response(), self::LABELS ), 'uid' ) );
	}

	public function test_rows_of_a_non_array_response_are_empty(): void {
		$this->assertSame( array(), Task_Rows::rows( null, self::LABELS ) );
		$this->assertSame( array(), Task_Rows::rows( array( 'results' => 'x' ), self::LABELS ) );
		$this->assertSame( array(), Task_Rows::rows( array( 'results' => array( 'x', 5 ) ), self::LABELS ) );
	}

	public function test_missing_fields_get_safe_defaults(): void {
		$rows = Task_Rows::rows(
			array(
				'results' => array(
					array(
						'uid'      => 7,
						'indexUid' => 'local_shows',
					),
				),
			),
			self::LABELS
		);

		$this->assertSame( '', $rows[0]['type'] );
		$this->assertSame( '', $rows[0]['status'] );
		$this->assertSame( '', $rows[0]['enqueued_at'] );
		$this->assertNull( $rows[0]['finished_at'] );
		$this->assertNull( $rows[0]['duration_ms'] );
		$this->assertNull( $rows[0]['error'] );
	}
}
