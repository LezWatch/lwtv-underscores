<?php
/**
 * Unit tests for adding a search as a term alias from Search → Analytics (#880).
 *
 * Term_Alias is the pure half: whether a search can be an alias at all, how
 * it goes into (and comes out of) a term's Other Names field, and the
 * warnings the form shows before saving.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Mask;
use LWTV\Meilisearch\Build\Term_Alias;
use LWTV\Meilisearch\Build\Term_Groups;

class TermAliasTest extends TestCase {

	/**
	 * A stand-in accent fold (remove_accents() in WordPress).
	 *
	 * @return callable
	 */
	private static function fold(): callable {
		return static fn( string $s ): string => strtr(
			$s,
			array(
				'é' => 'e',
				'É' => 'E',
				'ó' => 'o',
			)
		);
	}

	public function test_clean_trims_and_collapses_spaces(): void {
		$this->assertSame( 'mujer trans', Term_Alias::clean( "  mujer \t  trans \n" ) );
		$this->assertSame( '', Term_Alias::clean( "   \n" ) );
	}

	public function test_problem_accepts_a_word_or_a_phrase(): void {
		$this->assertSame( '', Term_Alias::problem( 'lesbienne' ) );
		$this->assertSame( '', Term_Alias::problem( 'mujer trans' ) );
		// Two compact characters is enough, as Term_Match takes it.
		$this->assertSame( '', Term_Alias::problem( 'NB' ) );
	}

	public function test_problem_refuses_empty_and_too_short(): void {
		$this->assertSame( 'empty', Term_Alias::problem( '' ) );
		$this->assertSame( 'empty', Term_Alias::problem( '   ' ) );
		$this->assertSame( 'short', Term_Alias::problem( 'x' ) );
		// Punctuation alone compacts to nothing.
		$this->assertSame( 'short', Term_Alias::problem( '?!' ) );
	}

	public function test_problem_refuses_the_hidden_name_placeholder(): void {
		$this->assertSame( 'hidden', Term_Alias::problem( Search_Log_Mask::PLACEHOLDER ) );
		$this->assertSame( 'hidden', Term_Alias::problem( '  (Hidden Name) ' ) );
	}

	public function test_problem_refuses_separators(): void {
		// The field splits on commas and new lines: one search must stay one alias.
		$this->assertSame( 'separator', Term_Alias::problem( 'lesbian, gay' ) );
		$this->assertSame( 'separator', Term_Alias::problem( "lesbian\ngay" ) );
	}

	public function test_has_matches_by_compact_key(): void {
		$raw = "enby\nNB, non binary";
		$this->assertTrue( Term_Alias::has( $raw, 'Enby' ) );
		$this->assertTrue( Term_Alias::has( $raw, 'non-binary' ) );
		$this->assertTrue( Term_Alias::has( $raw, 'nb' ) );
		$this->assertFalse( Term_Alias::has( $raw, 'nonbinaire' ) );
		$this->assertFalse( Term_Alias::has( '', 'enby' ) );
	}

	public function test_has_folds_accents(): void {
		$this->assertTrue( Term_Alias::has( 'lesbiénne', 'lesbienne', self::fold() ) );
		$this->assertFalse( Term_Alias::has( 'lesbiénne', 'lesbienne' ) );
	}

	public function test_append_adds_a_new_line(): void {
		$this->assertSame( 'lesbienne', Term_Alias::append( '', 'lesbienne' ) );
		$this->assertSame( "lesbo\nlesbienne", Term_Alias::append( 'lesbo', 'lesbienne' ) );
		// Trailing blank lines are not kept between the old and the new.
		$this->assertSame( "lesbo, lez\nlesbienne", Term_Alias::append( "lesbo, lez\n\n", 'lesbienne' ) );
	}

	public function test_remove_takes_out_only_that_alias_and_keeps_the_layout(): void {
		$this->assertSame( 'lesbo', Term_Alias::remove( "lesbo\nlesbienne", 'lesbienne' ) );
		$this->assertSame( "enby\nnon binary", Term_Alias::remove( "enby\nNB, non binary", 'nb' ) );
		$this->assertSame( 'enby, non binary', Term_Alias::remove( 'enby, NB, non binary', 'NB' ) );
		$this->assertSame( '', Term_Alias::remove( 'lesbienne', 'Lesbienne' ) );
		// Not there: unchanged, byte for byte.
		$this->assertSame( "lesbo\r\nlez", Term_Alias::remove( "lesbo\r\nlez", 'lesbienne' ) );
	}

	public function test_append_then_remove_round_trips(): void {
		$raw = "enby\nNB";
		$this->assertSame( $raw, Term_Alias::remove( Term_Alias::append( $raw, 'nonbinaire' ), 'nonbinaire' ) );
	}

	/**
	 * Terms across taxonomies, as the alias route reads them.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function taxonomy_terms(): array {
		return array(
			'lez_sexuality'       => array(
				array(
					'id'      => 10,
					'name'    => 'Lesbian',
					'slug'    => 'lesbian',
					'aliases' => array( 'lesbienne', 'lez' ),
				),
				array(
					'id'      => 11,
					'name'    => 'Bisexual',
					'slug'    => 'bisexual',
					'aliases' => array( 'bi' ),
				),
			),
			'lez_actor_sexuality' => array(
				array(
					'id'      => 20,
					'name'    => 'Lesbian',
					'slug'    => 'lesbian',
					'aliases' => array(),
				),
			),
			'lez_gender'          => array(
				array(
					'id'      => 30,
					'name'    => 'Trans Woman',
					'slug'    => 'trans-woman',
					'aliases' => array( 'mujer trans' ),
				),
			),
		);
	}

	public function test_conflicts_finds_aliases_names_and_slugs_everywhere(): void {
		$this->assertSame(
			array(
				array(
					'taxonomy' => 'lez_sexuality',
					'term_id'  => 10,
					'name'     => 'Lesbian',
					'kind'     => 'alias',
				),
			),
			Term_Alias::conflicts( 'Lesbienne', self::taxonomy_terms() )
		);

		$this->assertSame(
			array(
				array(
					'taxonomy' => 'lez_sexuality',
					'term_id'  => 10,
					'name'     => 'Lesbian',
					'kind'     => 'name',
				),
				array(
					'taxonomy' => 'lez_actor_sexuality',
					'term_id'  => 20,
					'name'     => 'Lesbian',
					'kind'     => 'name',
				),
			),
			Term_Alias::conflicts( 'lesbian', self::taxonomy_terms() )
		);

		$slug = Term_Alias::conflicts( 'trans-woman', self::taxonomy_terms() );
		$this->assertCount( 1, $slug );
		// The name and the slug compact the same; the name wins.
		$this->assertSame( 'name', $slug[0]['kind'] );
	}

	public function test_conflicts_by_slug_alone(): void {
		$groups = array(
			'lez_formats' => array(
				array(
					'id'      => 5,
					'name'    => 'TV Movie',
					'slug'    => 'movie',
					'aliases' => array(),
				),
			),
		);
		$this->assertSame( 'slug', Term_Alias::conflicts( 'Movie', $groups )[0]['kind'] );
	}

	public function test_conflicts_ignores_partial_words(): void {
		// A leading word is a family match, not a conflict: leading() covers it.
		$this->assertSame( array(), Term_Alias::conflicts( 'mujer', self::taxonomy_terms() ) );
		$this->assertSame( array(), Term_Alias::conflicts( 'lesbiennes', self::taxonomy_terms() ) );
		$this->assertSame( array(), Term_Alias::conflicts( '', self::taxonomy_terms() ) );
	}

	public function test_conflicts_folds_accents(): void {
		$this->assertCount( 1, Term_Alias::conflicts( 'lesbiénne', self::taxonomy_terms(), self::fold() ) );
	}

	public function test_leading_lists_the_words_that_would_find_the_term_alone(): void {
		$gender = Term_Groups::all()['lez_gender'];
		$this->assertSame( array( 'mujer' ), Term_Alias::leading( 'mujer trans', $gender ) );
		$this->assertSame( array( 'femme', 'femme lesbienne' ), Term_Alias::leading( 'femme lesbienne butch', $gender ) );
		$this->assertSame( array(), Term_Alias::leading( 'lesbienne', $gender ) );
	}

	public function test_leading_skips_short_words_and_stopwords(): void {
		$cliches = Term_Groups::all()['lez_cliches'];
		// "queer" is a cliché stopword; "la" is under three letters.
		$this->assertSame( array( 'queer fuera' ), Term_Alias::leading( 'queer fuera pantalla', $cliches ) );
		$this->assertSame( array(), Term_Alias::leading( 'la lesbiana', Term_Groups::all()['lez_sexuality'] ) );
	}

	public function test_leading_is_empty_for_whole_phrase_groups(): void {
		// Tropes match on whole names only; triggers only in their phrases.
		$this->assertSame( array(), Term_Alias::leading( 'final feliz', Term_Groups::all()['lez_tropes'] ) );
		$this->assertSame( array(), Term_Alias::leading( 'muy alto', Term_Groups::all()['lez_triggers'] ) );
	}

	public function test_phrased_shows_how_a_trigger_alias_is_searched(): void {
		$this->assertSame(
			array( 'alto trigger warning', 'alto trigger warnings', 'alto triggers', 'alto content warning', 'alto content warnings' ),
			Term_Alias::phrased( 'alto', Term_Groups::all()['lez_triggers'] )
		);
		$this->assertSame( array(), Term_Alias::phrased( 'lesbienne', Term_Groups::all()['lez_sexuality'] ) );
	}
}
