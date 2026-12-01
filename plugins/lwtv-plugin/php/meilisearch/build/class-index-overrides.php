<?php
/**
 * Name: Index Overrides
 * Description: Checks the per-index Meilisearch settings an admin submits.
 *
 * Pure. The browser holds a public search key and can send its own filter, so
 * a private field (actors other_names, content body) must never become
 * filterable, sortable or a tie-breaker: that would let anyone confirm a
 * hidden value. Bad values are refused, never repaired; any error means no
 * values.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Index_Overrides {

	/**
	 * A custom ranking rule: field:asc or field:desc.
	 */
	const TIE_BREAKER = '/^([A-Za-z0-9_]+):(asc|desc)$/';

	/**
	 * Settings that are sets: order means nothing, so they compare sorted.
	 */
	const SETS = array( 'filterableAttributes', 'sortableAttributes', 'stopWords' );

	/**
	 * English names for the CLI.
	 */
	const LABELS = array(
		'searchableAttributes' => 'searchable fields',
		'rankingRules'         => 'ranking',
		'filterableAttributes' => 'filterable fields',
		'sortableAttributes'   => 'sortable fields',
		'stopWords'            => 'stop words',
	);

	/**
	 * Check the settings from the page. Only the editable keys that are present
	 * are checked; unknown keys are ignored. Any error means no values.
	 *
	 * @param string   $type     Index type.
	 * @param mixed    $input    Raw input.
	 * @param string[] $fields   Every field the type's documents carry.
	 * @param array    $defaults The type's defaults. Not read yet; kept for later rules.
	 * @return array{values: array<string, string[]>, errors: array<string, string>}
	 * @throws \InvalidArgumentException For an unknown type.
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $defaults is part of the fixed signature, read by a later rule.
	public static function validate( string $type, mixed $input, array $fields, array $defaults ): array {
		$hidden = Index_Defaults::private_fields( $type );

		if ( ! is_array( $input ) || ( ! empty( $input ) && array_is_list( $input ) ) ) {
			return array(
				'values' => array(),
				'errors' => array( 'settings' => 'Send the index settings as an object.' ),
			);
		}

		$checkers = array(
			'searchableAttributes' => static fn( $raw ) => self::searchable( $raw, $fields ),
			'rankingRules'         => static fn( $raw ) => self::rules( $raw, $fields, $hidden ),
			'filterableAttributes' => static fn( $raw ) => self::filterable( $raw, $fields, $hidden ),
			'sortableAttributes'   => static fn( $raw ) => self::sortable( $raw, $fields, $hidden ),
			'stopWords'            => static fn( $raw ) => self::stop_words( $raw ),
		);
		$messages = array(
			'searchableAttributes' => 'Choose at least one field this index has, each once.',
			'rankingRules'         => 'Use each built-in rule or a public field:asc or field:desc tie-breaker at most once, with one tie-breaker per field.',
			'filterableAttributes' => 'Choose public fields this index has, each once, and keep id.',
			'sortableAttributes'   => 'Choose public fields this index has, each once.',
			'stopWords'            => sprintf( 'Use up to %d words, each up to %d characters.', Typo_Tolerance::WORDS_MAX, Typo_Tolerance::WORD_MAX ),
		);

		$values = array();
		$errors = array();
		foreach ( Index_Defaults::EDITABLE as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$checked = $checkers[ $key ]( $input[ $key ] );
			if ( null === $checked ) {
				$errors[ $key ] = $messages[ $key ];
			} else {
				$values[ $key ] = $checked;
			}
		}

		if ( ! empty( $errors ) ) {
			return array(
				'values' => array(),
				'errors' => $errors,
			);
		}

		return array(
			'values' => $values,
			'errors' => array(),
		);
	}

	/**
	 * A short hash of a value, so a stored override can tell whether the default
	 * it replaced has moved. Sets are sorted first; the rest keep their order.
	 *
	 * @param string   $key   Setting key.
	 * @param string[] $value Value.
	 * @return string
	 */
	public static function fingerprint( string $key, array $value ): string {
		if ( in_array( $key, self::SETS, true ) ) {
			sort( $value, SORT_STRING );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- pure class, no WordPress calls.
		return sha1( (string) json_encode( array_values( $value ) ) );
	}

	/**
	 * Whether two values of a setting mean the same thing.
	 *
	 * @param string   $key Setting key.
	 * @param string[] $a   One value.
	 * @param string[] $b   Another value.
	 * @return bool
	 */
	public static function same( string $key, array $a, array $b ): bool {
		return self::fingerprint( $key, $a ) === self::fingerprint( $key, $b );
	}

	/**
	 * The defaults with each override laid over them whole. Every default key
	 * stays, so every editable key is always sent and a reset really resets.
	 *
	 * @param array                $defaults  The type's defaults.
	 * @param array<string, array> $overrides Key to value, no base.
	 * @return array
	 */
	public static function merge( array $defaults, array $overrides ): array {
		foreach ( Index_Defaults::EDITABLE as $key ) {
			if ( array_key_exists( $key, $overrides ) ) {
				$defaults[ $key ] = $overrides[ $key ];
			}
		}

		return $defaults;
	}

	/**
	 * The editable keys whose value differs from the default, in EDITABLE order.
	 *
	 * @param array                $defaults  The type's defaults.
	 * @param array<string, array> $overrides Key to value.
	 * @return string[]
	 */
	public static function customised( array $defaults, array $overrides ): array {
		$keys = array();
		foreach ( Index_Defaults::EDITABLE as $key ) {
			if ( array_key_exists( $key, $overrides ) && ! self::same( $key, $defaults[ $key ] ?? array(), $overrides[ $key ] ) ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * The stored keys whose default has changed since the admin set them, or that
	 * never recorded which default they replaced. A value that now equals the
	 * default isn't stale: customised() drops it too. The override still applies.
	 *
	 * @param array                $defaults The type's current defaults.
	 * @param array<string, array> $stored   Key to {value, base}.
	 * @return string[]
	 */
	public static function stale( array $defaults, array $stored ): array {
		$keys = array();
		foreach ( Index_Defaults::EDITABLE as $key ) {
			if ( ! isset( $stored[ $key ] ) ) {
				continue;
			}
			$value = $stored[ $key ]['value'] ?? null;
			if ( is_array( $value ) && self::same( $key, $defaults[ $key ] ?? array(), $value ) ) {
				continue;
			}
			$base = $stored[ $key ]['base'] ?? null;
			if ( ! is_string( $base ) || self::fingerprint( $key, $defaults[ $key ] ?? array() ) !== $base ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * Read the saved option. Each key is checked on its own with validate(), so
	 * one bad key is reported and skipped while the rest still apply. A missing
	 * or non-string base is kept as '' (always stale), not treated as invalid.
	 *
	 * @param string   $type     Index type.
	 * @param mixed    $stored   The saved indexes[ type ] value.
	 * @param string[] $fields   Every field the type's documents carry.
	 * @param array    $defaults The type's defaults.
	 * @return array{overrides: array<string, string[]>, stored: array<string, array{value: string[], base: string}>, invalid: string[]}
	 */
	public static function effective( string $type, mixed $stored, array $fields, array $defaults ): array {
		$out = array(
			'overrides' => array(),
			'stored'    => array(),
			'invalid'   => array(),
		);
		if ( ! is_array( $stored ) ) {
			return $out;
		}

		foreach ( Index_Defaults::EDITABLE as $key ) {
			if ( ! array_key_exists( $key, $stored ) ) {
				continue;
			}
			$entry = $stored[ $key ];
			if ( ! is_array( $entry ) || ! isset( $entry['value'] ) || ! is_array( $entry['value'] ) || ! array_is_list( $entry['value'] ) ) {
				$out['invalid'][] = $key;
				continue;
			}

			$checked = self::validate( $type, array( $key => $entry['value'] ), $fields, $defaults );
			if ( ! empty( $checked['errors'] ) || ! isset( $checked['values'][ $key ] ) ) {
				$out['invalid'][] = $key;
				continue;
			}

			$out['overrides'][ $key ] = $checked['values'][ $key ];
			$out['stored'][ $key ]    = array(
				'value' => $checked['values'][ $key ],
				'base'  => is_string( $entry['base'] ?? null ) ? $entry['base'] : '',
			);
		}

		return $out;
	}

	/**
	 * What to save: validated values that differ from the default, each stamped
	 * with the fingerprint of the default it replaces. Does not validate.
	 *
	 * A value that means the same as the one already stored keeps its entry and
	 * its base, so a stale flag lasts until "Keep mine" or a reset.
	 *
	 * @param array                $defaults The type's defaults.
	 * @param array<string, array> $values   Validated values.
	 * @param array<string, array> $previous Key to {value, base} already stored (valid ones).
	 * @return array<string, array{value: string[], base: string}>
	 */
	public static function to_store( array $defaults, array $values, array $previous = array() ): array {
		$store = array();
		foreach ( self::customised( $defaults, $values ) as $key ) {
			$old = $previous[ $key ] ?? null;
			if ( is_array( $old ) && is_array( $old['value'] ?? null ) && self::same( $key, $old['value'], $values[ $key ] ) ) {
				$store[ $key ] = $old;
				continue;
			}
			$store[ $key ] = array(
				'value' => $values[ $key ],
				'base'  => self::fingerprint( $key, $defaults[ $key ] ?? array() ),
			);
		}

		return $store;
	}

	/**
	 * A non-empty list of known fields, private ones allowed, order kept.
	 *
	 * @param mixed    $raw    Raw list.
	 * @param string[] $fields Document fields.
	 * @return string[]|null
	 */
	private static function searchable( mixed $raw, array $fields ): ?array {
		$list = self::field_list( $raw, $fields, array() );

		return ( null === $list || empty( $list ) ) ? null : $list;
	}

	/**
	 * A non-empty list of built-in rules and public tie-breakers.
	 *
	 * @param mixed    $raw     Raw list.
	 * @param string[] $fields  Document fields.
	 * @param string[] $hidden Hidden (private) fields.
	 * @return string[]|null
	 */
	private static function rules( mixed $raw, array $fields, array $hidden ): ?array {
		if ( ! is_array( $raw ) || empty( $raw ) || ! array_is_list( $raw ) ) {
			return null;
		}

		$seen   = array();
		$used   = array();
		$public = array_diff( $fields, $hidden );
		foreach ( $raw as $rule ) {
			if ( ! is_string( $rule ) || isset( $seen[ $rule ] ) ) {
				return null;
			}
			$seen[ $rule ] = true;

			if ( in_array( $rule, Index_Defaults::BUILT_IN_RULES, true ) ) {
				continue;
			}

			// $ also matches before a trailing newline, so the match has to be the whole string.
			if ( 1 !== preg_match( self::TIE_BREAKER, $rule, $m ) || $m[1] . ':' . $m[2] !== $rule ) {
				return null;
			}
			if ( ! in_array( $m[1], $public, true ) || isset( $used[ $m[1] ] ) ) {
				return null;
			}
			$used[ $m[1] ] = true;
		}

		return $raw;
	}

	/**
	 * Public known fields, no duplicates, and id is always there.
	 *
	 * @param mixed    $raw     Raw list.
	 * @param string[] $fields  Document fields.
	 * @param string[] $hidden Hidden (private) fields.
	 * @return string[]|null
	 */
	private static function filterable( mixed $raw, array $fields, array $hidden ): ?array {
		$list = self::field_list( $raw, $fields, $hidden );
		if ( null === $list || array_diff( Index_Defaults::REQUIRED_FILTERABLE, $list ) ) {
			return null;
		}

		return $list;
	}

	/**
	 * Public known fields, no duplicates. Empty is fine.
	 *
	 * @param mixed    $raw     Raw list.
	 * @param string[] $fields  Document fields.
	 * @param string[] $hidden Hidden (private) fields.
	 * @return string[]|null
	 */
	private static function sortable( mixed $raw, array $fields, array $hidden ): ?array {
		return self::field_list( $raw, $fields, $hidden );
	}

	/**
	 * Normalised stop words, de-duplicated and within the limits. Empty is fine.
	 *
	 * @param mixed $raw Raw list.
	 * @return string[]|null
	 */
	private static function stop_words( mixed $raw ): ?array {
		if ( ! is_array( $raw ) || ! array_is_list( $raw ) ) {
			return null;
		}

		$words = array();
		foreach ( $raw as $w ) {
			if ( ! is_string( $w ) ) {
				return null;
			}
			$w = Search_Rules::word( $w );
			if ( '' === $w ) {
				continue;
			}
			if ( mb_strlen( $w, 'UTF-8' ) > Typo_Tolerance::WORD_MAX ) {
				return null;
			}
			$words[ $w ] = true;
		}

		return count( $words ) > Typo_Tolerance::WORDS_MAX ? null : array_map( 'strval', array_keys( $words ) );
	}

	/**
	 * A list of strings that are all known fields, none of them excluded, no repeats.
	 *
	 * @param mixed    $raw     Raw list.
	 * @param string[] $fields  Document fields.
	 * @param string[] $exclude Fields not allowed here.
	 * @return string[]|null
	 */
	private static function field_list( mixed $raw, array $fields, array $exclude ): ?array {
		if ( ! is_array( $raw ) || ! array_is_list( $raw ) ) {
			return null;
		}

		$allowed = array_diff( $fields, $exclude );
		foreach ( $raw as $name ) {
			if ( ! is_string( $name ) || ! in_array( $name, $allowed, true ) ) {
				return null;
			}
		}

		return count( array_unique( $raw ) ) === count( $raw ) ? $raw : null;
	}
}
