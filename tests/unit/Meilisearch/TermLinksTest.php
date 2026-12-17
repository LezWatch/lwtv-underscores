<?php
/**
 * Unit tests for the search's fixed links (issue #863).
 *
 * A fixed link is a phrase that leads to a set page rather than a term
 * archive: "dead characters" to the Death statistics, "shows we love" to
 * We Love It. Term_Groups::links() holds them as uncounted, exact-only
 * Term_Match groups, one per results tab, ahead of the term groups.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Term_Groups;
use LWTV\Meilisearch\Build\Term_Match;

class TermLinksTest extends TestCase {

	/**
	 * The links plus a few real terms, as Term_Lookup builds them.
	 *
	 * @return array
	 */
	private static function lookup(): array {
		$terms  = array(
			'lez_tropes'          => array( array( 'Bury Your Queers', 'dead-queers' ) ),
			'lez_cliches'         => array( array( 'Dead Queers', 'dead' ) ),
			'lez_sexuality'       => array( array( 'Queer', 'queer' ) ),
			'lez_actor_sexuality' => array( array( 'Queer', 'queer' ) ),
			'lez_gender'          => array( array( 'Trans Woman', 'trans-woman' ) ),
		);
		$groups = array();
		foreach ( array_merge( Term_Groups::links(), Term_Groups::all() ) as $taxonomy => $group ) {
			$group['taxonomy'] = $taxonomy;
			$group['terms']    = $group['links'] ?? array();
			foreach ( $terms[ $taxonomy ] ?? array() as $t ) {
				$group['terms'][] = array(
					'name'  => $t[0],
					'slug'  => $t[1],
					'count' => 50,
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

	public function test_links_are_one_uncounted_exact_group_per_tab(): void {
		$links = Term_Groups::links();
		$this->assertSame( array( 'links_shows', 'links_characters', 'links_actors' ), array_keys( $links ) );
		foreach ( $links as $key => $group ) {
			$this->assertSame( substr( $key, 6 ), $group['tab'], $key );
			$this->assertFalse( $group['family'], $key );
			$this->assertFalse( $group['counted'], $key );
			$this->assertSame( 'stats', $group['icon'], $key );
			$this->assertSame( '', $group['stats'], $key );
			foreach ( $group['links'] as $link ) {
				$this->assertStringStartsWith( '/', $link['url'], $link['slug'] );
				$this->assertNotSame( '', $link['name'], $link['slug'] );
			}
		}
	}

	public function test_death_phrases_go_to_the_death_statistics(): void {
		foreach ( array( 'dead characters', 'Dead Characters', 'killed off', 'killed off characters', 'character deaths', 'death statistics' ) as $q ) {
			$this->assertSame( array( 'links_characters:death-statistics' ), self::find( $q ), $q );
		}
		$rows = Term_Match::find( 'dead characters', self::lookup() );
		$this->assertSame( '/statistics/death/', $rows[0]['url'] );
		$this->assertSame( 'Death statistics', $rows[0]['label'] );
		$this->assertSame( 0, $rows[0]['count'] );
	}

	public function test_role_words_go_to_the_character_roles_statistics(): void {
		// #874: role is character meta, not a taxonomy, so these words have
		// no term archive. Checked 2026-12-17: no searched term's name, slug
		// or alias holds regular, recurring or guest.
		foreach ( array( 'regular', 'regulars', 'Recurring', 'guest', 'guests', 'guest stars', 'regular characters', 'recurring characters', 'guest characters', 'main characters', 'character roles' ) as $q ) {
			$this->assertSame( array( 'links_characters:character-roles' ), self::find( $q ), $q );
		}
		$rows = Term_Match::find( 'recurring characters', self::lookup() );
		$this->assertSame( '/statistics/characters/roles/', $rows[0]['url'] );
		$this->assertSame( 'Character roles', $rows[0]['label'] );
		// Whole phrases only: neither half of a phrase finds the link.
		foreach ( array( 'characters', 'main', 'roles', 'recurring guest' ) as $q ) {
			$this->assertSame( array(), self::find( $q ), $q );
		}
	}

	public function test_best_shows_and_shows_we_love_go_to_we_love_it(): void {
		foreach ( array( 'shows we love', 'we love it', 'best shows', 'best lesbian shows', 'best queer shows' ) as $q ) {
			$this->assertSame( array( 'links_shows:shows-we-love' ), self::find( $q ), $q );
		}
		$this->assertSame( '/statistics/shows/we-love-it/', Term_Match::find( 'best shows', self::lookup() )[0]['url'] );
	}

	public function test_queer_and_trans_actors_go_to_the_actor_statistics(): void {
		foreach ( array( 'queer actors', 'trans actors', 'lgbtq actors' ) as $q ) {
			$this->assertSame( array( 'links_actors:actor-statistics' ), self::find( $q ), $q );
		}
		$this->assertSame( '/statistics/actors/', Term_Match::find( 'trans actors', self::lookup() )[0]['url'] );
	}

	public function test_links_match_whole_phrases_only_and_leave_terms_alone(): void {
		// No leading-word families, and slugs are the names: "best", "killed",
		// "actors" and "death" alone find no link.
		foreach ( array( 'best', 'killed', 'shows', 'actors', 'death', 'we love' ) as $q ) {
			$this->assertSame( array(), self::find( $q ), $q );
		}
		// Decided 2026-12-16: a bare "dead" stays with the cliché Dead Queers.
		$this->assertSame( array( 'lez_cliches:dead' ), self::find( 'dead' ) );
		// Term searches are unchanged.
		$this->assertSame( array( 'lez_sexuality:queer', 'lez_actor_sexuality:queer' ), self::find( 'queer' ) );
		$this->assertSame( array( 'lez_tropes:dead-queers' ), self::find( 'bury your queers' ) );
	}

	public function test_a_link_searched_on_another_tab_falls_back_to_it(): void {
		$this->assertSame( array( 'links_characters:death-statistics' ), self::find( 'dead characters', 'shows' ) );
		$this->assertSame( array( 'links_actors:actor-statistics' ), self::find( 'trans actors', 'actors' ) );
	}

	public function test_actor_pronouns_are_never_a_search_group(): void {
		// Decided 2026-12-16: lez_actor_pronouns stays out of search.
		$this->assertArrayNotHasKey( 'lez_actor_pronouns', Term_Groups::all() );
		$this->assertArrayNotHasKey( 'lez_actor_pronouns', Term_Groups::links() );
	}
}
