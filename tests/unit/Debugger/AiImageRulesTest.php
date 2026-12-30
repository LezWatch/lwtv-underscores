<?php
/**
 * Unit tests for the AI Images check: which uploads are flagged, which are
 * disputed, and what each row says.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Debugger;

use PHPUnit\Framework\TestCase;
use LWTV\Debugger\Build\Ai_Image_Rules;
use LWTV\Debugger\Build\Issue_Registry;

class AiImageRulesTest extends TestCase {

	/**
	 * A Netflix still the check found AI signals in, not yet answered.
	 *
	 * @param  array $over Keys to replace.
	 * @return array
	 */
	private function candidate( array $over ): array {
		return array_merge(
			array(
				'post_id'     => 42,
				'signals'     => array(
					array(
						'type'  => 'source_type',
						'value' => 'trainedAlgorithmicMedia',
					),
				),
				'answer'      => '',
				'answered_by' => 'Mika',
				'answered_on' => 'December 29, 2026',
				'attribution' => 'Netflix',
			),
			$over
		);
	}

	public function test_signals_unanswered_are_flagged_and_awaiting(): void {
		$f = Ai_Image_Rules::evaluate( $this->candidate( array() ) );
		$this->assertSame( 'media-ai-flagged', $f[0]['issue_type'] );
		$this->assertSame( 'attachment', $f[0]['post_type'] );
		$this->assertSame( 'Flagged as AI · AI source type: trainedAlgorithmicMedia · Source: Netflix · Awaiting an answer', $f[0]['message'] );
	}

	public function test_signals_and_editor_no_is_disputed_with_who_and_when(): void {
		$f = Ai_Image_Rules::evaluate( $this->candidate( array( 'answer' => 'no' ) ) );
		$this->assertSame( 'media-ai-disputed', $f[0]['issue_type'] );
		$this->assertSame( 'Editor said not AI · AI source type: trainedAlgorithmicMedia · Source: Netflix · Mika said not AI on December 29, 2026', $f[0]['message'] );
	}

	public function test_signals_and_editor_yes_is_flagged_with_who(): void {
		$this->assertSame( 'Flagged as AI · AI source type: trainedAlgorithmicMedia · Source: Netflix · Mika said AI on December 29, 2026', Ai_Image_Rules::evaluate( $this->candidate( array( 'answer' => 'yes' ) ) )[0]['message'] );
	}

	public function test_editor_yes_without_signals_is_flagged(): void {
		$f = Ai_Image_Rules::evaluate(
			$this->candidate(
				array(
					'signals'     => array(),
					'answer'      => 'yes',
					'attribution' => '',
				)
			)
		);
		$this->assertSame( 'Flagged as AI · No attribution · Mika said AI on December 29, 2026', $f[0]['message'] );
	}

	public function test_unsure_with_signals_says_so(): void {
		$this->assertStringEndsWith( "Mika wasn't sure on December 29, 2026", Ai_Image_Rules::evaluate( $this->candidate( array( 'answer' => 'unsure' ) ) )[0]['message'] );
	}

	public function test_no_signals_and_no_yes_is_silent(): void {
		foreach ( array( '', 'no', 'unsure' ) as $answer ) {
			$this->assertSame(
				array(),
				Ai_Image_Rules::evaluate(
					$this->candidate(
						array(
							'signals' => array(),
							'answer'  => $answer,
						)
					)
				)
			);
		}
	}

	public function test_missing_post_id_is_silent(): void {
		$this->assertSame( array(), Ai_Image_Rules::evaluate( $this->candidate( array( 'post_id' => 0 ) ) ) );
	}

	public function test_media_issues_are_registered_and_not_fixable(): void {
		$this->assertSame( 'media', Issue_Registry::level( 'media-ai-flagged' ) );
		$this->assertSame( 'media', Issue_Registry::level( 'media-ai-disputed' ) );
		$this->assertFalse( Issue_Registry::is_fixable( 'media-ai-disputed' ) );
	}
}
