<?php
/**
 * Name: Submit Check Log
 * Description: Failure notes and the timing record for the submit-time duplicate check.
 *
 * The duplicate check makes Google calls while the submitter waits, each with
 * a short timeout. When one fails, the submission goes through as normal, so
 * a duplicate can slip past. The entry note built here says so, and the
 * timing record saved on every checked entry is what the timeout is tuned
 * from. No WordPress calls, so it is unit-testable.
 *
 * @package LWTV
 */

namespace LWTV\Plugins\Gravity_Forms\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Submit_Check_Log {

	/**
	 * Outcomes.
	 */
	const ANSWERED       = 'answered';
	const SKIPPED        = 'skipped_unknown_show';
	const GEMINI_TIMEOUT = 'gemini_timeout';
	const GEMINI_ERROR   = 'gemini_error';
	const SHEET_TIMEOUT  = 'sheet_timeout';
	const SHEET_ERROR    = 'sheet_error';

	/**
	 * Did a request fail because it ran out of time?
	 *
	 * WordPress reports a timeout as cURL error 28 ("Operation timed out",
	 * "Resolving timed out", "Connection timed out").
	 *
	 * @param string $error Error message.
	 * @return bool
	 */
	public static function is_timeout( string $error ): bool {
		return 1 === preg_match( '/\bcURL error 28\b|\btimed out\b/i', $error );
	}

	/**
	 * The outcome for a failed stage.
	 *
	 * @param string $stage 'sheet' or 'gemini'.
	 * @param string $error Error message.
	 * @return string One of the *_TIMEOUT or *_ERROR outcomes.
	 */
	public static function failure_outcome( string $stage, string $error ): string {
		$timeout = self::is_timeout( $error );
		if ( 'sheet' === $stage ) {
			return $timeout ? self::SHEET_TIMEOUT : self::SHEET_ERROR;
		}
		return $timeout ? self::GEMINI_TIMEOUT : self::GEMINI_ERROR;
	}

	/**
	 * Entry note for a check that could not finish, or '' when it did.
	 *
	 * @param string $outcome Outcome.
	 * @param string $error   Short error message.
	 * @param int    $timeout Seconds allowed per Google call.
	 * @return string
	 */
	public static function failure_note( string $outcome, string $error, int $timeout ): string {
		$seconds = $timeout . ( 1 === $timeout ? ' second' : ' seconds' );

		switch ( $outcome ) {
			case self::GEMINI_TIMEOUT:
				$what = 'Gemini timed out after ' . $seconds;
				break;
			case self::SHEET_TIMEOUT:
				$what = 'Reading the Content to Add sheet timed out after ' . $seconds;
				break;
			case self::GEMINI_ERROR:
				$what = 'Gemini failed (' . $error . ')';
				break;
			case self::SHEET_ERROR:
				$what = 'Reading the Content to Add sheet failed (' . $error . ')';
				break;
			default:
				return '';
		}

		return 'Duplicate check: ' . $what . ', so this submission was not checked for duplicates and was handled as normal. It may be a duplicate: check the sheet before adding it.';
	}

	/**
	 * The timing record saved on the entry.
	 *
	 * @param string     $outcome Outcome.
	 * @param float|null $sheet   Seconds the sheet read took, or null if it was not made.
	 * @param float|null $gemini  Seconds the Gemini call took, or null if it was not made.
	 * @param int        $timeout Seconds allowed per Google call.
	 * @return array{outcome:string, sheet_ms:int|null, gemini_ms:int|null, timeout:int}
	 */
	public static function timing( string $outcome, ?float $sheet, ?float $gemini, int $timeout ): array {
		return array(
			'outcome'   => $outcome,
			'sheet_ms'  => null === $sheet ? null : (int) round( $sheet * 1000 ),
			'gemini_ms' => null === $gemini ? null : (int) round( $gemini * 1000 ),
			'timeout'   => $timeout,
		);
	}
}
