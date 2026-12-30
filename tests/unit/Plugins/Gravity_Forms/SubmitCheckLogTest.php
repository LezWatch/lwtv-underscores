<?php
/**
 * Unit tests for the submit-time duplicate check's failure notes and timing record.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Plugins\Gravity_Forms;

use PHPUnit\Framework\TestCase;
use LWTV\Plugins\Gravity_Forms\Build\Submit_Check_Log;

class SubmitCheckLogTest extends TestCase {

	// Timeouts.

	public function test_curl_28_is_a_timeout(): void {
		$this->assertTrue( Submit_Check_Log::is_timeout( 'request failed: cURL error 28: Operation timed out after 12001 milliseconds with 0 bytes received' ) );
	}

	public function test_timed_out_wording_is_a_timeout(): void {
		$this->assertTrue( Submit_Check_Log::is_timeout( 'Google Sheets request failed: Resolving timed out after 12000 milliseconds' ) );
	}

	public function test_other_errors_are_not_timeouts(): void {
		$this->assertFalse( Submit_Check_Log::is_timeout( 'HTTP 503: The model is overloaded' ) );
		$this->assertFalse( Submit_Check_Log::is_timeout( 'cURL error 6: Could not resolve host' ) );
		$this->assertFalse( Submit_Check_Log::is_timeout( '' ) );
	}

	public function test_outcome_for_errors(): void {
		$this->assertSame( Submit_Check_Log::GEMINI_TIMEOUT, Submit_Check_Log::failure_outcome( 'gemini', 'cURL error 28: Operation timed out' ) );
		$this->assertSame( Submit_Check_Log::GEMINI_ERROR, Submit_Check_Log::failure_outcome( 'gemini', 'HTTP 400: bad request' ) );
		$this->assertSame( Submit_Check_Log::SHEET_TIMEOUT, Submit_Check_Log::failure_outcome( 'sheet', 'cURL error 28: Operation timed out' ) );
		$this->assertSame( Submit_Check_Log::SHEET_ERROR, Submit_Check_Log::failure_outcome( 'sheet', 'Completed tab: missing Name' ) );
	}

	// Notes.

	public function test_gemini_timeout_note_says_it_timed_out_and_was_not_checked(): void {
		$note = Submit_Check_Log::failure_note( Submit_Check_Log::GEMINI_TIMEOUT, 'cURL error 28: Operation timed out', 12 );
		$this->assertStringContainsString( 'Gemini timed out after 12 seconds', $note );
		$this->assertStringContainsString( 'not checked for duplicates', $note );
		$this->assertStringContainsString( 'may be a duplicate', $note );
	}

	public function test_sheet_timeout_note_names_the_sheet(): void {
		$note = Submit_Check_Log::failure_note( Submit_Check_Log::SHEET_TIMEOUT, 'cURL error 28', 5 );
		$this->assertStringContainsString( 'Content to Add sheet timed out after 5 seconds', $note );
		$this->assertStringContainsString( 'not checked for duplicates', $note );
	}

	public function test_error_note_includes_the_short_error(): void {
		$note = Submit_Check_Log::failure_note( Submit_Check_Log::GEMINI_ERROR, 'HTTP 400: bad request', 12 );
		$this->assertStringContainsString( 'Gemini failed (HTTP 400: bad request)', $note );
		$this->assertStringContainsString( 'not checked for duplicates', $note );
	}

	public function test_one_second_is_singular(): void {
		$note = Submit_Check_Log::failure_note( Submit_Check_Log::GEMINI_TIMEOUT, '', 1 );
		$this->assertStringContainsString( 'after 1 second,', $note );
	}

	public function test_no_note_for_other_outcomes(): void {
		$this->assertSame( '', Submit_Check_Log::failure_note( Submit_Check_Log::ANSWERED, '', 12 ) );
		$this->assertSame( '', Submit_Check_Log::failure_note( Submit_Check_Log::SKIPPED, '', 12 ) );
	}

	// Timing record.

	public function test_timing_record_keeps_whole_milliseconds(): void {
		$record = Submit_Check_Log::timing( Submit_Check_Log::ANSWERED, 0.4321, 7.0129, 12 );
		$this->assertSame(
			array(
				'outcome'   => 'answered',
				'sheet_ms'  => 432,
				'gemini_ms' => 7013,
				'timeout'   => 12,
			),
			$record
		);
	}

	public function test_timing_record_is_null_for_a_call_not_made(): void {
		$record = Submit_Check_Log::timing( Submit_Check_Log::SKIPPED, 0.2, null, 12 );
		$this->assertNull( $record['gemini_ms'] );
		$this->assertSame( 'skipped_unknown_show', $record['outcome'] );
	}
}
