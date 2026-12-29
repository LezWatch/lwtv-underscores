<?php
/**
 * Unit tests for what the upload pop-up shows and what it may save.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Media;

use PHPUnit\Framework\TestCase;
use LWTV\Media\Build\Ai_Prompt;

class AiPromptTest extends TestCase {

	/**
	 * An upload as the REST route reads it.
	 *
	 * @param  array $over Keys to replace.
	 * @return array
	 */
	private function upload( array $over ): array {
		return array_merge(
			array(
				'id'          => 100500,
				'title'       => 'Gemini_Generated_Image',
				'filename'    => 'Gemini_Generated_Image.jpg',
				'thumb'       => 'https://lwtv.local/wp-content/uploads/g-150x150.jpg',
				'signals'     => array(
					array(
						'type'  => 'source_type',
						'value' => 'trainedAlgorithmicMedia',
					),
				),
				'answer'      => '',
				'attribution' => '',
			),
			$over
		);
	}

	public function test_payload_carries_warning_from_signals(): void {
		$this->assertSame(
			array(
				'id'          => 100500,
				'title'       => 'Gemini_Generated_Image',
				'filename'    => 'Gemini_Generated_Image.jpg',
				'thumb'       => 'https://lwtv.local/wp-content/uploads/g-150x150.jpg',
				'warning'     => 'AI source type: trainedAlgorithmicMedia',
				'answer'      => '',
				'attribution' => '',
			),
			Ai_Prompt::payload( $this->upload( array() ) )
		);
	}

	public function test_payload_without_signals_has_empty_warning(): void {
		$this->assertSame( '', Ai_Prompt::payload( $this->upload( array( 'signals' => array() ) ) )['warning'] );
	}

	public function test_payload_normalizes_a_bad_stored_answer(): void {
		$this->assertSame( '', Ai_Prompt::payload( $this->upload( array( 'answer' => 'maybe' ) ) )['answer'] );
		$this->assertSame( 'no', Ai_Prompt::payload( $this->upload( array( 'answer' => 'no' ) ) )['answer'] );
	}

	public function test_errors_require_a_valid_answer(): void {
		$this->assertSame( array( 'answer' => 'Choose Yes, No or Not sure.' ), Ai_Prompt::errors( array() ) );
		$this->assertSame( array( 'answer' => 'Choose Yes, No or Not sure.' ), Ai_Prompt::errors( array( 'answer' => 'maybe' ) ) );
	}

	public function test_errors_accept_answer_without_attribution(): void {
		$this->assertSame( array(), Ai_Prompt::errors( array( 'answer' => 'unsure' ) ) );
		$this->assertSame(
			array(),
			Ai_Prompt::errors(
				array(
					'answer'      => 'yes',
					'attribution' => 'Netflix',
				)
			)
		);
	}

	public function test_errors_reject_non_string_attribution(): void {
		$this->assertSame(
			array( 'attribution' => 'Attribution must be text.' ),
			Ai_Prompt::errors(
				array(
					'answer'      => 'yes',
					'attribution' => array( 'Netflix' ),
				)
			)
		);
	}
}
