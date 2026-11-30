<?php
/**
 * Unit tests for the Search Rules export file.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Meilisearch;

use PHPUnit\Framework\TestCase;
use LWTV\Meilisearch\Build\Rules_Export;

class RulesExportTest extends TestCase {

	private const SYNONYMS = array(
		'two_way' => array( array( 'tlw', 'the l word' ) ),
		'one_way' => array(
			array(
				'from' => 'faq',
				'to'   => array( 'frequently asked questions' ),
			),
		),
	);

	public function test_export_is_synonyms_only(): void {
		$file = Rules_Export::export( self::SYNONYMS );

		$this->assertSame( array( 'version', 'synonyms' ), array_keys( $file ) );
		$this->assertSame( 1, $file['version'] );
		$this->assertSame( self::SYNONYMS, $file['synonyms'] );
	}

	public function test_parse_round_trips_export(): void {
		$file = json_decode( (string) json_encode( Rules_Export::export( self::SYNONYMS ) ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- No WP in unit tests.

		$this->assertSame(
			array(
				'synonyms' => self::SYNONYMS,
				'ignored'  => array(),
			),
			Rules_Export::parse( $file )
		);
	}

	public function test_parse_takes_synonyms_from_a_combined_file_and_names_the_dictionary_ignored(): void {
		$parsed = Rules_Export::parse(
			array(
				'version'    => 1,
				'synonyms'   => self::SYNONYMS,
				'dictionary' => array( 'sci-fi', '9-1-1' ),
			)
		);

		$this->assertSame( self::SYNONYMS, $parsed['synonyms'] );
		$this->assertSame( array( 'dictionary' => 2 ), $parsed['ignored'] );
	}

	public function test_parse_ignores_an_empty_dictionary_quietly(): void {
		$parsed = Rules_Export::parse(
			array(
				'synonyms'   => self::SYNONYMS,
				'dictionary' => array(),
			)
		);

		$this->assertSame( array(), $parsed['ignored'] );
	}

	public function test_parse_ignores_a_malformed_dictionary_without_rejecting_the_synonyms(): void {
		$parsed = Rules_Export::parse(
			array(
				'synonyms'   => self::SYNONYMS,
				'dictionary' => 'x',
			)
		);

		$this->assertSame( self::SYNONYMS, $parsed['synonyms'] );
		$this->assertSame( array(), $parsed['ignored'] );
	}

	public function test_parse_accepts_bare_synonyms(): void {
		$parsed = Rules_Export::parse( array( 'two_way' => self::SYNONYMS['two_way'] ) );

		$this->assertSame(
			array(
				'two_way' => self::SYNONYMS['two_way'],
				'one_way' => array(),
			),
			$parsed['synonyms']
		);
		$this->assertSame( array(), $parsed['ignored'] );
	}

	public function test_parse_rejects_non_rules(): void {
		$this->assertNull( Rules_Export::parse( null ) );
		$this->assertNull( Rules_Export::parse( array( 1, 2 ) ) );
		$this->assertNull( Rules_Export::parse( 'x' ) );
		$this->assertNull( Rules_Export::parse( array( 'synonyms' => array( 'two_way' => 'x' ) ) ) );
		$this->assertNull( Rules_Export::parse( array( 'foo' => 1 ) ) );
		$this->assertNull( Rules_Export::parse( array( 'dictionary' => array( 'sci-fi' ) ) ) );
	}
}
