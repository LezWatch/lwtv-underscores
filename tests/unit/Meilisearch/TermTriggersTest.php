<?php
/**
 * Unit tests for trigger warnings in search (issue #863).
 *
 * The lez_triggers terms are levels (High, Medium, Low), not topics, so a
 * level matches only as a phrase ("high trigger warning"), never alone:
 * "high" or "low" by itself means High School or Low Winter Sun. The
 * general phrases ("trigger warnings", "content warnings", "safe shows")
 * are a fixed link to the triggers statistics until the explanation page
 * (#875) exists. Decided 2026-12-16 (Mika).
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Term_Groups;
use LWTV\Meilisearch\Build\Term_Match;

class TermTriggersTest extends TestCase {

	/**
	 * The real config with the live trigger levels and a few other terms.
	 *
	 * @return array
	 */
	private static function lookup(): array {
		$terms  = array(
			'lez_triggers' => array( array( 'High', 'high', 49 ), array( 'Medium', 'medium', 52 ), array( 'Low', 'low', 88 ) ),
			'lez_genres'   => array( array( 'Drama', 'drama', 900 ) ),
			'lez_cliches'  => array( array( 'Dead Queers', 'dead', 300 ) ),
		);
		$groups = array();
		foreach ( array_merge( Term_Groups::links(), Term_Groups::all() ) as $taxonomy => $group ) {
			$group['taxonomy'] = $taxonomy;
			$group['terms']    = $group['links'] ?? array();
			foreach ( $terms[ $taxonomy ] ?? array() as $t ) {
				$group['terms'][] = array(
					'name'  => $t[0],
					'slug'  => $t[1],
					'count' => $t[2],
				);
			}
			unset( $group['links'] );
			$groups[] = $group;
		}
		return Term_Match::lookup( $groups );
	}

	private static function find( string $q, ?string $tab = null ): array {
		return array_map(
			static fn( $row ) => $row['taxonomy'] . ':' . $row['slug'],
			Term_Match::find( $q, self::lookup(), null, $tab )
		);
	}

	public function test_triggers_are_a_shows_group_after_intersections(): void {
		$all  = Term_Groups::all();
		$keys = array_keys( $all );
		$this->assertSame( array_search( 'lez_intersections', $keys, true ) + 1, array_search( 'lez_triggers', $keys, true ) );
		$this->assertSame( 'shows', $all['lez_triggers']['tab'] );
		$this->assertSame( 'trigger', $all['lez_triggers']['icon'] );
		$this->assertFalse( $all['lez_triggers']['family'] );
		$this->assertSame( '/statistics/shows/triggers/', $all['lez_triggers']['stats'] );
	}

	public function test_a_level_matches_as_a_phrase(): void {
		foreach ( array( 'high trigger warning', 'High Trigger Warnings', 'high triggers', 'high content warning', 'high content warnings', 'high-trigger-warning' ) as $q ) {
			$this->assertSame( array( 'lez_triggers:high' ), self::find( $q ), $q );
		}
		$this->assertSame( array( 'lez_triggers:medium' ), self::find( 'medium trigger warnings' ) );
		$this->assertSame( array( 'lez_triggers:low' ), self::find( 'low content warning' ) );
		$this->assertSame( 'Shows with High trigger warnings', Term_Match::find( 'high triggers', self::lookup() )[0]['label'] );
	}

	public function test_a_bare_level_finds_nothing(): void {
		foreach ( array( 'high', 'High', 'medium', 'low', 'Low' ) as $q ) {
			$this->assertSame( array(), self::find( $q ), $q );
		}
	}

	public function test_general_phrases_go_to_the_triggers_statistics(): void {
		foreach ( array( 'trigger warning', 'Trigger Warnings', 'content warning', 'content warnings', 'triggers', 'safe shows' ) as $q ) {
			$this->assertSame( array( 'links_shows:trigger-warnings' ), self::find( $q ), $q );
		}
		$row = Term_Match::find( 'trigger warnings', self::lookup() )[0];
		$this->assertSame( '/statistics/shows/triggers/', $row['url'] );
		$this->assertSame( 'Trigger warnings', $row['label'] );
		$this->assertSame( 0, $row['count'] );
	}

	public function test_a_trigger_link_shows_on_any_tab(): void {
		$this->assertSame( array( 'links_shows:trigger-warnings' ), self::find( 'content warnings', 'characters' ) );
	}

	public function test_other_searches_are_unchanged(): void {
		$this->assertSame( array( 'lez_genres:drama' ), self::find( 'drama' ) );
		$this->assertSame( array( 'lez_cliches:dead' ), self::find( 'dead' ) );
		$this->assertSame( array(), self::find( 'warning' ) );
	}
}
