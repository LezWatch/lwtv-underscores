<?php
/**
 * Unit tests for masking actors' other names out of the search log.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Search_Log_Mask;

class SearchLogMaskTest extends TestCase {

	private function strip(): callable {
		return fn( $s ) => strtr(
			$s,
			array(
				'é' => 'e',
				'ë' => 'e',
				'ł' => 'l',
			)
		);
	}

	public function test_placeholder(): void {
		$this->assertSame( '(hidden name)', Search_Log_Mask::PLACEHOLDER );
	}

	public function test_full_name_equal_masks(): void {
		$this->assertTrue( Search_Log_Mask::masked( 'Jane Doe', array( 'jane doe' ) ) );
	}

	public function test_multiword_name_inside_term_masks(): void {
		$names = array( 'jane doe' );
		$this->assertTrue( Search_Log_Mask::masked( 'jane doe shows', $names ) );
		$this->assertTrue( Search_Log_Mask::masked( 'the jane doe story', $names ) );
		$this->assertFalse( Search_Log_Mask::masked( 'janedoe', $names ) );
		$this->assertFalse( Search_Log_Mask::masked( 'jane does', $names ) );
		$this->assertFalse( Search_Log_Mask::masked( 'jane', $names ) );
	}

	public function test_one_word_name_masks_only_whole_search(): void {
		$names = array( 'alex' );
		$this->assertTrue( Search_Log_Mask::masked( 'alex', $names ) );
		$this->assertTrue( Search_Log_Mask::masked( ' ALEX ', $names ) );
		$this->assertFalse( Search_Log_Mask::masked( 'alex danvers', $names ) );
		$this->assertFalse( Search_Log_Mask::masked( 'alexa', $names ) );
	}

	public function test_accent_and_case_folding(): void {
		$names = Search_Log_Mask::names( array( 'Zoë Łane' ), $this->strip() );
		$this->assertSame( array( 'zoe lane' ), $names );
		$this->assertTrue( Search_Log_Mask::masked( 'ZOE LANE', $names, $this->strip() ) );
		$this->assertTrue( Search_Log_Mask::masked( 'Zoë  Łane', $names, $this->strip() ) );
	}

	public function test_names_skips_short_and_duplicates(): void {
		$this->assertSame( array( 'jane doe' ), Search_Log_Mask::names( array( 'A', 'Jane Doe', 'jane  doe', '' ) ) );
	}

	public function test_no_names_masks_nothing(): void {
		$this->assertFalse( Search_Log_Mask::masked( 'jane doe', array() ) );
	}

	public function test_punctuation_does_not_defeat_masking(): void {
		$names = array( 'jane doe' );
		foreach ( array( "jane doe's", 'jane doe!', 'jane doe, shows', 'jane-doe', '(jane doe)' ) as $term ) {
			$this->assertTrue( Search_Log_Mask::masked( $term, $names ), $term );
		}
		$this->assertTrue( Search_Log_Mask::masked( 'alex!', array( 'alex' ) ) );
		$this->assertTrue( Search_Log_Mask::masked( '¡alex!', array( 'alex' ) ) );
		$this->assertFalse( Search_Log_Mask::masked( "alex's", array( 'alex' ) ) );
	}

	public function test_zero_width_space_masks(): void {
		$this->assertTrue( Search_Log_Mask::masked( "jane\u{200B} doe", array( 'jane doe' ) ) );
	}

	public function test_full_width_masks(): void {
		$this->assertTrue( Search_Log_Mask::masked( 'ｊａｎｅ ｄｏｅ', array( 'jane doe' ) ) );
	}

	public function test_nfd_term_masks(): void {
		$names = Search_Log_Mask::names( array( 'Zoë Lane' ), $this->strip() );
		$this->assertTrue( Search_Log_Mask::masked( "zoe\u{0308} lane", $names, $this->strip() ) );
	}

	public function test_apostrophe_name_masks(): void {
		$names = Search_Log_Mask::names( array( "o'brien" ) );
		$this->assertSame( array( 'o brien' ), $names );
		$this->assertTrue( Search_Log_Mask::masked( "O'Brien", $names ) );
	}
}
