<?php
/**
 * Name: AI Answer
 * Description: The editor's answer to "Is this image AI-generated?".
 *
 * Pure. Kept apart from the signals because the two are separate facts: the
 * file's evidence is never overwritten by an answer, and the reverse.
 *
 * @package LWTV
 */

namespace LWTV\Media\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ai_Answer {

	/**
	 * Every answer an editor can give.
	 */
	const ANSWERS = array( 'yes', 'no', 'unsure' );

	/**
	 * A submitted value as an answer: '' for anything that isn't one.
	 *
	 * @param  mixed $raw Submitted value.
	 * @return string
	 */
	public static function normalize( $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}

		$raw = trim( $raw );

		return in_array( $raw, self::ANSWERS, true ) ? $raw : '';
	}

	/**
	 * Should this submission be saved, with its editor and time?
	 *
	 * Only a real change counts, so re-saving an attachment for its alt text
	 * leaves whoever answered on record.
	 *
	 * @param  string $stored    The answer already saved.
	 * @param  string $submitted The value just submitted.
	 * @return bool
	 */
	public static function should_record( string $stored, string $submitted ): bool {
		$submitted = self::normalize( $submitted );

		return '' !== $submitted && $submitted !== $stored;
	}
}
