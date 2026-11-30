<?php
/**
 * Name: Rules Export
 * Description: The Search Rules export file: its shape, and reading one back.
 *
 * Pure. The file is { version, synonyms }. Reading only checks the shape;
 * Search_Rules::normalize() validates the contents on save. Bare synonyms
 * ({ two_way, one_way }) are accepted too, as the import always has.
 *
 * Files exported before the dictionary moved to Search → Settings are
 * { version, synonyms, dictionary }. Their synonyms import as usual; the
 * dictionary isn't imported, and `ignored` says how many terms it had so
 * the page can say so.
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
	 * @param array $synonyms Saved synonyms { two_way, one_way }.
	 * @return array{version: int, synonyms: array}
	 */
	public static function export( array $synonyms ): array {
		return array(
			'version'  => self::VERSION,
			'synonyms' => $synonyms,
		);
	}

	/**
	 * Read a decoded file.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array{synonyms: array{two_way: array, one_way: array}, ignored: array<string, int>}|null Null when it isn't a rules file; ignored maps a part the file had but Rules doesn't import to its entry count.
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

		// Only a dictionary that held terms is worth mentioning.
		$ignored    = array();
		$dictionary = $data['dictionary'] ?? null;
		if ( is_array( $dictionary ) && array_is_list( $dictionary ) && ! empty( $dictionary ) ) {
			$ignored['dictionary'] = count( $dictionary );
		}

		return array(
			'synonyms' => array(
				'two_way' => $two_way ?? array(),
				'one_way' => $one_way ?? array(),
			),
			'ignored'  => $ignored,
		);
	}
}
