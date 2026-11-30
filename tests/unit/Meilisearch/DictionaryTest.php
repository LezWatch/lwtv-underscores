<?php
/**
 * Unit tests for the Search Rules dictionary.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Dictionary;

class DictionaryTest extends TestCase {

	private const ONE_WORD = "Already searched as one word, so the dictionary won't change it.";

	public function test_terms_are_trimmed_and_collapsed(): void {
		$result = Dictionary::normalize( array( '  sci-fi ', "J. R.\tR." ) );

		$this->assertSame( array( 'sci-fi', 'J. R. R.' ), $result['terms'] );
		$this->assertSame( array(), $result['errors'] );
	}

	public function test_duplicates_are_removed_case_insensitively_keeping_first(): void {
		$this->assertSame( array( 'Sci-Fi' ), Dictionary::normalize( array( 'Sci-Fi', 'sci-fi', ' SCI-FI ' ) )['terms'] );
	}

	public function test_non_strings_are_dropped(): void {
		$this->assertSame( array( 'x-y' ), Dictionary::normalize( array( 'x-y', 5, null, array( 'a' ), "\xB1\x31", '   ' ) )['terms'] );
		$this->assertSame( array(), Dictionary::normalize( 'x-y' )['terms'] );
		$this->assertSame( array(), Dictionary::normalize( null )['terms'] );
	}

	public function test_one_word_terms_get_a_warning(): void {
		$result = Dictionary::normalize( array( 'Supercorp', '9-1-1', 'Ünïcode' ) );

		$this->assertSame(
			array(
				array(
					'row'     => 0,
					'message' => self::ONE_WORD,
				),
				array(
					'row'     => 2,
					'message' => self::ONE_WORD,
				),
			),
			$result['warnings']
		);
		$this->assertSame( array( 'Supercorp', '9-1-1', 'Ünïcode' ), $result['terms'] );
	}

	public function test_too_long_term_is_an_error(): void {
		$ok  = str_repeat( 'é', 63 ) . '-';
		$bad = str_repeat( 'é', 64 ) . '-';

		$this->assertSame( array(), Dictionary::normalize( array( $ok ) )['errors'] );

		$errors = Dictionary::normalize( array( 'sci-fi', $bad ) )['errors'];
		$this->assertCount( 1, $errors );
		$this->assertSame( 1, $errors[0]['row'] );
	}

	public function test_too_many_terms_is_an_error(): void {
		$terms = array_map( fn( $i ) => "t-$i", range( 1, Dictionary::MAX_TERMS ) );
		$this->assertSame( array(), Dictionary::normalize( $terms )['errors'] );

		$terms[] = 't-extra';
		$errors  = Dictionary::normalize( $terms )['errors'];
		$this->assertCount( 1, $errors );
		$this->assertSame( -1, $errors[0]['row'] );
	}

	public function test_a_huge_list_does_not_blow_up(): void {
		$terms = array_map( fn( $i ) => "t-$i", range( 1, 10000 ) );
		$start = microtime( true );

		$errors = Dictionary::normalize( $terms )['errors'];

		$this->assertLessThan( 1.0, microtime( true ) - $start );
		$this->assertCount( 1, $errors );
	}

	public function test_limits_match_the_spec(): void {
		$this->assertSame( 100, Dictionary::MAX_TERMS );
		$this->assertSame( 64, Dictionary::MAX_LENGTH );
	}

	public function test_same_ignores_order_and_case_of_list(): void {
		$this->assertTrue( Dictionary::same( array( 'b-c', 'A-b' ), array( 'a-b', 'b-c' ) ) );
		$this->assertTrue( Dictionary::same( array(), array() ) );
		$this->assertFalse( Dictionary::same( array( 'a-b' ), array( 'a-b', 'c-d' ) ) );
		$this->assertFalse( Dictionary::same( array( 'a-b' ), array() ) );
	}
}
