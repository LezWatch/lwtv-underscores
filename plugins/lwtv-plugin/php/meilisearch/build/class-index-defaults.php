<?php
/**
 * Name: Index Defaults
 * Description: The default Meilisearch settings for each index type.
 *
 * Pure. These are the values the site ships with. for() always returns every editable key plus
 * displayedAttributes; a key a type never set gets Meilisearch's own default,
 * so sending it resets the server to what it already holds.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Index_Defaults {

	const TYPES = array( 'shows', 'characters', 'actors', 'content' );

	/**
	 * The keys an admin can change.
	 */
	const EDITABLE = array( 'searchableAttributes', 'rankingRules', 'filterableAttributes', 'sortableAttributes', 'stopWords' );

	/**
	 * Meilisearch's own ranking rules, in its order.
	 */
	const BUILT_IN_RULES = array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness' );

	/**
	 * Always filterable: every lookup by id needs it.
	 */
	const REQUIRED_FILTERABLE = array( 'id' );

	const SHOWS = array(
		'searchableAttributes' => array( 'name', 'qualifier', 'alt_names', 'characters', 'actors', 'years', 'nations' ),
		'displayedAttributes'  => array( '*' ),
		'rankingRules'         => array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness', 'worth_it_rank:desc', 'score:desc' ),
		'filterableAttributes' => array( 'id', 'worth_it', 'stations', 'nations' ),
		'sortableAttributes'   => array(),
		'stopWords'            => array( 'from', 'on', 'with' ),
	);

	const CHARACTERS = array(
		'searchableAttributes' => array( 'name', 'shows', 'actors' ),
		'displayedAttributes'  => array( '*' ),
		'rankingRules'         => array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness', 'role_rank:desc' ),
		'filterableAttributes' => array( 'role', 'id' ),
		'sortableAttributes'   => array(),
		'stopWords'            => array( 'from', 'on' ),
	);

	const ACTORS = array(
		'searchableAttributes' => array( 'name', 'other_names', 'characters', 'shows', 'years', 'bio' ),
		'displayedAttributes'  => array( 'id', 'name', 'characters', 'shows', 'years', 'bio', 'queer', 'character_count', 'url', 'thumb' ),
		'rankingRules'         => array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness', 'queer:desc', 'character_count:desc' ),
		'filterableAttributes' => array( 'id', 'queer' ),
		'sortableAttributes'   => array(),
		'stopWords'            => array( 'from', 'in', 'on' ),
	);

	const CONTENT = array(
		'searchableAttributes' => array( 'title', 'tags', 'excerpt', 'categories', 'body' ),
		'displayedAttributes'  => array( 'id', 'type', 'title', 'excerpt', 'categories', 'tags', 'date', 'url', 'thumb' ),
		'rankingRules'         => array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness', 'type_rank:desc', 'date:desc' ),
		'filterableAttributes' => array( 'id', 'type', 'categories' ),
		'sortableAttributes'   => array( 'date' ),
		'stopWords'            => array(),
	);

	/**
	 * The defaults of one index type.
	 *
	 * @param string $type shows, characters, actors or content.
	 * @return array<string, string[]> The five editable keys plus displayedAttributes.
	 * @throws \InvalidArgumentException For an unknown type.
	 */
	public static function for( string $type ): array {
		switch ( $type ) {
			case 'shows':
				return self::SHOWS;
			case 'characters':
				return self::CHARACTERS;
			case 'actors':
				return self::ACTORS;
			case 'content':
				return self::CONTENT;
		}

		throw new \InvalidArgumentException( 'Unknown index type.' );
	}
}
