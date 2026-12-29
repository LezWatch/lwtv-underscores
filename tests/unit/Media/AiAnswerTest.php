<?php
/**
 * Unit tests for the editor's "is this AI?" answer.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Media;

use PHPUnit\Framework\TestCase;
use LWTV\Media\Build\Ai_Answer;

class AiAnswerTest extends TestCase {

	public function test_normalize_accepts_only_known_answers(): void {
		$this->assertSame( 'yes', Ai_Answer::normalize( 'yes' ) );
		$this->assertSame( 'unsure', Ai_Answer::normalize( ' unsure ' ) );
		$this->assertSame( '', Ai_Answer::normalize( 'YES please' ) );
		$this->assertSame( '', Ai_Answer::normalize( array( 'yes' ) ) );
	}

	public function test_changed_answer_is_recorded(): void {
		$this->assertTrue( Ai_Answer::should_record( '', 'no' ) );
		$this->assertTrue( Ai_Answer::should_record( 'yes', 'no' ) );
	}

	public function test_unchanged_answer_is_not_recorded(): void {
		// A second editor re-saving alt text must not become the one who answered.
		$this->assertFalse( Ai_Answer::should_record( 'no', 'no' ) );
	}

	public function test_invalid_submission_is_not_recorded(): void {
		$this->assertFalse( Ai_Answer::should_record( 'yes', '' ) );
		$this->assertFalse( Ai_Answer::should_record( 'yes', 'maybe' ) );
	}
}
