<?php
/**
 * Name: Dictionary
 * Description: The Search Rules dictionary: terms Meilisearch keeps whole.
 *
 * Pure. Meilisearch's `dictionary` setting stops the tokenizer splitting a
 * term at its spaces or punctuation ("9-1-1", "J. R. R."). A term of only
 * letters and digits is one word already, so it gets a warning: it saves,
 * but changes nothing. Messages are English: build/ stays WordPress-free.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dictionary {

	/**
	 * Most terms. Every change reprocesses every index, so the list stays short.
	 */
	const MAX_TERMS = 100;

	/**
	 * Longest term, in characters.
	 */
	const MAX_LENGTH = 64;

	const ONE_WORD = "Already searched as one word, so the dictionary won't change it.";

	/**
	 * Clean and validate a raw list.
	 *
	 * Rows in errors and warnings are positions in the returned terms; -1 is
	 * the whole list. With errors, terms is still the cleaned list (so rows
	 * can be shown), but it must not be saved.
	 *
	 * @param mixed $raw Expected: a list of strings.
	 * @return array{terms: string[], errors: array<int, array{row: int, message: string}>, warnings: array<int, array{row: int, message: string}>}
	 */
	public static function normalize( mixed $raw ): array {
		$terms = array();
		$seen  = array();

		foreach ( is_array( $raw ) ? $raw : array() as $entry ) {
			if ( ! is_string( $entry ) ) {
				continue;
			}
			$term = preg_replace( '/\s+/u', ' ', $entry );
			if ( null === $term ) {
				continue; // Not valid UTF-8.
			}
			$term = trim( $term );
			$key  = mb_strtolower( $term, 'UTF-8' );
			if ( '' === $term || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$terms[]      = $term;
		}

		$errors   = array();
		$warnings = array();

		if ( count( $terms ) > self::MAX_TERMS ) {
			$errors[] = self::message( -1, sprintf( 'The dictionary can hold %d terms; this list has %d.', self::MAX_TERMS, count( $terms ) ) );
		}

		foreach ( $terms as $row => $term ) {
			if ( mb_strlen( $term, 'UTF-8' ) > self::MAX_LENGTH ) {
				$errors[] = self::message( $row, sprintf( 'Terms can be %d characters at most.', self::MAX_LENGTH ) );
			} elseif ( preg_match( '/^[\p{L}\p{N}]+$/u', $term ) ) {
				$warnings[] = self::message( $row, self::ONE_WORD );
			}
		}

		return array(
			'terms'    => $terms,
			'errors'   => $errors,
			'warnings' => $warnings,
		);
	}

	/**
	 * Whether two lists hold the same terms. Meilisearch returns its sets
	 * sorted, so order doesn't count; nor does case.
	 *
	 * @param array $a One list.
	 * @param array $b The other.
	 * @return bool
	 */
	public static function same( array $a, array $b ): bool {
		return self::key( $a ) === self::key( $b );
	}

	/**
	 * A list as sorted, lower-cased, unique strings.
	 *
	 * @param array $terms Terms.
	 * @return string[]
	 */
	private static function key( array $terms ): array {
		$out = array_values( array_unique( array_map( fn( $t ) => mb_strtolower( (string) $t, 'UTF-8' ), array_filter( $terms, 'is_scalar' ) ) ) );
		sort( $out, SORT_STRING );

		return $out;
	}

	/**
	 * One message.
	 *
	 * @param int    $row     Row, or -1 for the list.
	 * @param string $message Message.
	 * @return array{row: int, message: string}
	 */
	private static function message( int $row, string $message ): array {
		return array(
			'row'     => $row,
			'message' => $message,
		);
	}
}
