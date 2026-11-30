<?php
/**
 * Name: Rules Export
 * Description: The Search Rules export file: its shape, and reading one back.
 *
 * Pure. The file is { version, synonyms, dictionary }. Reading only checks
 * the shape; Search_Rules::normalize() and Dictionary::normalize() validate
 * the contents on save. Older exports have no dictionary, and bare synonyms
 * ({ two_way, one_way }) are accepted too, as the import always has.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rules_Export {

	const VERSION = 1;

	/**
	 * The file to download.
	 *
	 * @param array    $synonyms   Saved synonyms { two_way, one_way }.
	 * @param string[] $dictionary Saved dictionary.
	 * @return array{version: int, synonyms: array, dictionary: string[]}
	 */
	public static function export( array $synonyms, array $dictionary ): array {
		return array(
			'version'    => self::VERSION,
			'synonyms'   => $synonyms,
			'dictionary' => array_values( $dictionary ),
		);
	}

	/**
	 * Read a decoded file.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array{synonyms: array{two_way: array, one_way: array}, dictionary: array|null}|null Null when it isn't a rules file; dictionary null when the file has none.
	 */
	public static function parse( mixed $data ): ?array {
		if ( ! is_array( $data ) || array_is_list( $data ) ) {
			return null;
		}

		$synonyms = is_array( $data['synonyms'] ?? null ) ? $data['synonyms'] : $data;

		$two_way = $synonyms['two_way'] ?? null;
		$one_way = $synonyms['one_way'] ?? null;
		if ( ( null === $two_way && null === $one_way ) || ( null !== $two_way && ! is_array( $two_way ) ) || ( null !== $one_way && ! is_array( $one_way ) ) ) {
			return null;
		}

		$dictionary = null;
		if ( array_key_exists( 'dictionary', $data ) ) {
			if ( ! is_array( $data['dictionary'] ) || ! array_is_list( $data['dictionary'] ) ) {
				return null;
			}
			$dictionary = $data['dictionary'];
		}

		return array(
			'synonyms'   => array(
				'two_way' => $two_way ?? array(),
				'one_way' => $one_way ?? array(),
			),
			'dictionary' => $dictionary,
		);
	}
}
