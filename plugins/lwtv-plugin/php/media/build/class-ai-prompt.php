<?php
/**
 * Name: AI Prompt
 * Description: What the after-upload pop-up shows, and whether a submitted
 * answer may be saved.
 *
 * Pure. Media\Ai_Prompt_Rest reads the attachment and hands the values here.
 *
 * @package LWTV
 */

namespace LWTV\Media\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ai_Prompt {

	/**
	 * The pop-up's data for one upload.
	 *
	 * @param  array $in id, title, filename, thumb, signals, answer, attribution.
	 * @return array{id: int, title: string, filename: string, thumb: string, warning: string, answer: string, attribution: string}
	 */
	public static function payload( array $in ): array {
		$signals = is_array( $in['signals'] ?? null ) ? array_values( array_filter( $in['signals'], 'is_array' ) ) : array();

		return array(
			'id'          => (int) ( $in['id'] ?? 0 ),
			'title'       => (string) ( $in['title'] ?? '' ),
			'filename'    => (string) ( $in['filename'] ?? '' ),
			'thumb'       => (string) ( $in['thumb'] ?? '' ),
			'warning'     => Ai_Signals::summary( $signals ),
			'answer'      => Ai_Answer::normalize( $in['answer'] ?? '' ),
			'attribution' => (string) ( $in['attribution'] ?? '' ),
		);
	}

	/**
	 * Field errors for a submitted body: empty when it may be saved.
	 *
	 * @param  array $body Decoded JSON body.
	 * @return array<string, string>
	 */
	public static function errors( array $body ): array {
		$errors = array();

		if ( '' === Ai_Answer::normalize( $body['answer'] ?? '' ) ) {
			$errors['answer'] = __( 'Choose Yes, No or Not sure.', 'lwtv-underscores' );
		}

		if ( array_key_exists( 'attribution', $body ) && ! is_string( $body['attribution'] ) ) {
			$errors['attribution'] = __( 'Attribution must be text.', 'lwtv-underscores' );
		}

		return $errors;
	}
}
