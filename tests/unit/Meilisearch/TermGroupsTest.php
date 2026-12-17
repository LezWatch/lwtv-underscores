<?php
/**
 * Unit tests for the search term groups (issues #847, #862, #863).
 *
 * Term_Groups is the config Term_Lookup reads: which taxonomies the search
 * matches, in which order, with which settings. These run the real config
 * through Term_Match with the site's own term names, so a change to a
 * group's settings shows up here, not only on the live site.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Term_Groups;
use LWTV\Meilisearch\Build\Term_Match;

class TermGroupsTest extends TestCase {

	/**
	 * Real names and slugs from the site (December 2026), a few per taxonomy.
	 *
	 * @return array<string, array<int, array{0: string, 1: string, 2?: string[]}>>
	 */
	private static function site_terms(): array {
		return array(
			'lez_stations'        => array( array( 'BBC One', 'bbc-one' ), array( 'BBC Two', 'bbc-two' ), array( 'Netflix', 'netflix' ) ),
			'lez_tropes'          => array( array( 'Bury Your Queers', 'dead-queers', array( 'Bury Your Gays' ) ), array( 'Queer for Ratings', 'queer-for-ratings' ), array( 'Happy Ending', 'happy-ending' ), array( 'None!', 'none' ) ),
			'lez_genres'          => array( array( 'Sci-Fi', 'sci-fi' ), array( 'Soap Opera', 'soap-opera' ), array( 'Crime', 'crime' ), array( 'Legal', 'legal' ), array( 'Utopian/Dystopian', 'utopia-dystopia' ), array( "Children's", 'children' ) ),
			'lez_intersections'   => array( array( 'Disabilities', 'disabilities', array( 'disabled' ) ), array( 'Diverse Cast', 'diverse-cast' ), array( 'Gender Presentation', 'gender' ), array( 'Interracial Relationships', 'interracial' ), array( 'Neurodivergence / Neuroatypical', 'neurodivergence' ), array( 'PoC-Centric', 'poc-centric' ), array( 'Religion', 'religion' ), array( 'Senior Representation', 'senior-representation' ), array( 'Immigrants', 'immigrants' ) ),
			'lez_formats'         => array( array( 'TV Show', 'tv-show' ), array( 'Web Series', 'web-series' ), array( 'Mini-Series', 'mini-series' ), array( 'TV Movie', 'movie' ) ),
			'lez_gender'          => array( array( 'Non-Binary', 'non-binary' ), array( 'Trans Woman', 'trans-woman' ) ),
			'lez_sexuality'       => array( array( 'Queer', 'queer' ), array( 'Bisexual', 'bisexual' ), array( 'Unknown', 'unknown' ) ),
			'lez_romantic'        => array( array( 'Aromantic', 'aromantic' ) ),
			'lez_cliches'         => array( array( 'Crime Solver (LEO, Military, PI, Hero, etc)', 'leo' ), array( 'Legal Eagle', 'lawyer' ), array( 'Dead Queers', 'dead' ), array( 'Queer IRL', 'queer-irl' ), array( 'Gender Swapped', 'gender-swapped' ), array( 'Just A Phase', 'phase' ), array( 'Just One of the Guys', 'just-one-of-the-guys' ), array( 'Non-Human', 'non-human' ), array( 'None', 'none' ) ),
			'lez_actor_gender'    => array( array( 'Non-Binary', 'non-binary' ) ),
			'lez_actor_sexuality' => array( array( 'Queer', 'queer' ), array( 'Bisexual', 'bisexual' ) ),
			'lez_actor_romantic'  => array( array( 'Aromantic', 'aromantic' ) ),
		);
	}

	private static function lookup(): array {
		$terms  = self::site_terms();
		$groups = array();
		foreach ( Term_Groups::all() as $taxonomy => $group ) {
			$group['taxonomy'] = $taxonomy;
			$group['terms']    = array();
			foreach ( $terms[ $taxonomy ] ?? array() as $i => $t ) {
				$group['terms'][] = array(
					'name'    => $t[0],
					'slug'    => $t[1],
					'count'   => 100 - $i,
					'aliases' => $t[2] ?? array(),
				);
			}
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

	public function test_groups_follow_the_results_tabs(): void {
		$this->assertSame(
			array( 'lez_stations', 'lez_tropes', 'lez_genres', 'lez_formats', 'lez_intersections', 'lez_triggers', 'lez_gender', 'lez_sexuality', 'lez_romantic', 'lez_cliches', 'lez_actor_gender', 'lez_actor_sexuality', 'lez_actor_romantic' ),
			array_keys( Term_Groups::all() )
		);
		$tabs = array_column( Term_Groups::all(), 'tab' );
		$this->assertSame( array( 'shows', 'shows', 'shows', 'shows', 'shows', 'shows', 'characters', 'characters', 'characters', 'characters', 'actors', 'actors', 'actors' ), $tabs );
	}

	public function test_every_group_has_an_icon_label_and_statistics_path(): void {
		foreach ( Term_Groups::all() as $taxonomy => $group ) {
			$this->assertNotSame( '', (string) ( $group['icon'] ?? '' ), $taxonomy );
			$this->assertStringContainsString( '%s', (string) $group['label'], $taxonomy );
			$this->assertArrayHasKey( 'stats', $group, $taxonomy );
		}
	}

	public function test_labels_read_like_each_archive_title(): void {
		$label = static fn( string $q ) => Term_Match::find( $q, self::lookup() )[0]['label'];
		$this->assertSame( 'Shows on Netflix', $label( 'netflix' ) );
		$this->assertSame( 'Bury Your Queers shows', $label( 'bury your gays' ) );
		$this->assertSame( 'Sci-Fi shows', $label( 'sci fi' ) );
		$this->assertSame( "Children's shows", $label( 'childrens' ) );
		$this->assertSame( 'Web Series', $label( 'web series' ) );
		$this->assertSame( 'Legal Eagle characters', $label( 'lawyer' ) );
		$this->assertSame( 'Shows with positive representation of Disabilities', $label( 'disabilities' ) );
		$this->assertSame( 'Shows with positive representation of Religion', $label( 'religion' ) );
	}

	public function test_statistics_paths(): void {
		$all = Term_Groups::all();
		$this->assertSame( '/statistics/shows/genres/', $all['lez_genres']['stats'] );
		$this->assertSame( '/statistics/shows/formats/', $all['lez_formats']['stats'] );
		$this->assertSame( '/statistics/characters/cliches/', $all['lez_cliches']['stats'] );
		$this->assertSame( '/statistics/shows/intersectionality/', $all['lez_intersections']['stats'] );
	}

	public function test_genres_and_formats_match_name_slug_and_leading_word(): void {
		$this->assertSame( array( 'lez_genres:sci-fi' ), self::find( 'scifi' ) );
		$this->assertSame( array( 'lez_genres:sci-fi' ), self::find( 'sci' ) );
		$this->assertSame( array( 'lez_genres:soap-opera' ), self::find( 'soap' ) );
		$this->assertSame( array( 'lez_genres:utopia-dystopia' ), self::find( 'utopian' ) );
		$this->assertSame( array( 'lez_formats:web-series' ), self::find( 'web' ) );
		$this->assertSame( array( 'lez_formats:mini-series' ), self::find( 'miniseries' ) );
		$this->assertSame( array( 'lez_formats:movie' ), self::find( 'movie' ) );
		$this->assertSame( array(), self::find( 'tv' ) );
	}

	public function test_cliches_match_slug_name_and_leading_word(): void {
		$this->assertSame( array( 'lez_cliches:lawyer' ), self::find( 'lawyer' ) );
		$this->assertSame( array( 'lez_cliches:leo' ), self::find( 'crime solver' ) );
		$this->assertSame( array( 'lez_cliches:dead' ), self::find( 'dead' ) );
	}

	public function test_cliche_stopwords_keep_identity_and_generic_words_clear(): void {
		$this->assertSame( array( 'lez_sexuality:queer', 'lez_actor_sexuality:queer' ), self::find( 'queer' ) );
		$this->assertSame( array(), self::find( 'just' ) );
		$this->assertSame( array( 'lez_intersections:gender' ), self::find( 'gender' ) );
		$this->assertNotContains( 'lez_cliches:non-human', self::find( 'non' ) );
		$this->assertSame( array( 'lez_cliches:queer-irl' ), self::find( 'queer irl' ) );
	}

	public function test_placeholders_are_left_out(): void {
		$this->assertSame( array(), self::find( 'none' ) );
		$this->assertSame( array(), self::find( 'unknown' ) );
	}

	public function test_tropes_stay_exact_only(): void {
		$this->assertSame( array( 'lez_tropes:dead-queers' ), self::find( 'bury your gays' ) );
		$this->assertSame( array(), self::find( 'happy' ) );
	}

	public function test_a_genre_and_a_cliche_sharing_a_word_show_shows_first(): void {
		$this->assertSame( array( 'lez_genres:crime', 'lez_cliches:leo' ), self::find( 'crime' ) );
		$this->assertSame( array( 'lez_genres:legal', 'lez_cliches:lawyer' ), self::find( 'legal' ) );
		$this->assertSame( array( 'lez_cliches:leo' ), self::find( 'crime', 'characters' ) );
	}

	public function test_the_total_cap_is_unchanged(): void {
		$this->assertSame( Term_Match::LIMIT, self::lookup()['limit'] );
		$this->assertSame( 6, Term_Match::LIMIT );
	}

	public function test_intersections_match_name_slug_alias_and_leading_word(): void {
		$this->assertSame( array( 'lez_intersections:disabilities' ), self::find( 'Disabilities' ) );
		$this->assertSame( array( 'lez_intersections:poc-centric' ), self::find( 'PoC-Centric' ) );
		$this->assertSame( array( 'lez_intersections:poc-centric' ), self::find( 'poc' ) );
		$this->assertSame( array( 'lez_intersections:interracial' ), self::find( 'interracial' ) );
		$this->assertSame( array( 'lez_intersections:neurodivergence' ), self::find( 'neurodivergence' ) );
		$this->assertSame( array( 'lez_intersections:senior-representation' ), self::find( 'senior' ) );
		$this->assertSame( array( 'lez_intersections:diverse-cast' ), self::find( 'diverse cast' ) );
		$this->assertSame( array( 'lez_intersections:disabilities' ), self::find( 'disabled' ) );
	}

	public function test_intersections_match_whole_words_only(): void {
		foreach ( array( 'cast', 'centric', 'representation', 'relationships', 'neuroatypical', 'religio' ) as $q ) {
			$this->assertSame( array(), self::find( $q ), $q );
		}
	}

	public function test_intersections_sit_after_formats_on_the_shows_tab(): void {
		$keys = array_keys( Term_Groups::all() );
		$this->assertSame( array_search( 'lez_formats', $keys, true ) + 1, array_search( 'lez_intersections', $keys, true ) );
		$all = Term_Groups::all();
		$this->assertSame( 'shows', $all['lez_intersections']['tab'] );
		$this->assertSame( 'intersection', $all['lez_intersections']['icon'] );
	}
}
