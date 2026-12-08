<?php
/**
 * Unit tests for the batched raw export walker.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\Export_Batches;

class ExportBatchesTest extends TestCase {

	public function test_keeps_id_order_across_batches(): void {
		$out = Export_Batches::map(
			array( 5, 3, 9, 1, 7 ),
			2,
			static function ( $id ) {
				return array( 'uid' => $id );
			}
		);

		$this->assertSame(
			array(
				array( 'uid' => 5 ),
				array( 'uid' => 3 ),
				array( 'uid' => 9 ),
				array( 'uid' => 1 ),
				array( 'uid' => 7 ),
			),
			$out
		);
	}

	public function test_keeps_empty_rows_so_the_shape_is_unchanged(): void {
		// export_actor() returns array() for a private actor, and the raw
		// list has always carried that empty entry. Dropping it would change
		// the response.
		$out = Export_Batches::map(
			array( 1, 2, 3 ),
			10,
			static function ( $id ) {
				return 2 === $id ? array() : array( 'uid' => $id );
			}
		);

		$this->assertSame( array( array( 'uid' => 1 ), array(), array( 'uid' => 3 ) ), $out );
	}

	public function test_primes_each_batch_before_exporting_it(): void {
		$log = array();

		Export_Batches::map(
			array( 1, 2, 3, 4, 5 ),
			2,
			static function ( $id ) use ( &$log ) {
				$log[] = 'export:' . $id;
				return array();
			},
			static function ( array $batch ) use ( &$log ) {
				$log[] = 'prime:' . implode( ',', $batch );
			},
			static function ( array $batch ) use ( &$log ) {
				$log[] = 'release:' . implode( ',', $batch );
			}
		);

		$this->assertSame(
			array(
				'prime:1,2',
				'export:1',
				'export:2',
				'release:1,2',
				'prime:3,4',
				'export:3',
				'export:4',
				'release:3,4',
				'prime:5',
				'export:5',
				'release:5',
			),
			$log
		);
	}

	public function test_no_ids_calls_nothing(): void {
		$called = false;
		$flag   = static function () use ( &$called ) {
			$called = true;
		};

		$this->assertSame( array(), Export_Batches::map( array(), 50, $flag, $flag, $flag ) );
		$this->assertFalse( $called );
	}

	public function test_batch_size_below_one_is_treated_as_one(): void {
		$batches = array();

		Export_Batches::map(
			array( 1, 2 ),
			0,
			static function () {
				return array();
			},
			static function ( array $batch ) use ( &$batches ) {
				$batches[] = $batch;
			}
		);

		$this->assertSame( array( array( 1 ), array( 2 ) ), $batches );
	}
}
