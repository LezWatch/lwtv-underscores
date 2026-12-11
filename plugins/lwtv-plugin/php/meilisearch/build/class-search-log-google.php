<?php
/**
 * Name: Search Log Google
 * Description: The Google search a failed-search worklist row links to, worded
 * for the scope the term failed in: a show, a character or an actor, or just
 * the term for All and Content.
 *
 * Pure: no WordPress, no I/O.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Google {

	/**
	 * Google's search page.
	 */
	const BASE = 'https://www.google.com/search?q=';

	/**
	 * Words added after the quoted term, per specific scope. All and Content
	 * add nothing: they could be anything.
	 */
	const SCOPE_WORDS = array(
		'shows'      => 'tv show',
		'characters' => 'character',
		'actors'     => 'actor',
	);

	/**
	 * The query: the term as one quoted phrase, plus the words of the first
	 * specific scope it failed in.
	 *
	 * @param string   $term   Term.
	 * @param string[] $scopes Scopes it failed in, most searched first.
	 * @return string
	 */
	public static function query( string $term, array $scopes ): string {
		// Any quote mark would end the phrase early, so it goes.
		$phrase = (string) preg_replace( '/["\x{201C}\x{201D}\x{201E}\x{00AB}\x{00BB}]+/u', ' ', $term );
		$phrase = trim( (string) preg_replace( '/\s+/u', ' ', $phrase ) );
		$query  = '"' . $phrase . '"';

		foreach ( $scopes as $scope ) {
			if ( is_string( $scope ) && isset( self::SCOPE_WORDS[ $scope ] ) ) {
				return $query . ' ' . self::SCOPE_WORDS[ $scope ];
			}
		}

		return $query;
	}

	/**
	 * The Google search URL for query().
	 *
	 * @param string   $term   Term.
	 * @param string[] $scopes Scopes it failed in, most searched first.
	 * @return string
	 */
	public static function url( string $term, array $scopes ): string {
		return self::BASE . rawurlencode( self::query( $term, $scopes ) );
	}
}
