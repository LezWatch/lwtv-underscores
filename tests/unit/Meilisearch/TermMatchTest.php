<?php
/**
 * Unit tests for the term matcher (issues #847, #862, #863).
 *
 * Term_Match is the station matcher generalised to any number of
 * taxonomies. StationMatchTest still guards the station behaviour through
 * the Station_Match facade; these cover what's new: several groups, their
 * order, per-group and total caps, the tab filter and the label. The trope
 * tests (#863) use their own fixture, so the station and identity ones
 * above them run unchanged.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Term_Match;

class TermMatchTest extends TestCase {

	private static function term( string $name, string $slug, int $count, array $aliases = array() ): array {
		return array(
			'name'    => $name,
			'slug'    => $slug,
			'count'   => $count,
			'aliases' => $aliases,
			'url'     => '/x/' . $slug . '/',
			'stats'   => '/statistics/x/',
		);
	}

	/**
	 * Stations, then character identities, then actor identities: the order
	 * Term_Lookup uses.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function sample(): array {
		return array(
			array(
				'taxonomy' => 'lez_stations',
				'tab'      => 'shows',
				'icon'     => 'station',
				'label'    => 'Shows on %s',
				'terms'    => array(
					self::term( 'BBC One', 'bbc-one', 64, array( 'BBC1' ) ),
					self::term( 'BBC Two', 'bbc-two', 26 ),
					self::term( 'BBC Three', 'bbc-three', 17 ),
					self::term( 'BBC Four', 'bbc-four', 2 ),
					self::term( 'Bi Network', 'bi-network', 1 ),
				),
			),
			array(
				'taxonomy' => 'lez_gender',
				'tab'      => 'characters',
				'icon'     => 'characters',
				'label'    => '%s characters',
				'terms'    => array(
					self::term( 'Cisgender', 'cisgender', 5000 ),
					self::term( 'Non-Binary', 'non-binary', 212, array( 'nonbinary', 'enby', 'NB' ) ),
					self::term( 'Non-Binary Transgender', 'non-binary-transgender', 9 ),
					self::term( 'Trans Woman', 'trans-woman', 150 ),
					self::term( 'Trans Man', 'trans-man', 40 ),
					self::term( 'Transgender', 'transgender', 20, array( 'trans' ) ),
				),
			),
			array(
				'taxonomy' => 'lez_sexuality',
				'tab'      => 'characters',
				'icon'     => 'characters',
				'label'    => '%s characters',
				'terms'    => array(
					self::term( 'Bisexual', 'bisexual', 1800, array( 'bi' ) ),
					self::term( 'Asexual', 'asexual', 60, array( 'ace' ) ),
				),
			),
			array(
				'taxonomy' => 'lez_actor_gender',
				'tab'      => 'actors',
				'icon'     => 'actors',
				'label'    => '%s actors',
				'terms'    => array(
					self::term( 'Non-Binary', 'non-binary', 80, array( 'enby' ) ),
					self::term( 'Trans Woman', 'trans-woman', 70 ),
					self::term( 'Trans Man', 'trans-man', 30 ),
				),
			),
			array(
				'taxonomy' => 'lez_actor_sexuality',
				'tab'      => 'actors',
				'icon'     => 'actors',
				'label'    => '%s actors',
				'terms'    => array(
					self::term( 'Bisexual', 'bisexual', 900, array( 'bi' ) ),
				),
			),
		);
	}

	private static function find( string $q, ?string $tab = null, int $limit = Term_Match::LIMIT ): array {
		$lookup = Term_Match::lookup( self::sample(), null, $limit );
		return array_map(
			static fn( $row ) => $row['taxonomy'] . ':' . $row['slug'],
			Term_Match::find( $q, $lookup, null, $tab )
		);
	}

	public function test_identity_name_slug_and_alias_all_match(): void {
		// The exact term first, then the longer name it leads ("Non-Binary Transgender").
		$want = array( 'lez_gender:non-binary', 'lez_gender:non-binary-transgender', 'lez_actor_gender:non-binary' );
		$this->assertSame( $want, self::find( 'Non-Binary' ) );
		$this->assertSame( $want, self::find( 'non binary' ) );
		$this->assertSame( $want, self::find( 'nonbinary' ) );
		$this->assertSame( array( 'lez_gender:non-binary', 'lez_actor_gender:non-binary' ), self::find( 'enby' ) );
	}

	public function test_two_letter_aliases_match_exactly(): void {
		$this->assertSame( array( 'lez_sexuality:bisexual', 'lez_actor_sexuality:bisexual' ), self::find( 'bi' ) );
		$this->assertSame( array( 'lez_gender:non-binary' ), self::find( 'NB' ) );
	}

	public function test_two_letter_words_are_never_a_family(): void {
		// "Bi Network" starts with the word "bi", but that's too short for a family.
		$this->assertNotContains( 'lez_stations:bi-network', self::find( 'bi' ) );
	}

	public function test_an_exact_alias_comes_before_the_family(): void {
		$this->assertSame(
			array( 'lez_gender:transgender', 'lez_gender:trans-woman', 'lez_gender:trans-man', 'lez_actor_gender:trans-woman', 'lez_actor_gender:trans-man' ),
			self::find( 'trans' )
		);
	}

	public function test_family_is_whole_leading_words_only(): void {
		// "Non-Binary Transgender" doesn't start with "trans"; "Cisgender" isn't "cis gender".
		$this->assertNotContains( 'lez_gender:non-binary-transgender', self::find( 'trans' ) );
		$this->assertSame( array(), self::find( 'gender' ) );
	}

	public function test_groups_keep_their_order_and_never_hide_each_other(): void {
		// Stations first, then characters, then actors.
		$this->assertSame( array( 'lez_stations:bbc-one', 'lez_stations:bbc-two', 'lez_stations:bbc-three' ), self::find( 'BBC' ) );
		$this->assertSame(
			array( 'lez_gender:non-binary', 'lez_gender:non-binary-transgender', 'lez_actor_gender:non-binary' ),
			self::find( 'non' )
		);
	}

	public function test_the_total_cap_applies_across_groups(): void {
		$this->assertSame(
			array( 'lez_gender:transgender', 'lez_gender:trans-woman', 'lez_gender:trans-man' ),
			self::find( 'trans', null, 3 )
		);
	}

	public function test_the_tab_filter_runs_before_the_cap(): void {
		// With a cap of 3 the actor rows would be cut on All; on Actors they show.
		$this->assertSame( array( 'lez_actor_gender:trans-woman', 'lez_actor_gender:trans-man' ), self::find( 'trans', 'actors', 3 ) );
		$this->assertSame( array( 'lez_stations:bbc-one' ), self::find( 'BBC One', 'shows' ) );
		// Characters has rows of its own, so the actor rows stay out.
		$this->assertSame( array( 'lez_sexuality:bisexual' ), self::find( 'bi', 'characters' ) );
	}

	public function test_a_tab_with_no_rows_shows_the_other_tabs_rows(): void {
		// "non binary" searched in Shows: no show rows, so the identity rows show instead.
		$this->assertSame(
			array( 'lez_gender:non-binary', 'lez_gender:non-binary-transgender', 'lez_actor_gender:non-binary' ),
			self::find( 'non binary', 'shows' )
		);
		// Still capped.
		$this->assertSame( array( 'lez_gender:transgender', 'lez_gender:trans-woman' ), self::find( 'trans', 'shows', 2 ) );
		// A station searched in Characters.
		$this->assertSame( array( 'lez_stations:bbc-one' ), self::find( 'BBC1', 'characters' ) );
		// Nothing anywhere is still nothing.
		$this->assertSame( array(), self::find( 'kara danvers', 'shows' ) );
	}

	public function test_the_same_name_in_two_taxonomies_stays_two_rows(): void {
		$lookup = Term_Match::lookup( self::sample() );
		$this->assertCount( 2, Term_Match::find( 'bisexual', $lookup ) );
	}

	public function test_rows_carry_taxonomy_label_tab_icon_and_links(): void {
		$lookup = Term_Match::lookup( self::sample() );
		$this->assertSame(
			array(
				'taxonomy' => 'lez_sexuality',
				'tab'      => 'characters',
				'icon'     => 'characters',
				'label'    => 'Asexual characters',
				'name'     => 'Asexual',
				'slug'     => 'asexual',
				'count'    => 60,
				'url'      => '/x/asexual/',
				'stats'    => '/statistics/x/',
			),
			Term_Match::find( 'ace', $lookup )[0]
		);
	}

	public function test_lookup_carries_its_groups_and_cap(): void {
		$lookup = Term_Match::lookup( self::sample(), null, 4 );
		$this->assertSame( 4, $lookup['limit'] );
		$this->assertSame(
			array(
				'tab'   => 'characters',
				'icon'  => 'characters',
				'label' => '%s characters',
			),
			$lookup['groups']['lez_gender']
		);
		$this->assertSame( 'lez_stations', $lookup['terms'][0]['taxonomy'] );
		$this->assertArrayNotHasKey( 'label', $lookup['terms'][0] );
	}

	public function test_excluded_slugs_are_left_out_of_their_group_only(): void {
		$groups = array(
			array(
				'taxonomy' => 'lez_actor_sexuality',
				'tab'      => 'actors',
				'label'    => '%s actors',
				'exclude'  => array( 'unknown', 'undefined' ),
				'terms'    => array(
					self::term( 'Unknown', 'unknown', 2123 ),
					self::term( 'Undefined', 'undefined', 20 ),
					self::term( 'Unknown Origin', 'unknown-origin', 4 ),
				),
			),
			array(
				'taxonomy' => 'lez_stations',
				'tab'      => 'shows',
				'label'    => 'Shows on %s',
				'terms'    => array( self::term( 'Unknown', 'unknown', 1 ) ),
			),
		);
		$lookup = Term_Match::lookup( $groups );
		// The excluded term goes, its family keys too; a name that only starts with the word stays.
		$this->assertSame(
			array( 'lez_actor_sexuality:unknown-origin', 'lez_stations:unknown' ),
			array_map( static fn( $r ) => $r['taxonomy'] . ':' . $r['slug'], Term_Match::find( 'unknown', $lookup ) )
		);
		$this->assertSame( array(), Term_Match::find( 'undefined', $lookup ) );
		$this->assertNotContains( 'undefined', array_column( $lookup['terms'], 'slug' ) );
	}

	public function test_per_group_limit_and_stopwords(): void {
		$groups = array(
			array(
				'taxonomy'  => 'lez_romantic',
				'tab'       => 'characters',
				'label'     => '%s characters',
				'limit'     => 1,
				'stopwords' => array( 'grey' ),
				'terms'     => array(
					self::term( 'Aromantic Asexual', 'aro-ace', 3 ),
					self::term( 'Aromantic', 'aromantic', 10, array( 'aro' ) ),
					self::term( 'Grey Aromantic', 'grey-aro', 4 ),
				),
			),
		);
		$lookup = Term_Match::lookup( $groups );
		$this->assertSame( array( 'aromantic' ), array_column( Term_Match::find( 'aromantic', $lookup ), 'slug' ) );
		$this->assertSame( array(), Term_Match::find( 'grey', $lookup ) );
	}

	public function test_groups_without_a_taxonomy_or_terms_are_skipped(): void {
		$lookup = Term_Match::lookup(
			array(
				array( 'terms' => array( self::term( 'A B', 'a-b', 1 ) ) ),
				array( 'taxonomy' => 'lez_x' ),
				'nope',
			)
		);
		$this->assertSame( array(), $lookup['terms'] );
		$this->assertSame( array(), $lookup['keys'] );
		$this->assertSame( array(), $lookup['groups'] );
	}

	public function test_find_tolerates_a_broken_lookup(): void {
		$this->assertSame( array(), Term_Match::find( 'bbc', array() ) );
		$this->assertSame(
			array(),
			Term_Match::find(
				'bbc',
				array(
					'keys'  => array( 'bbc' => array( 9 ) ),
					'terms' => array(),
				)
			)
		);
	}

	/**
	 * Tropes as Term_Lookup has them (#863): exact names, slugs and aliases
	 * only, no leading-word families, "None!" left out.
	 *
	 * @param array $terms Trope terms.
	 * @return array<string, mixed>
	 */
	private static function tropes( array $terms ): array {
		return array(
			'taxonomy' => 'lez_tropes',
			'tab'      => 'shows',
			'icon'     => 'trope',
			'label'    => '%s shows',
			'family'   => false,
			'exclude'  => array( 'none' ),
			'terms'    => $terms,
		);
	}

	/**
	 * Stations, tropes, character identities, actor identities: the order
	 * Term_Lookup uses once tropes are in.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function with_tropes(): array {
		$sample = self::sample();
		$trope  = self::tropes(
			array(
				self::term( 'Bury Your Queers', 'dead-queers', 412, array( 'Bury Your Gays', 'Dead Lesbians', 'BYQ', 'Q' ) ),
				self::term( 'Coming Out', 'coming-out', 300 ),
				self::term( 'Queerbaiting', 'queerbaiting', 90 ),
				self::term( 'Queer for Ratings', 'queer-for-ratings', 80 ),
				self::term( 'Queer for Laughs', 'queer-laughs', 70 ),
				self::term( 'Bisexual Love Triangle', 'bisexual-love-triangle', 60, array( 'love triangle' ) ),
				self::term( 'The Big Bad Queers', 'big-bad-queers', 30 ),
				self::term( 'None!', 'none', 900 ),
			)
		);

		return array_merge( array( $sample[0], $trope ), array_slice( $sample, 1 ) );
	}

	private static function find_with_tropes( string $q, ?string $tab = null, int $limit = Term_Match::LIMIT ): array {
		$lookup = Term_Match::lookup( self::with_tropes(), null, $limit );
		return array_map(
			static fn( $row ) => $row['taxonomy'] . ':' . $row['slug'],
			Term_Match::find( $q, $lookup, null, $tab )
		);
	}

	public function test_a_multi_word_trope_matches_by_name_and_slug(): void {
		foreach ( array( 'Bury Your Queers', 'bury your queers', 'BURY-YOUR-QUEERS', 'buryyourqueers', 'dead queers', 'dead-queers' ) as $q ) {
			$this->assertSame( array( 'lez_tropes:dead-queers' ), self::find_with_tropes( $q ), $q );
		}
		$this->assertSame( array( 'lez_tropes:coming-out' ), self::find_with_tropes( 'coming out' ) );
		$this->assertSame( array( 'lez_tropes:queerbaiting' ), self::find_with_tropes( 'queer baiting' ) );
		$this->assertSame( array( 'lez_tropes:big-bad-queers' ), self::find_with_tropes( 'the big bad queers' ) );
	}

	public function test_a_trope_matches_by_its_other_names(): void {
		$this->assertSame( array( 'lez_tropes:dead-queers' ), self::find_with_tropes( 'bury your gays' ) );
		$this->assertSame( array( 'lez_tropes:dead-queers' ), self::find_with_tropes( 'dead lesbians' ) );
		$this->assertSame( array( 'lez_tropes:dead-queers' ), self::find_with_tropes( 'BYQ' ) );
		$this->assertSame( array( 'lez_tropes:bisexual-love-triangle' ), self::find_with_tropes( 'love triangle' ) );
	}

	public function test_tropes_match_whole_names_only(): void {
		// Never a word inside a name, never a leading word ("bury", "coming",
		// "queer", "big"), never part of a word ("queerbait").
		foreach ( array( 'bury', 'bury your', 'coming', 'out', 'queer for', 'big', 'the big', 'dead', 'triangle', 'queerbait', 'love' ) as $q ) {
			$this->assertSame( array(), self::find_with_tropes( $q ), $q );
		}
	}

	public function test_trope_aliases_have_a_minimum_length(): void {
		// A one-letter Other Name is ignored; three letters work.
		$this->assertSame( array(), self::find_with_tropes( 'Q' ) );
		$this->assertSame( array( 'lez_tropes:dead-queers' ), self::find_with_tropes( 'byq' ) );
	}

	public function test_the_none_trope_is_left_out(): void {
		$this->assertSame( array(), self::find_with_tropes( 'none' ) );
		$this->assertSame( array(), self::find_with_tropes( 'None!' ) );
	}

	public function test_trope_rows_carry_their_label_and_icon(): void {
		$lookup = Term_Match::lookup( self::with_tropes() );
		$row    = Term_Match::find( 'bury your gays', $lookup )[0];
		$this->assertSame( 'Bury Your Queers shows', $row['label'] );
		$this->assertSame( 'shows', $row['tab'] );
		$this->assertSame( 'trope', $row['icon'] );
		$this->assertSame( 'Bury Your Queers', $row['name'] );
		$this->assertSame( 412, $row['count'] );
	}

	public function test_station_and_identity_matches_are_the_same_with_tropes_in(): void {
		foreach ( array( 'BBC', 'BBC One', 'BBC1', 'non-binary', 'non', 'enby', 'NB', 'bi', 'trans', 'bisexual', 'asexual', 'kara danvers' ) as $q ) {
			$this->assertSame( self::find( $q ), self::find_with_tropes( $q ), $q );
			$this->assertSame( self::find( $q, 'characters' ), self::find_with_tropes( $q, 'characters' ), $q );
		}
	}

	public function test_a_leading_word_still_finds_stations_and_identities_but_not_tropes(): void {
		// "bisexual" leads "Bisexual Love Triangle", but tropes have no families.
		$this->assertNotContains( 'lez_tropes:bisexual-love-triangle', self::find_with_tropes( 'bisexual' ) );
		$this->assertSame( array( 'lez_stations:bbc-one', 'lez_stations:bbc-two', 'lez_stations:bbc-three' ), self::find_with_tropes( 'bbc' ) );
	}

	public function test_tropes_sit_between_stations_and_identities_under_one_cap(): void {
		$sample = self::sample();
		$groups = array(
			array_merge( $sample[0], array( 'terms' => array( self::term( 'Pride TV', 'pride-tv', 9 ), self::term( 'Pride Plus', 'pride-plus', 8 ), self::term( 'Pride Network', 'pride-network', 7 ) ) ) ),
			self::tropes( array( self::term( 'Big Queer Wedding', 'big-queer-wedding', 50, array( 'pride' ) ), self::term( 'Happy Ending', 'happy-ending', 40, array( 'pride' ) ) ) ),
			array_merge( $sample[2], array( 'terms' => array( self::term( 'Queer', 'queer', 500, array( 'pride' ) ) ) ) ),
			array_merge( $sample[4], array( 'terms' => array( self::term( 'Queer', 'queer', 200, array( 'pride' ) ) ) ) ),
		);
		$lookup = Term_Match::lookup( $groups );
		$rows   = static fn( ?string $tab = null ) => array_map( static fn( $r ) => $r['taxonomy'] . ':' . $r['slug'], Term_Match::find( 'pride', $lookup, null, $tab ) );

		// Seven rows match; stations, then tropes, then characters, and the cap of 6 cuts the actor row.
		$this->assertSame(
			array( 'lez_stations:pride-tv', 'lez_stations:pride-plus', 'lez_stations:pride-network', 'lez_tropes:big-queer-wedding', 'lez_tropes:happy-ending', 'lez_sexuality:queer' ),
			$rows()
		);
		// On Actors the tab filter runs first, so the actor row shows.
		$this->assertSame( array( 'lez_actor_sexuality:queer' ), $rows( 'actors' ) );
		// On Shows, stations and tropes together.
		$this->assertCount( 5, $rows( 'shows' ) );
	}

	public function test_a_trope_searched_in_characters_falls_back_to_the_trope_row(): void {
		$this->assertSame( array( 'lez_tropes:dead-queers' ), self::find_with_tropes( 'bury your gays', 'characters' ) );
	}

	public function test_family_off_keeps_exact_keys_in_a_group(): void {
		$lookup = Term_Match::lookup( array( self::tropes( array( self::term( 'Slow Burn', 'slow-burn', 5 ) ) ) ) );
		$this->assertSame( array( 'slowburn' ), array_keys( $lookup['keys'] ) );
	}

	/**
	 * Every group Term_Lookup has once genres, formats and clichés are in
	 * (#863): stations, tropes, genres and formats (Shows), character
	 * identities and clichés (Characters), actor identities (Actors).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function with_shows_and_cliches(): array {
		$sample  = self::sample();
		$groups  = self::with_tropes();
		$genres  = array(
			'taxonomy' => 'lez_genres',
			'tab'      => 'shows',
			'icon'     => 'genre',
			'label'    => '%s shows',
			'terms'    => array(
				self::term( 'Sci-Fi', 'sci-fi', 300, array( 'science fiction' ) ),
				self::term( 'Soap Opera', 'soap-opera', 120, array( 'soaps' ) ),
				self::term( 'Dark Comedy', 'dark-comedy', 60 ),
				self::term( 'Comedy', 'comedy', 700 ),
				self::term( 'Crime', 'crime', 400 ),
				self::term( 'Legal', 'legal', 50 ),
				self::term( 'Anime', 'anime', 90 ),
			),
		);
		$formats = array(
			'taxonomy' => 'lez_formats',
			'tab'      => 'shows',
			'icon'     => 'format',
			'label'    => '%s',
			'terms'    => array(
				self::term( 'TV Show', 'tv-show', 1796 ),
				self::term( 'Web Series', 'web-series', 257 ),
				self::term( 'Mini-Series', 'mini-series', 177, array( 'limited series' ) ),
				self::term( 'TV Movie', 'movie', 70, array( 'movie', 'movies', 'film' ) ),
			),
		);
		$cliches = array(
			'taxonomy'  => 'lez_cliches',
			'tab'       => 'characters',
			'icon'      => 'cliche',
			'label'     => '%s characters',
			'stopwords' => array( 'queer', 'gender', 'just', 'non' ),
			'exclude'   => array( 'none' ),
			'terms'     => array(
				self::term( 'Crime Solver (LEO, Military, PI, Hero, etc)', 'leo', 900, array( 'cop', 'detective' ) ),
				self::term( 'Legal Eagle', 'lawyer', 80 ),
				self::term( 'Dead Queers', 'dead', 700 ),
				self::term( 'Queer IRL', 'queer-irl', 300 ),
				self::term( 'Gender Swapped', 'gender-swapped', 10 ),
				self::term( 'Just A Phase', 'phase', 20 ),
				self::term( 'Just One of the Guys', 'just-one-of-the-guys', 15 ),
				self::term( 'Undead', 'undead', 40, array( 'vampire' ) ),
				self::term( 'None', 'none', 5000 ),
			),
		);

		// Shows groups, then character identities, then clichés, then actors.
		return array_merge(
			array( $groups[0], $groups[1], $genres, $formats ),
			array_slice( $sample, 1, 2 ),
			array( $cliches ),
			array_slice( $sample, 3 )
		);
	}

	private static function find_all( string $q, ?string $tab = null, int $limit = Term_Match::LIMIT ): array {
		$lookup = Term_Match::lookup( self::with_shows_and_cliches(), null, $limit );
		return array_map(
			static fn( $row ) => $row['taxonomy'] . ':' . $row['slug'],
			Term_Match::find( $q, $lookup, null, $tab )
		);
	}

	public function test_a_genre_matches_by_name_slug_alias_and_leading_word(): void {
		foreach ( array( 'Sci-Fi', 'sci fi', 'scifi', 'science fiction', 'sci' ) as $q ) {
			$this->assertSame( array( 'lez_genres:sci-fi' ), self::find_all( $q ), $q );
		}
		$this->assertSame( array( 'lez_genres:soap-opera' ), self::find_all( 'soap' ) );
		$this->assertSame( array( 'lez_genres:soap-opera' ), self::find_all( 'soaps' ) );
		// "comedy" is a whole name, not the leading word of Dark Comedy.
		$this->assertSame( array( 'lez_genres:comedy' ), self::find_all( 'comedy' ) );
		$this->assertSame( array( 'lez_genres:dark-comedy' ), self::find_all( 'dark' ) );
	}

	public function test_genres_match_whole_words_only(): void {
		foreach ( array( 'opera', 'fi', 'edy', 'anim' ) as $q ) {
			$this->assertSame( array(), self::find_all( $q ), $q );
		}
	}

	public function test_a_format_matches_by_name_slug_alias_and_leading_word(): void {
		foreach ( array( 'web series', 'webseries', 'Web-Series', 'web' ) as $q ) {
			$this->assertSame( array( 'lez_formats:web-series' ), self::find_all( $q ), $q );
		}
		$this->assertSame( array( 'lez_formats:mini-series' ), self::find_all( 'miniseries' ) );
		$this->assertSame( array( 'lez_formats:mini-series' ), self::find_all( 'limited series' ) );
		$this->assertSame( array( 'lez_formats:movie' ), self::find_all( 'movies' ) );
		$this->assertSame( array( 'lez_formats:movie' ), self::find_all( 'TV Movie' ) );
		// "TV" is two letters: never a family, so it finds neither TV Show nor TV Movie.
		$this->assertSame( array(), self::find_all( 'tv' ) );
	}

	public function test_a_cliche_matches_by_slug_alias_and_leading_words(): void {
		$this->assertSame( array( 'lez_cliches:lawyer' ), self::find_all( 'lawyer' ) );
		$this->assertSame( array( 'lez_cliches:lawyer' ), self::find_all( 'legal eagle' ) );
		$this->assertSame( array( 'lez_cliches:leo' ), self::find_all( 'cop' ) );
		$this->assertSame( array( 'lez_cliches:leo' ), self::find_all( 'crime solver' ) );
		$this->assertSame( array( 'lez_cliches:undead' ), self::find_all( 'vampire' ) );
		$this->assertSame( array( 'lez_cliches:dead' ), self::find_all( 'dead' ) );
	}

	public function test_cliche_stopwords_and_none_are_left_out(): void {
		// "queer" stays the identity's, never Queer IRL; "just", "gender" find nothing.
		$this->assertNotContains( 'lez_cliches:queer-irl', self::find_all( 'queer' ) );
		$this->assertSame( array(), self::find_all( 'just' ) );
		$this->assertSame( array(), self::find_all( 'gender' ) );
		$this->assertSame( array(), self::find_all( 'none' ) );
		// The whole name still works.
		$this->assertSame( array( 'lez_cliches:queer-irl' ), self::find_all( 'queer irl' ) );
		$this->assertSame( array( 'lez_cliches:phase' ), self::find_all( 'just a phase' ) );
	}

	public function test_a_genre_and_a_cliche_sharing_a_word_keep_group_order(): void {
		// Shows groups before Characters groups.
		$this->assertSame( array( 'lez_genres:crime', 'lez_cliches:leo' ), self::find_all( 'crime' ) );
		$this->assertSame( array( 'lez_genres:legal', 'lez_cliches:lawyer' ), self::find_all( 'legal' ) );
		// Scoped: each tab keeps its own.
		$this->assertSame( array( 'lez_cliches:leo' ), self::find_all( 'crime', 'characters' ) );
		$this->assertSame( array( 'lez_genres:crime' ), self::find_all( 'crime', 'shows' ) );
		// Capped at one: the genre.
		$this->assertSame( array( 'lez_genres:crime' ), self::find_all( 'crime', null, 1 ) );
	}

	public function test_genre_format_and_cliche_rows_carry_their_labels_and_icons(): void {
		$lookup = Term_Match::lookup( self::with_shows_and_cliches() );
		$pick   = static fn( string $q ) => array_intersect_key( Term_Match::find( $q, $lookup )[0], array_flip( array( 'label', 'tab', 'icon' ) ) );
		$this->assertSame(
			array(
				'tab'   => 'shows',
				'icon'  => 'genre',
				'label' => 'Anime shows',
			),
			$pick( 'anime' )
		);
		$this->assertSame(
			array(
				'tab'   => 'shows',
				'icon'  => 'format',
				'label' => 'Web Series',
			),
			$pick( 'web series' )
		);
		$this->assertSame(
			array(
				'tab'   => 'characters',
				'icon'  => 'cliche',
				'label' => 'Legal Eagle characters',
			),
			$pick( 'lawyer' )
		);
	}

	public function test_earlier_matches_are_the_same_with_genres_formats_and_cliches_in(): void {
		foreach ( array( 'BBC', 'BBC One', 'BBC1', 'non-binary', 'non', 'enby', 'NB', 'bi', 'trans', 'bisexual', 'asexual', 'kara danvers', 'bury your gays', 'coming out', 'queerbaiting' ) as $q ) {
			$this->assertSame( self::find_with_tropes( $q ), self::find_all( $q ), $q );
			$this->assertSame( self::find_with_tropes( $q, 'characters' ), self::find_all( $q, 'characters' ), $q );
			$this->assertSame( self::find_with_tropes( $q, 'actors' ), self::find_all( $q, 'actors' ), $q );
		}
	}

	public function test_an_uncounted_group_keeps_rows_without_a_count(): void {
		// Fixed links (#863): a phrase that leads to a set page has no count.
		$groups = array(
			array(
				'taxonomy' => 'links_characters',
				'tab'      => 'characters',
				'icon'     => 'stats',
				'label'    => '%s',
				'family'   => false,
				'counted'  => false,
				'terms'    => array(
					array(
						'name'    => 'Death statistics',
						'slug'    => 'death',
						'aliases' => array( 'dead characters', 'killed off' ),
						'url'     => '/statistics/death/',
					),
				),
			),
			array(
				'taxonomy' => 'lez_cliches',
				'tab'      => 'characters',
				'label'    => '%s characters',
				'terms'    => array( self::term( 'Never Used', 'never-used', 0, array( 'killed off' ) ) ),
			),
		);
		$lookup = Term_Match::lookup( $groups );
		$rows   = Term_Match::find( 'killed off', $lookup );

		// The link's row stays; a counted group still drops a term with no posts.
		$this->assertSame( array( 'links_characters:death' ), array_map( static fn( $r ) => $r['taxonomy'] . ':' . $r['slug'], $rows ) );
		$this->assertSame( 0, $rows[0]['count'] );
		$this->assertSame( 'Death statistics', $rows[0]['label'] );
		$this->assertSame( '/statistics/death/', $rows[0]['url'] );
		$this->assertSame( array( 'links_characters:death' ), array_map( static fn( $r ) => $r['taxonomy'] . ':' . $r['slug'], Term_Match::find( 'Dead Characters', $lookup ) ) );
		// Exact phrases only.
		$this->assertSame( array(), Term_Match::find( 'killed', $lookup ) );
	}

	public function test_phrases_replace_bare_names_as_keys(): void {
		// Trigger levels (#863): "High" alone is never a key, only "high trigger warning" and the like.
		$groups = array(
			array(
				'taxonomy' => 'lez_triggers',
				'tab'      => 'shows',
				'label'    => 'Shows with %s trigger warnings',
				'family'   => false,
				'phrases'  => array( '%s trigger warning', '%s triggers' ),
				'terms'    => array(
					self::term( 'High', 'high', 49 ),
					self::term( 'Medium', 'medium', 52, array( 'Med' ) ),
				),
			),
		);
		$lookup = Term_Match::lookup( $groups );
		$found  = static fn( string $q ) => array_map( static fn( $r ) => $r['taxonomy'] . ':' . $r['slug'], Term_Match::find( $q, $lookup ) );

		$this->assertSame( array( 'lez_triggers:high' ), $found( 'high trigger warning' ) );
		$this->assertSame( array( 'lez_triggers:high' ), $found( 'High Triggers' ) );
		$this->assertSame( array( 'lez_triggers:medium' ), $found( 'med trigger warning' ) );
		$this->assertSame( array( 'lez_triggers:medium' ), $found( 'medium triggers' ) );
		foreach ( array( 'high', 'High', 'medium', 'med', 'trigger warning', 'high trigger' ) as $q ) {
			$this->assertSame( array(), $found( $q ), $q );
		}
		$this->assertSame( 'Shows with High trigger warnings', Term_Match::find( 'high triggers', $lookup )[0]['label'] );
	}
}
