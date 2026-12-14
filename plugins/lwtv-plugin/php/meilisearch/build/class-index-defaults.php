<?php
/**
 * Name: Index Defaults
 * Description: The default Meilisearch settings for each index type.
 *
 * Pure. These are the values the site ships with. Each type's constant carries
 * all five editable keys, with an empty list where the type has none
 * (Meilisearch's own default), so a reset always reaches the server.
 *
 * fixed() holds the settings the site needs that no admin can change, kept
 * apart from the defaults so the Index settings tab never sees them.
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
		'searchableAttributes' => array( 'name', 'qualifier', 'alt_names', 'characters', 'actors', 'years', 'nations', 'stations' ),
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

	/**
	 * Settings an index always gets, outside the editable defaults.
	 *
	 * The archive keyword facets ask for up to Facet_Search::LIMIT hits, and
	 * Meilisearch never returns more than `pagination.maxTotalHits`.
	 *
	 * @param string $type shows, characters, actors or content.
	 * @return array<string, array<string, int>> Empty when the type has none.
	 * @throws \InvalidArgumentException For an unknown type.
	 */
	public static function fixed( string $type ): array {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			throw new \InvalidArgumentException( 'Unknown index type.' );
		}

		if ( ! in_array( $type, Facet_Search::TYPES, true ) ) {
			return array();
		}

		return array( 'pagination' => array( 'maxTotalHits' => Facet_Search::LIMIT ) );
	}

	/**
	 * Every field a type's documents carry, in document order.
	 *
	 * @param string $type shows, characters, actors or content.
	 * @return string[]
	 * @throws \InvalidArgumentException For an unknown type.
	 */
	public static function fields( string $type ): array {
		switch ( $type ) {
			case 'shows':
				return Show_Document::FIELDS;
			case 'characters':
				return Character_Document::FIELDS;
			case 'actors':
				return Actor_Document::FIELDS;
			case 'content':
				return Content_Document::FIELDS;
		}

		throw new \InvalidArgumentException( 'Unknown index type.' );
	}

	/**
	 * The fields of a type that are searchable but never displayed, filterable, sortable or a tie-breaker.
	 *
	 * @param string $type shows, characters, actors or content.
	 * @return string[]
	 * @throws \InvalidArgumentException For an unknown type.
	 */
	public static function private_fields( string $type ): array {
		switch ( $type ) {
			case 'shows':
				return Show_Document::PRIVATE;
			case 'characters':
				return Character_Document::PRIVATE;
			case 'actors':
				return Actor_Document::PRIVATE;
			case 'content':
				return Content_Document::PRIVATE;
		}

		throw new \InvalidArgumentException( 'Unknown index type.' );
	}
}
