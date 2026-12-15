<?php
/**
 * Unit tests for the term matcher (issues #847, #862).
 *
 * Term_Match is the station matcher generalised to any number of
 * taxonomies. StationMatchTest still guards the station behaviour through
 * the Station_Match facade; these cover what's new: several groups, their
 * order, per-group and total caps, the tab filter and the label.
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
}
