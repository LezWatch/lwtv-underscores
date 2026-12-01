<?php
/**
 * Unit tests for the per-index override checker.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Index_Defaults;
use LWTV\Meilisearch\Build\Index_Overrides;
use LWTV\Meilisearch\Build\Typo_Tolerance;

class IndexOverridesTest extends TestCase {

	/**
	 * Run validate() against a type's real document fields.
	 *
	 * @param string $type  Index type.
	 * @param mixed  $input Raw input.
	 * @return array
	 */
	private function check( string $type, mixed $input ): array {
		return Index_Overrides::validate( $type, $input, Index_Defaults::fields( $type ), Index_Defaults::for( $type ) );
	}

	public function test_accepts_the_defaults(): void {
		foreach ( Index_Defaults::TYPES as $type ) {
			$input = array_intersect_key( Index_Defaults::for( $type ), array_flip( Index_Defaults::EDITABLE ) );
			$out   = $this->check( $type, $input );

			$this->assertSame( array(), $out['errors'], $type );
			$this->assertSame( $input, $out['values'], $type );
		}
	}

	public function test_refuses_unknown_searchable_field(): void {
		$out = $this->check( 'shows', array( 'searchableAttributes' => array( 'name', 'nope' ) ) );

		$this->assertArrayHasKey( 'searchableAttributes', $out['errors'] );
		$this->assertSame( array(), $out['values'] );
	}

	public function test_field_names_are_exact_case(): void {
		$out = $this->check( 'actors', array( 'searchableAttributes' => array( 'Other_Names' ) ) );

		$this->assertArrayHasKey( 'searchableAttributes', $out['errors'] );
	}

	public function test_refuses_empty_searchable(): void {
		$out = $this->check( 'shows', array( 'searchableAttributes' => array() ) );

		$this->assertArrayHasKey( 'searchableAttributes', $out['errors'] );
	}

	public function test_refuses_duplicate_searchable(): void {
		$out = $this->check( 'shows', array( 'searchableAttributes' => array( 'name', 'name' ) ) );

		$this->assertArrayHasKey( 'searchableAttributes', $out['errors'] );
	}

	public function test_refuses_non_list_searchable(): void {
		$out = $this->check( 'shows', array( 'searchableAttributes' => array( 'a' => 'name' ) ) );
		$this->assertArrayHasKey( 'searchableAttributes', $out['errors'] );

		$out = $this->check( 'shows', array( 'searchableAttributes' => array( 'name', 5 ) ) );
		$this->assertArrayHasKey( 'searchableAttributes', $out['errors'] );
	}

	public function test_allows_private_field_searchable_and_keeps_order(): void {
		$out = $this->check( 'actors', array( 'searchableAttributes' => array( 'other_names', 'name' ) ) );

		$this->assertSame( array(), $out['errors'] );
		$this->assertSame( array( 'searchableAttributes' => array( 'other_names', 'name' ) ), $out['values'] );
	}

	public function test_refuses_unknown_built_in(): void {
		// "attribute" was renamed to attributeRank in Meilisearch v1.x.
		$out = $this->check( 'shows', array( 'rankingRules' => array( 'words', 'attribute' ) ) );

		$this->assertArrayHasKey( 'rankingRules', $out['errors'] );
	}

	public function test_refuses_empty_rules(): void {
		$out = $this->check( 'shows', array( 'rankingRules' => array() ) );

		$this->assertArrayHasKey( 'rankingRules', $out['errors'] );
	}

	public function test_refuses_duplicate_rule(): void {
		$out = $this->check( 'shows', array( 'rankingRules' => array( 'words', 'typo', 'words' ) ) );
		$this->assertArrayHasKey( 'rankingRules', $out['errors'] );

		$out = $this->check( 'shows', array( 'rankingRules' => array( 'score:desc', 'score:desc' ) ) );
		$this->assertArrayHasKey( 'rankingRules', $out['errors'] );
	}

	/**
	 * @return array
	 */
	public static function malformed_tie_breakers(): array {
		return array(
			'upper-case direction' => array( 'score:DESC' ),
			'no direction'         => array( 'score' ),
			'no field'             => array( ':desc' ),
			'extra part'           => array( 'score:desc:x' ),
			'leading space'        => array( ' score:desc' ),
			'trailing space'       => array( 'score:desc ' ),
			'trailing newline'     => array( "score:desc\n" ),
			'wrong-case field'     => array( 'Score:desc' ),
			'wrong-case private'   => array( 'Other_Names:desc' ),
			'unknown field'        => array( 'nope:desc' ),
			'bad direction'        => array( 'score:up' ),
			'empty string'         => array( '' ),
			'not a string'         => array( 5 ),
			'null'                 => array( null ),
		);
	}

	#[DataProvider( 'malformed_tie_breakers' )]
	public function test_refuses_malformed_tie_breakers( mixed $rule ): void {
		$out = $this->check( 'shows', array( 'rankingRules' => array( 'words', $rule ) ) );

		$this->assertArrayHasKey( 'rankingRules', $out['errors'] );
		$this->assertSame( array(), $out['values'] );
	}

	public function test_refuses_two_tie_breakers_on_one_field(): void {
		$out = $this->check( 'shows', array( 'rankingRules' => array( 'words', 'score:desc', 'score:asc' ) ) );

		$this->assertArrayHasKey( 'rankingRules', $out['errors'] );
	}

	public function test_refuses_wrong_case_private_tie_breaker(): void {
		$out = $this->check( 'actors', array( 'rankingRules' => array( 'words', 'Other_Names:desc' ) ) );

		$this->assertArrayHasKey( 'rankingRules', $out['errors'] );
		$this->assertSame( array(), $out['values'] );
	}

	public function test_refuses_private_tie_breaker(): void {
		foreach ( array( array( 'actors', 'other_names:desc' ), array( 'content', 'body:asc' ) ) as $row ) {
			$out = $this->check( $row[0], array( 'rankingRules' => array( 'words', $row[1] ) ) );

			$this->assertArrayHasKey( 'rankingRules', $out['errors'], $row[1] );
			$this->assertSame( array(), $out['values'], $row[1] );
		}
	}

	public function test_refuses_private_filterable(): void {
		foreach ( array( array( 'actors', 'other_names' ), array( 'content', 'body' ) ) as $row ) {
			$out = $this->check( $row[0], array( 'filterableAttributes' => array( 'id', $row[1] ) ) );

			$this->assertArrayHasKey( 'filterableAttributes', $out['errors'], $row[1] );
			$this->assertSame( array(), $out['values'], $row[1] );
		}
	}

	public function test_refuses_private_sortable(): void {
		foreach ( array( array( 'actors', 'other_names' ), array( 'content', 'body' ) ) as $row ) {
			$out = $this->check( $row[0], array( 'sortableAttributes' => array( $row[1] ) ) );

			$this->assertArrayHasKey( 'sortableAttributes', $out['errors'], $row[1] );
			$this->assertSame( array(), $out['values'], $row[1] );
		}
	}

	public function test_refuses_unknown_or_duplicate_filterable_and_sortable(): void {
		$out = $this->check( 'shows', array( 'filterableAttributes' => array( 'id', 'nope' ) ) );
		$this->assertArrayHasKey( 'filterableAttributes', $out['errors'] );

		$out = $this->check( 'shows', array( 'filterableAttributes' => array( 'id', 'id' ) ) );
		$this->assertArrayHasKey( 'filterableAttributes', $out['errors'] );

		$out = $this->check( 'shows', array( 'sortableAttributes' => array( 'score', 'score' ) ) );
		$this->assertArrayHasKey( 'sortableAttributes', $out['errors'] );

		$out = $this->check( 'shows', array( 'sortableAttributes' => array( 'nope' ) ) );
		$this->assertArrayHasKey( 'sortableAttributes', $out['errors'] );
	}

	public function test_refuses_filterable_without_id(): void {
		$out = $this->check( 'shows', array( 'filterableAttributes' => array( 'worth_it' ) ) );

		$this->assertArrayHasKey( 'filterableAttributes', $out['errors'] );
		$this->assertSame( array(), $out['values'] );

		$out = $this->check( 'shows', array( 'filterableAttributes' => array() ) );
		$this->assertArrayHasKey( 'filterableAttributes', $out['errors'] );
	}

	public function test_allows_empty_sortable_and_stop_words(): void {
		$out = $this->check(
			'shows',
			array(
				'sortableAttributes' => array(),
				'stopWords'          => array(),
			)
		);

		$this->assertSame( array(), $out['errors'] );
		$this->assertSame(
			array(
				'sortableAttributes' => array(),
				'stopWords'          => array(),
			),
			$out['values']
		);
	}

	public function test_normalises_stop_words(): void {
		$out = $this->check( 'shows', array( 'stopWords' => array( ' The ', 'the', '   ' ) ) );

		$this->assertSame( array(), $out['errors'] );
		$this->assertSame( array( 'stopWords' => array( 'the' ) ), $out['values'] );
	}

	public function test_refuses_too_many_or_too_long_stop_words(): void {
		$many = array_map( static fn( $i ) => 'w' . $i, range( 1, Typo_Tolerance::WORDS_MAX + 1 ) );
		$out  = $this->check( 'shows', array( 'stopWords' => $many ) );
		$this->assertArrayHasKey( 'stopWords', $out['errors'] );

		$out = $this->check( 'shows', array( 'stopWords' => array( str_repeat( 'a', Typo_Tolerance::WORD_MAX + 1 ) ) ) );
		$this->assertArrayHasKey( 'stopWords', $out['errors'] );

		$out = $this->check( 'shows', array( 'stopWords' => array( 'ok', 5 ) ) );
		$this->assertArrayHasKey( 'stopWords', $out['errors'] );

		$edge = array_map( static fn( $i ) => 'w' . $i, range( 1, Typo_Tolerance::WORDS_MAX ) );
		$out  = $this->check( 'shows', array( 'stopWords' => $edge ) );
		$this->assertSame( array(), $out['errors'] );
	}

	/**
	 * @return array
	 */
	public static function non_objects(): array {
		return array(
			'list'   => array( array( 'a', 'b' ) ),
			'string' => array( 'x' ),
			'int'    => array( 5 ),
			'null'   => array( null ),
			'bool'   => array( true ),
		);
	}

	#[DataProvider( 'non_objects' )]
	public function test_refuses_non_object_input( mixed $input ): void {
		$out = $this->check( 'shows', $input );

		$this->assertArrayHasKey( 'settings', $out['errors'] );
		$this->assertSame( array(), $out['values'] );
	}

	public function test_ignores_unknown_keys(): void {
		$out = $this->check(
			'shows',
			array(
				'stopWords'           => array( 'the' ),
				'displayedAttributes' => array( 'x' ),
				'junk'                => 1,
			)
		);

		$this->assertSame( array(), $out['errors'] );
		$this->assertSame( array( 'stopWords' => array( 'the' ) ), $out['values'] );
	}

	public function test_reports_every_bad_key_at_once(): void {
		$out = $this->check(
			'actors',
			array(
				'searchableAttributes' => array(),
				'rankingRules'         => array( 'other_names:desc' ),
				'filterableAttributes' => array( 'other_names' ),
				'sortableAttributes'   => array( 'other_names' ),
				'stopWords'            => 'the',
			)
		);

		$this->assertSame( array( 'searchableAttributes', 'rankingRules', 'filterableAttributes', 'sortableAttributes', 'stopWords' ), array_keys( $out['errors'] ) );
		$this->assertSame( array(), $out['values'] );
	}

	public function test_unknown_type_throws(): void {
		$this->expectException( \InvalidArgumentException::class );

		Index_Overrides::validate( 'nope', array(), array( 'id' ), array() );
	}

	/**
	 * A stored entry for a value, stamped against the type's current default.
	 *
	 * @param string   $type  Index type.
	 * @param string   $key   Setting key.
	 * @param string[] $value Value.
	 * @return array{value: string[], base: string}
	 */
	private function entry( string $type, string $key, array $value ): array {
		return array(
			'value' => $value,
			'base'  => Index_Overrides::fingerprint( $key, Index_Defaults::for( $type )[ $key ] ),
		);
	}

	public function test_merge_replaces_whole_key_and_keeps_the_rest(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$merged   = Index_Overrides::merge( $defaults, array( 'stopWords' => array( 'the' ) ) );

		$this->assertSame( array( 'the' ), $merged['stopWords'] );
		$this->assertSame( $defaults['searchableAttributes'], $merged['searchableAttributes'] );
		$this->assertSame( $defaults['displayedAttributes'], $merged['displayedAttributes'] );
		$this->assertSame( array_keys( $defaults ), array_keys( $merged ) );
	}

	public function test_merge_with_no_overrides_is_the_defaults(): void {
		foreach ( Index_Defaults::TYPES as $type ) {
			$defaults = Index_Defaults::for( $type );
			$this->assertSame( $defaults, Index_Overrides::merge( $defaults, array() ), $type );
		}
	}

	public function test_merge_ignores_non_editable_keys(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$merged   = Index_Overrides::merge( $defaults, array( 'displayedAttributes' => array( 'x' ) ) );

		$this->assertSame( $defaults, $merged );
	}

	public function test_reset_sends_empty_sortable(): void {
		$merged = Index_Overrides::merge( Index_Defaults::for( 'shows' ), array() );

		$this->assertArrayHasKey( 'sortableAttributes', $merged );
		$this->assertSame( array(), $merged['sortableAttributes'] );
	}

	public function test_customised_lists_changed_keys_in_order(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$out      = Index_Overrides::customised(
			$defaults,
			array(
				'stopWords'            => array( 'the' ),
				'searchableAttributes' => array_reverse( $defaults['searchableAttributes'] ),
				'rankingRules'         => $defaults['rankingRules'],
			)
		);

		$this->assertSame( array( 'searchableAttributes', 'stopWords' ), $out );
	}

	public function test_sets_compare_without_order(): void {
		$defaults = Index_Defaults::for( 'characters' );
		$swapped  = array_reverse( $defaults['filterableAttributes'] );

		$this->assertSame( array( 'role', 'id' ), $defaults['filterableAttributes'] );
		$this->assertSame( array( 'id', 'role' ), $swapped );
		$this->assertTrue( Index_Overrides::same( 'filterableAttributes', $defaults['filterableAttributes'], $swapped ) );
		$this->assertSame( array(), Index_Overrides::customised( $defaults, array( 'filterableAttributes' => $swapped ) ) );
		$this->assertSame( array(), Index_Overrides::to_store( $defaults, array( 'filterableAttributes' => $swapped ) ) );
	}

	public function test_ordered_keys_compare_with_order(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$swapped  = $defaults['searchableAttributes'];
		$first    = $swapped[0];

		$swapped[0] = $swapped[1];
		$swapped[1] = $first;

		$this->assertFalse( Index_Overrides::same( 'searchableAttributes', $defaults['searchableAttributes'], $swapped ) );
		$this->assertSame( array( 'searchableAttributes' ), Index_Overrides::customised( $defaults, array( 'searchableAttributes' => $swapped ) ) );
	}

	public function test_stale_unchanged_default(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$stored   = array( 'stopWords' => $this->entry( 'shows', 'stopWords', array( 'the' ) ) );

		$this->assertSame( array(), Index_Overrides::stale( $defaults, $stored ) );
	}

	public function test_stale_changed_default(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$stored   = array(
			'stopWords' => array(
				'value' => array( 'the' ),
				'base'  => Index_Overrides::fingerprint( 'stopWords', array( 'old' ) ),
			),
		);

		$this->assertSame( array( 'stopWords' ), Index_Overrides::stale( $defaults, $stored ) );
	}

	public function test_value_now_equal_to_the_default_is_not_stale(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$stored   = array(
			'stopWords' => array(
				'value' => array_reverse( $defaults['stopWords'] ),
				'base'  => Index_Overrides::fingerprint( 'stopWords', array( 'old' ) ),
			),
		);

		$this->assertSame( array(), Index_Overrides::stale( $defaults, $stored ) );
	}

	public function test_stale_missing_base(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$stored   = array( 'stopWords' => array( 'value' => array( 'the' ) ) );

		$this->assertSame( array( 'stopWords' ), Index_Overrides::stale( $defaults, $stored ) );
	}

	public function test_new_document_field_makes_searchable_stale(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$stored   = array( 'searchableAttributes' => $this->entry( 'shows', 'searchableAttributes', array( 'name' ) ) );

		$this->assertSame( array(), Index_Overrides::stale( $defaults, $stored ) );

		$defaults['searchableAttributes'][] = 'brand_new_field';

		$this->assertSame( array( 'searchableAttributes' ), Index_Overrides::stale( $defaults, $stored ) );
	}

	public function test_fingerprint_sorts_sets_only(): void {
		$this->assertSame(
			Index_Overrides::fingerprint( 'stopWords', array( 'b', 'a' ) ),
			Index_Overrides::fingerprint( 'stopWords', array( 'a', 'b' ) )
		);
		$this->assertNotSame(
			Index_Overrides::fingerprint( 'searchableAttributes', array( 'b', 'a' ) ),
			Index_Overrides::fingerprint( 'searchableAttributes', array( 'a', 'b' ) )
		);
	}

	public function test_effective_keeps_valid_overrides_and_stores(): void {
		$stored = array( 'stopWords' => $this->entry( 'shows', 'stopWords', array( 'the' ) ) );
		$out    = Index_Overrides::effective( 'shows', $stored, Index_Defaults::fields( 'shows' ), Index_Defaults::for( 'shows' ) );

		$this->assertSame( array( 'stopWords' => array( 'the' ) ), $out['overrides'] );
		$this->assertSame( $stored, $out['stored'] );
		$this->assertSame( array(), $out['invalid'] );
	}

	public function test_effective_drops_invalid_key_only(): void {
		$stored = array(
			'searchableAttributes' => $this->entry( 'shows', 'searchableAttributes', array( 'name', 'nope' ) ),
			'stopWords'            => $this->entry( 'shows', 'stopWords', array( 'the' ) ),
		);
		$out    = Index_Overrides::effective( 'shows', $stored, Index_Defaults::fields( 'shows' ), Index_Defaults::for( 'shows' ) );

		$this->assertSame( array( 'searchableAttributes' ), $out['invalid'] );
		$this->assertSame( array( 'stopWords' => array( 'the' ) ), $out['overrides'] );
		$this->assertSame( array( 'stopWords' ), array_keys( $out['stored'] ) );
	}

	public function test_effective_missing_base_is_valid_but_stale(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$stored   = array( 'stopWords' => array( 'value' => array( 'the' ) ) );
		$out      = Index_Overrides::effective( 'shows', $stored, Index_Defaults::fields( 'shows' ), $defaults );

		$this->assertSame( array(), $out['invalid'] );
		$this->assertSame( array( 'stopWords' => array( 'the' ) ), $out['overrides'] );
		$this->assertSame( array( 'stopWords' ), Index_Overrides::stale( $defaults, $out['stored'] ) );
	}

	/**
	 * @return array
	 */
	public static function garbage_stores(): array {
		return array(
			'null'           => array( null ),
			'string'         => array( 'x' ),
			'list'           => array( array( 1, 2 ) ),
			'bare string'    => array( array( 'stopWords' => 'the' ) ),
			'value not list' => array( array( 'stopWords' => array( 'value' => 'the' ) ) ),
		);
	}

	#[DataProvider( 'garbage_stores' )]
	public function test_effective_handles_garbage( mixed $stored ): void {
		$out = Index_Overrides::effective( 'shows', $stored, Index_Defaults::fields( 'shows' ), Index_Defaults::for( 'shows' ) );

		$this->assertSame( array(), $out['overrides'] );
		$this->assertSame( array(), $out['stored'] );
	}

	public function test_effective_treats_non_string_base_as_missing(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$stored   = array(
			'stopWords' => array(
				'value' => array( 'the' ),
				'base'  => 5,
			),
		);
		$out      = Index_Overrides::effective( 'shows', $stored, Index_Defaults::fields( 'shows' ), $defaults );

		$this->assertSame( array(), $out['invalid'] );
		$this->assertSame( array( 'stopWords' => array( 'the' ) ), $out['overrides'] );
		$this->assertSame( array( 'stopWords' ), Index_Overrides::stale( $defaults, $out['stored'] ) );
	}

	public function test_effective_ignores_unknown_stored_keys(): void {
		$stored = array( 'junk' => array( 'value' => array( 'x' ) ) );
		$out    = Index_Overrides::effective( 'shows', $stored, Index_Defaults::fields( 'shows' ), Index_Defaults::for( 'shows' ) );

		$this->assertSame( array(), $out['overrides'] );
		$this->assertSame( array(), $out['invalid'] );
	}

	public function test_to_store_keeps_old_base_when_value_unchanged(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$previous = array(
			'stopWords' => array(
				'value' => array( 'the', 'a' ),
				'base'  => 'old-base',
			),
		);

		$out = Index_Overrides::to_store( $defaults, array( 'stopWords' => array( 'a', 'the' ) ), $previous );

		$this->assertSame( $previous, $out );
	}

	public function test_to_store_restamps_base_when_value_changes(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$previous = array(
			'stopWords' => array(
				'value' => array( 'the' ),
				'base'  => 'old-base',
			),
		);

		$out = Index_Overrides::to_store( $defaults, array( 'stopWords' => array( 'the', 'an' ) ), $previous );

		$this->assertSame( array( 'the', 'an' ), $out['stopWords']['value'] );
		$this->assertSame( Index_Overrides::fingerprint( 'stopWords', $defaults['stopWords'] ), $out['stopWords']['base'] );
	}

	public function test_to_store_drops_value_set_back_to_default(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$previous = array(
			'stopWords' => array(
				'value' => array( 'the' ),
				'base'  => 'old-base',
			),
		);

		$this->assertSame( array(), Index_Overrides::to_store( $defaults, array( 'stopWords' => $defaults['stopWords'] ), $previous ) );
	}

	public function test_to_store_stamps_base(): void {
		$defaults = Index_Defaults::for( 'shows' );
		$out      = Index_Overrides::to_store(
			$defaults,
			array(
				'stopWords'    => array( 'the' ),
				'rankingRules' => $defaults['rankingRules'],
			)
		);

		$this->assertSame(
			array(
				'stopWords' => array(
					'value' => array( 'the' ),
					'base'  => Index_Overrides::fingerprint( 'stopWords', $defaults['stopWords'] ),
				),
			),
			$out
		);
	}
}
