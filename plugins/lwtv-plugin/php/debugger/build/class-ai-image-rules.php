<?php
/**
 * Which uploads the AI Images check lists, and what each row says.
 *
 * The data contract, as produced by Collect\Ai_Image_Collector:
 *
 *     array(
 *         'post_id'     => int,
 *         'signals'     => list<array{type: string, value: string}>,  // see Media\Build\Ai_Signals
 *         'answer'      => string,  // 'yes' | 'no' | 'unsure' | ''
 *         'answered_by' => string,  // display name
 *         'answered_on' => string,  // formatted date
 *         'attribution' => string,
 *     )
 *
 * An editor's "no" against the file's evidence is DISPUTED. Anything else
 * with evidence, or an editor's "yes" without it, is FLAGGED.
 *
 * @package LWTV
 */

namespace LWTV\Debugger\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Media\Build\Ai_Signals;

class Ai_Image_Rules {

	/**
	 * Evidence of AI, or an editor said it is AI.
	 */
	const FLAGGED = 'media-ai-flagged';

	/**
	 * Evidence of AI, but an editor said it is not.
	 */
	const DISPUTED = 'media-ai-disputed';

	/**
	 * Zero or one finding for one upload.
	 *
	 * @param  array $candidate Collected candidate data.
	 * @return array<int, array<string, mixed>>
	 */
	public static function evaluate( array $candidate ): array {
		$post_id = (int) ( $candidate['post_id'] ?? 0 );
		$signals = (array) ( $candidate['signals'] ?? array() );
		$answer  = (string) ( $candidate['answer'] ?? '' );

		if ( ! $post_id ) {
			return array();
		}

		if ( empty( $signals ) && 'yes' !== $answer ) {
			return array();
		}

		$disputed = ! empty( $signals ) && 'no' === $answer;
		$parts    = array( $disputed ? 'Editor said not AI' : 'Flagged as AI' );

		if ( ! empty( $signals ) ) {
			$parts[] = Ai_Signals::summary( $signals );
		}

		$attribution = trim( (string) ( $candidate['attribution'] ?? '' ) );
		$parts[]     = ( '' !== $attribution ) ? 'Source: ' . $attribution : 'No attribution';
		$parts[]     = self::who( $answer, (string) ( $candidate['answered_by'] ?? '' ), (string) ( $candidate['answered_on'] ?? '' ) );

		return array(
			Findings::make(
				$post_id,
				'attachment',
				$disputed ? self::DISPUTED : self::FLAGGED,
				implode( ' · ', $parts ),
				array( 'answer' => $answer )
			),
		);
	}

	/**
	 * Who answered what, and when: or that nobody has.
	 *
	 * @param  string $answer The editor's answer.
	 * @param  string $by     Their display name.
	 * @param  string $on     The date they answered.
	 * @return string
	 */
	private static function who( string $answer, string $by, string $on ): string {
		$said = array(
			'yes'    => 'said AI',
			'no'     => 'said not AI',
			'unsure' => "wasn't sure",
		);

		if ( ! isset( $said[ $answer ] ) ) {
			return 'Awaiting an answer';
		}

		return $by . ' ' . $said[ $answer ] . ' on ' . $on;
	}
}
