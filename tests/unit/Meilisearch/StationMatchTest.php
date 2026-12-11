<?php
/**
 * Unit tests for the station matcher (issue #847).
 *
 * Accent folding is injected, as in AltNamesTest: the fold below is a small
 * fixed map standing in for remove_accents().
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Station_Match;

class StationMatchTest extends TestCase {

	/**
	 * A slice of the real lez_stations list, with lwtv.local's show counts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function stations(): array {
		return array(
			self::station( 'BBC One', 'bbc-one', 64, array( 'BBC1' ) ),
			self::station( 'BBC Two', 'bbc-two', 26, array( 'BBC2' ) ),
			self::station( 'BBC Three', 'bbc-three', 17 ),
			self::station( 'BBC America', 'bbc-america', 7 ),
			self::station( 'BBC Four', 'bbc-four', 2 ),
			self::station( 'CBBC', 'cbbc', 6 ),
			self::station( 'CBC', 'cbc', 17 ),
			self::station( 'CBC (Chubu-Nippon Broadcasting)', 'cbc-japan', 7 ),
			self::station( 'CBC Gem', 'cbc-gem', 3 ),
			self::station( 'CBS', 'cbs', 91 ),
			self::station( 'HBO', 'hbo', 56 ),
			self::station( 'HBO Max', 'hbo-max', 36, array( 'Max' ) ),
			self::station( 'Sky Max', 'sky-max', 1 ),
			self::station( 'Netflix', 'netflix', 247 ),
			self::station( 'Prime Video', 'prime-video', 73, array( 'Amazon', 'Amazon Prime Video' ) ),
			self::station( 'Showtime', 'showtime', 29 ),
			self::station( 'The CW', 'the-cw', 80 ),
			self::station( 'Télé-Québec', 'tele-quebec', 2 ),
			self::station( 'Empty Station', 'empty-station', 0 ),
		);
	}

	private static function station( string $name, string $slug, int $count, array $aliases = array() ): array {
		return array(
			'name'    => $name,
			'slug'    => $slug,
			'count'   => $count,
			'aliases' => $aliases,
			'url'     => '/station/' . $slug . '/',
			'stats'   => '/statistics/stations/?station=' . $slug,
		);
	}

	private static function fold(): callable {
		return static fn( string $s ): string => strtr(
			$s,
			array(
				'é' => 'e',
				'É' => 'E',
			)
		);
	}

	private static function find( string $q ): array {
		$lookup = Station_Match::lookup( self::stations(), self::fold() );
		return array_column( Station_Match::find( $q, $lookup, self::fold() ), 'slug' );
	}

	public function test_normalize_lowercases_folds_and_squashes_punctuation(): void {
		$this->assertSame( 'tele quebec', Station_Match::normalize( '  Télé-Québec! ', self::fold() ) );
		$this->assertSame( 'cbc chubu nippon broadcasting', Station_Match::normalize( 'CBC (Chubu-Nippon Broadcasting)' ) );
		$this->assertSame( 'a and e', Station_Match::normalize( 'A&E' ) );
	}

	public function test_aliases_split_on_commas_and_new_lines(): void {
		$this->assertSame( array( 'Amazon', 'Amazon Prime Video', 'PV' ), Station_Match::aliases( " Amazon,\nAmazon Prime Video\r\n, ,PV, amazon " ) );
		$this->assertSame( array(), Station_Match::aliases( '' ) );
	}

	public function test_exact_name_matches_one_station(): void {
		$this->assertSame( array( 'netflix' ), self::find( 'Netflix' ) );
		$this->assertSame( array( 'showtime' ), self::find( 'showtime' ) );
	}

	public function test_exact_match_ignores_spacing_and_punctuation(): void {
		$this->assertSame( 'bbc-one', self::find( 'bbc one' )[0] );
		$this->assertSame( 'bbc-one', self::find( 'BBCOne' )[0] );
		$this->assertSame( 'bbc-one', self::find( 'bbc-one' )[0] );
		$this->assertSame( array( 'tele-quebec' ), self::find( 'tele quebec' ) );
	}

	public function test_alias_matches_its_station(): void {
		$this->assertSame( array( 'bbc-one' ), self::find( 'BBC1' ) );
		$this->assertSame( array( 'hbo-max' ), self::find( 'Max' ) );
		$this->assertSame( array( 'prime-video' ), self::find( 'amazon' ) );
	}

	public function test_family_prefix_lists_the_biggest_stations_first(): void {
		$this->assertSame( array( 'bbc-one', 'bbc-two', 'bbc-three' ), self::find( 'BBC' ) );
	}

	public function test_family_prefix_is_whole_words_only(): void {
		// CBBC doesn't start with the word "bbc"; Sky Max doesn't start with "max".
		$this->assertNotContains( 'cbbc', self::find( 'bbc' ) );
		$this->assertNotContains( 'sky-max', self::find( 'max' ) );
	}

	public function test_exact_match_comes_before_its_family(): void {
		$this->assertSame( array( 'cbc', 'cbc-japan', 'cbc-gem' ), self::find( 'CBC' ) );
		$this->assertSame( array( 'hbo', 'hbo-max' ), self::find( 'hbo' ) );
	}

	public function test_near_names_do_not_cross_match(): void {
		$this->assertSame( array( 'cbs' ), self::find( 'CBS' ) );
	}

	public function test_short_or_stopword_prefixes_do_not_match_a_family(): void {
		$this->assertSame( array(), self::find( 'the' ) );
		$this->assertSame( array(), self::find( 'bb' ) );
		$this->assertSame( array( 'the-cw' ), self::find( 'The CW' ) );
	}

	public function test_longer_queries_and_blanks_match_nothing(): void {
		$this->assertSame( array(), self::find( 'netflix lesbian shows' ) );
		$this->assertSame( array(), self::find( '' ) );
		$this->assertSame( array(), self::find( ' !! ' ) );
	}

	public function test_stations_without_shows_are_left_out(): void {
		$this->assertSame( array(), self::find( 'Empty Station' ) );
	}

	public function test_results_carry_name_count_and_links(): void {
		$lookup = Station_Match::lookup( self::stations() );
		$this->assertSame(
			array(
				array(
					'name'  => 'Netflix',
					'slug'  => 'netflix',
					'count' => 247,
					'url'   => '/station/netflix/',
					'stats' => '/statistics/stations/?station=netflix',
				),
			),
			Station_Match::find( 'netflix', $lookup )
		);
	}

	public function test_lookup_keys_are_compact_normalised_terms(): void {
		$lookup = Station_Match::lookup( self::stations(), self::fold() );
		$this->assertArrayHasKey( 'bbcone', $lookup['keys'] );
		$this->assertArrayHasKey( 'bbc', $lookup['keys'] );
		$this->assertArrayHasKey( 'telequebec', $lookup['keys'] );
		$this->assertSame( 'bbcone', Station_Match::key( 'BBC One' ) );
	}

	public function test_lookup_skips_malformed_rows(): void {
		$lookup = Station_Match::lookup(
			array(
				array(
					'name'  => '',
					'slug'  => 'x',
					'count' => 3,
				),
				array(
					'name'  => 'Y',
					'slug'  => '',
					'count' => 3,
				),
				'nope',
			)
		);
		$this->assertSame( array(), $lookup['stations'] );
		$this->assertSame( array(), $lookup['keys'] );
	}
}
