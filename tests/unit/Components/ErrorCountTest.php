<?php
/**
 * Unit tests for Debugger's per-type error count, which lets a caller tell
 * that something it ran logged an error even when that code caught its own
 * exception (the statistics warm-up relies on this).
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Components;

use PHPUnit\Framework\TestCase;
use LWTV\_Components\Debugger;

class ErrorCountTest extends TestCase {

	/**
	 * PHP's error_log destination before the test.
	 *
	 * @var string|false
	 */
	private $old_error_log;

	protected function setUp(): void {
		// Keep the test's own error_log() calls out of the runner's output.
		$this->old_error_log = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- test-only, restored in tearDown().
	}

	protected function tearDown(): void {
		ini_set( 'error_log', (string) $this->old_error_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- restores setUp()'s change.
	}

	public function test_each_error_log_call_adds_one_to_its_type(): void {
		$debugger = new Debugger();
		$before   = $debugger->error_count( 'statistics' );

		$debugger->error_log( 'statistics', 'one' );
		$debugger->error_log( 'statistics', 'two' );

		$this->assertSame( $before + 2, $debugger->error_count( 'statistics' ) );
	}

	public function test_other_types_are_counted_apart(): void {
		$debugger = new Debugger();
		$before   = $debugger->error_count( 'death' );

		$debugger->error_log( 'tvmaze', 'not death' );

		$this->assertSame( $before, $debugger->error_count( 'death' ) );
	}

	public function test_the_type_is_matched_without_case(): void {
		$debugger = new Debugger();
		$before   = $debugger->error_count( 'statistics' );

		$debugger->error_log( 'Statistics', 'capitalised' );

		$this->assertSame( $before + 1, $debugger->error_count( 'STATISTICS' ) );
	}

	public function test_the_count_is_shared_by_every_instance(): void {
		$before = ( new Debugger() )->error_count( 'statistics' );

		( new Debugger() )->error_log( 'statistics', 'from another instance' );

		$this->assertSame( $before + 1, ( new Debugger() )->error_count( 'statistics' ) );
	}
}
