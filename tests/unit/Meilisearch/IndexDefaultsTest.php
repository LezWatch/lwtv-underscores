<?php
/**
 * Unit tests for the index defaults, pinned to the 8.0.1 config JSON.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Index_Defaults;
use LWTV\Meilisearch\Build\Search_Rules;

class IndexDefaultsTest extends TestCase {

	/**
	 * The 8.0.1 JSON, key by key, for every key each file had.
	 *
	 * @return array
	 */
	public static function json_rows(): array {
		return array(
			'shows'      => array(
				'shows',
				array(
					'searchableAttributes' => array( 'name', 'qualifier', 'alt_names', 'characters', 'actors', 'years', 'nations', 'stations' ),
					'rankingRules'         => array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness', 'worth_it_rank:desc', 'score:desc' ),
					'filterableAttributes' => array( 'id', 'worth_it', 'stations', 'nations' ),
					'stopWords'            => array( 'from', 'on', 'with' ),
				),
			),
			'characters' => array(
				'characters',
				array(
					'searchableAttributes' => array( 'name', 'shows', 'actors' ),
					'rankingRules'         => array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness', 'role_rank:desc' ),
					'filterableAttributes' => array( 'role', 'id' ),
					'stopWords'            => array( 'from', 'on' ),
				),
			),
			'actors'     => array(
				'actors',
				array(
					'searchableAttributes' => array( 'name', 'other_names', 'characters', 'shows', 'years', 'bio' ),
					'displayedAttributes'  => array( 'id', 'name', 'characters', 'shows', 'years', 'bio', 'queer', 'character_count', 'url', 'thumb' ),
					'rankingRules'         => array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness', 'queer:desc', 'character_count:desc' ),
					'filterableAttributes' => array( 'id', 'queer' ),
					'stopWords'            => array( 'from', 'in', 'on' ),
				),
			),
			'content'    => array(
				'content',
				array(
					'searchableAttributes' => array( 'title', 'tags', 'excerpt', 'categories', 'body' ),
					'displayedAttributes'  => array( 'id', 'type', 'title', 'excerpt', 'categories', 'tags', 'date', 'url', 'thumb' ),
					'rankingRules'         => array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness', 'type_rank:desc', 'date:desc' ),
					'filterableAttributes' => array( 'id', 'type', 'categories' ),
					'sortableAttributes'   => array( 'date' ),
				),
			),
		);
	}

	/**
	 * @param string $type     Index type.
	 * @param array  $expected Key => value from the JSON.
	 */
	#[DataProvider( 'json_rows' )]
	public function test_matches_the_8_0_1_json( string $type, array $expected ): void {
		$got = Index_Defaults::for( $type );

		foreach ( $expected as $key => $value ) {
			$this->assertSame( $value, $got[ $key ], $type . ' ' . $key );
		}
	}

	/**
	 * Keys the JSON left out get Meilisearch's own default. Every editable key
	 * is always sent, so resetting a key really resets it on the server (a key
	 * left unsent would keep an admin's old value). The default equals what the
	 * server already holds, so status still matches.
	 */
	public function test_missing_keys_are_meilisearch_defaults(): void {
		$this->assertSame( array( '*' ), Index_Defaults::for( 'shows' )['displayedAttributes'] );
		$this->assertSame( array( '*' ), Index_Defaults::for( 'characters' )['displayedAttributes'] );
		$this->assertSame( array(), Index_Defaults::for( 'shows' )['sortableAttributes'] );
		$this->assertSame( array(), Index_Defaults::for( 'characters' )['sortableAttributes'] );
		$this->assertSame( array(), Index_Defaults::for( 'actors' )['sortableAttributes'] );
		$this->assertSame( array(), Index_Defaults::for( 'content' )['stopWords'] );
	}

	public function test_every_type_has_every_key(): void {
		$this->assertSame( array( 'shows', 'characters', 'actors', 'content' ), Index_Defaults::TYPES );
		$this->assertSame( array( 'searchableAttributes', 'rankingRules', 'filterableAttributes', 'sortableAttributes', 'stopWords' ), Index_Defaults::EDITABLE );
		$this->assertSame( array( 'words', 'typo', 'proximity', 'attributeRank', 'sort', 'wordPosition', 'exactness' ), Index_Defaults::BUILT_IN_RULES );
		$this->assertSame( array( 'id' ), Index_Defaults::REQUIRED_FILTERABLE );

		foreach ( Index_Defaults::TYPES as $type ) {
			$got = Index_Defaults::for( $type );
			foreach ( array_merge( Index_Defaults::EDITABLE, array( 'displayedAttributes' ) ) as $key ) {
				$this->assertArrayHasKey( $key, $got, $type . ' ' . $key );
				$this->assertIsArray( $got[ $key ] );
			}
			$this->assertContains( 'id', $got['filterableAttributes'], $type );
		}
	}

	/**
	 * The field a ranking rule names: built-ins have no colon and name none.
	 *
	 * @param string $rule A ranking rule.
	 * @return string The field, or '' for a built-in.
	 */
	private function rule_field( string $rule ): string {
		return false === strpos( $rule, ':' ) ? '' : explode( ':', $rule )[0];
	}

	public function test_defaults_only_name_known_fields(): void {
		foreach ( Index_Defaults::TYPES as $type ) {
			$got    = Index_Defaults::for( $type );
			$fields = Index_Defaults::fields( $type );

			foreach ( array( 'searchableAttributes', 'filterableAttributes', 'sortableAttributes' ) as $key ) {
				foreach ( $got[ $key ] as $field ) {
					$this->assertContains( $field, $fields, $type . ' ' . $key );
				}
			}
			foreach ( $got['rankingRules'] as $rule ) {
				$field = $this->rule_field( $rule );
				if ( '' !== $field ) {
					$this->assertContains( $field, $fields, $type . ' rule ' . $rule );
				}
			}
		}
	}

	public function test_defaults_never_expose_private_fields(): void {
		foreach ( Index_Defaults::TYPES as $type ) {
			$got     = Index_Defaults::for( $type );
			$private = Index_Defaults::private_fields( $type );

			foreach ( $private as $field ) {
				$this->assertNotContains( $field, $got['filterableAttributes'], $type );
				$this->assertNotContains( $field, $got['sortableAttributes'], $type );
				$this->assertNotContains( $field, $got['displayedAttributes'], $type );
				foreach ( $got['rankingRules'] as $rule ) {
					$this->assertNotSame( $field, $this->rule_field( $rule ), $type . ' ' . $rule );
				}
			}
			if ( in_array( '*', $got['displayedAttributes'], true ) ) {
				$this->assertSame( array(), $private, $type . ' shows everything, so it can have no private fields.' );
			}
		}
	}

	public function test_id_is_filterable(): void {
		foreach ( Index_Defaults::TYPES as $type ) {
			$this->assertContains( 'id', Index_Defaults::for( $type )['filterableAttributes'], $type );
			$this->assertContains( 'id', Index_Defaults::fields( $type ), $type );
		}
	}

	public function test_private_fields(): void {
		$this->assertSame( array(), Index_Defaults::private_fields( 'shows' ) );
		$this->assertSame( array(), Index_Defaults::private_fields( 'characters' ) );
		$this->assertSame( array( 'other_names' ), Index_Defaults::private_fields( 'actors' ) );
		$this->assertSame( array( 'body' ), Index_Defaults::private_fields( 'content' ) );
	}

	public function test_fields_and_private_fields_reject_unknown_type(): void {
		foreach ( array( 'fields', 'private_fields' ) as $method ) {
			try {
				Index_Defaults::$method( 'posts' );
				$this->fail( $method . ' accepted an unknown type.' );
			} catch ( \InvalidArgumentException $e ) {
				$this->assertSame( 'Unknown index type.', $e->getMessage() );
			}
		}
	}

	public function test_unknown_type_throws(): void {
		$this->expectException( \InvalidArgumentException::class );
		Index_Defaults::for( 'posts' );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function facet_types(): array {
		return array(
			'shows'      => array( 'shows' ),
			'characters' => array( 'characters' ),
			'actors'     => array( 'actors' ),
		);
	}

	#[DataProvider( 'facet_types' )]
	public function test_facet_indexes_allow_the_facet_limit( string $type ): void {
		$this->assertSame( array( 'pagination' => array( 'maxTotalHits' => 10000 ) ), Index_Defaults::fixed( $type ) );
	}

	public function test_content_has_no_fixed_settings(): void {
		$this->assertSame( array(), Index_Defaults::fixed( 'content' ) );
	}

	public function test_fixed_settings_are_never_editable(): void {
		foreach ( Index_Defaults::TYPES as $type ) {
			$this->assertSame( array(), array_intersect( array_keys( Index_Defaults::fixed( $type ) ), Index_Defaults::EDITABLE ), $type );
			$this->assertSame( array(), array_intersect_key( Index_Defaults::fixed( $type ), Index_Defaults::for( $type ) ), $type );
		}
	}

	public function test_fixed_rejects_unknown_type(): void {
		$this->expectException( \InvalidArgumentException::class );
		Index_Defaults::fixed( 'posts' );
	}

	public function test_starter_synonyms_match_the_8_0_1_json(): void {
		$this->assertSame(
			array(
				'two_way' => array(
					array( 'nonbinary', 'non-binary', 'non binary', 'enby' ),
					array( 'faq', 'frequently asked questions' ),
					array( 'kdrama', 'k-drama', 'korean drama', 'south korea' ),
					array( 'byg', 'bury your gays', 'dead lesbian syndrome' ),
				),
				'one_way' => array(
					array(
						'from' => 'tlw',
						'to'   => array( 'the l word' ),
					),
					array(
						'from' => 'oitnb',
						'to'   => array( 'orange is the new black' ),
					),
					array(
						'from' => 'pll',
						'to'   => array( 'pretty little liars' ),
					),
					array(
						'from' => 'svu',
						'to'   => array( 'law & order special victims unit' ),
					),
					array(
						'from' => 'ds9',
						'to'   => array( 'star trek deep space nine' ),
					),
					array(
						'from' => 'tng',
						'to'   => array( 'star trek the next generation' ),
					),
					array(
						'from' => 'snw',
						'to'   => array( 'star trek strange new worlds' ),
					),
					array(
						'from' => 'b99',
						'to'   => array( 'brooklyn nine-nine' ),
					),
					array(
						'from' => 'htgawm',
						'to'   => array( 'how to get away with murder' ),
					),
					array(
						'from' => 'ahs',
						'to'   => array( 'american horror story' ),
					),
					array(
						'from' => 'btvs',
						'to'   => array( 'buffy the vampire slayer' ),
					),
					array(
						'from' => 'the hundred',
						'to'   => array( 'the 100' ),
					),
				),
			),
			Search_Rules::STARTER
		);
	}

	public function test_starter_is_normalized_and_clean(): void {
		$stops = array();
		foreach ( Index_Defaults::TYPES as $type ) {
			$stops = array_merge( $stops, Index_Defaults::for( $type )['stopWords'] );
		}
		$this->assertContains( 'from', $stops );

		$starter = Search_Rules::STARTER;
		$out     = Search_Rules::normalize( $starter, array_unique( $stops ) );

		$this->assertSame( array(), $out['errors'] );
		$this->assertSame( array(), $out['warnings'] );
		$this->assertCount( 4, $out['synonyms']['two_way'] );
		$this->assertCount( 12, $out['synonyms']['one_way'] );
		$this->assertSame( $starter, $out['synonyms'], 'The starter list is stored already normalized.' );
		// kdrama finds Korean shows through their nation (shows searches nations).
		$this->assertContains( array( 'kdrama', 'k-drama', 'korean drama', 'south korea' ), $out['synonyms']['two_way'] );
	}

	public function test_private_fields_are_document_fields(): void {
		foreach ( Index_Defaults::TYPES as $type ) {
			$this->assertSame( array(), array_diff( Index_Defaults::private_fields( $type ), Index_Defaults::fields( $type ) ), $type );
		}
	}
}
