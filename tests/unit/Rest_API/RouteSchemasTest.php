<?php
/**
 * Unit tests for the Global, App and Admin route schemas.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\OpenAPI;
use LWTV\Rest_API\Schemas\Admin_Schema;
use LWTV\Rest_API\Schemas\App_Schema;
use LWTV\Rest_API\Schemas\Global_Schema;

class RouteSchemasTest extends TestCase {

	/**
	 * Every route schema the three classes provide.
	 */
	public static function schemas(): array {
		$out = array();
		foreach ( array( 'export', 'imdb', 'list_schema', 'otd', 'what_happened', 'whats_on', 'wikidata' ) as $method ) {
			$out[ 'global ' . $method ] = array( Global_Schema::$method() );
		}
		foreach ( array( 'catalogue', 'availability' ) as $method ) {
			$out[ 'app ' . $method ] = array( App_Schema::$method() );
		}
		foreach ( array( 'settings', 'status', 'tasks', 'jobs', 'typo', 'index_settings', 'dictionary', 'rules', 'rules_test', 'compare', 'analytics', 'dismissals', 'alias', 'search_log', 'search_terms', 'name_check', 'ai_answer' ) as $method ) {
			$out[ 'admin ' . $method ] = array( Admin_Schema::$method() );
		}
		return $out;
	}

	/**
	 * Every documented-only arg list the Global and Admin classes build.
	 */
	public static function documented_args(): array {
		return array(
			'export'         => array( Global_Schema::export_args( array( 'type', 'item', 'tax', 'term' ) ) ),
			'imdb'           => array( Global_Schema::imdb_args() ),
			'list'           => array( Global_Schema::list_args() ),
			'otd'            => array( Global_Schema::otd_args( array( 'type', 'format' ) ) ),
			'what_happened'  => array( Global_Schema::what_happened_args() ),
			'whats_on'       => array( Global_Schema::whats_on_args( array( 'when', 'name' ) ) ),
			'wikidata'       => array( Global_Schema::wikidata_args() ),
			'settings'       => array( Admin_Schema::settings_args() ),
			'job_cancel'     => array( Admin_Schema::job_cancel_args() ),
			'index_settings' => array( Admin_Schema::index_settings_args( 'x' ) ),
			'type_only'      => array( Admin_Schema::type_only_args() ),
			'index_reset'    => array( Admin_Schema::index_key_args( false ) ),
			'index_keep'     => array( Admin_Schema::index_key_args( true ) ),
			'search_log'     => array( Admin_Schema::search_log_args() ),
			'ai_answer'      => array( Admin_Schema::ai_answer_args() ),
		);
	}

	public function test_app_catalogue_schema_lists_airing(): void {
		$properties = App_Schema::catalogue()['properties'];

		$this->assertSame( array( 'schema_version', 'generated_at', 'data_version', 'terms', 'shows', 'airing' ), array_keys( $properties ) );
		$this->assertSame( 'array', $properties['airing']['type'] );
	}

	public function test_app_catalogue_trope_entries_list_the_categories(): void {
		$terms = App_Schema::catalogue()['properties']['terms'];
		$entry = $terms['properties']['tropes']['additionalProperties'];

		$this->assertSame( array( 'slug', 'name', 'category' ), array_keys( $entry['properties'] ) );
		$this->assertSame( \LWTV\CPTs\Shows\Scoring\Trope_Categories::CATEGORIES, $entry['properties']['category']['enum'] );
	}

	public function test_app_catalogue_other_dictionaries_have_no_category(): void {
		$terms = App_Schema::catalogue()['properties']['terms'];

		$this->assertSame( array( 'tropes', 'genres', 'formats', 'countries', 'stations' ), array_keys( $terms['properties'] ) );
		foreach ( array( 'genres', 'formats', 'countries', 'stations' ) as $dict ) {
			$this->assertSame( array( 'slug', 'name' ), array_keys( $terms['properties'][ $dict ]['additionalProperties']['properties'] ), $dict );
		}
	}

	#[DataProvider( 'schemas' )]
	public function test_route_schema_has_title_description_and_shape( array $schema ): void {
		$this->assertSame( 'http://json-schema.org/draft-04/schema#', $schema['$schema'] );
		$this->assertNotSame( '', $schema['title'] );
		$this->assertNotSame( '', $schema['description'] );
		$this->assertTrue( isset( $schema['type'] ) || isset( $schema['anyOf'] ) );

		// Survives normalisation with no boolean `required` left anywhere.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- pure test, no WordPress loaded.
		$this->assertStringNotContainsString( '"required":true', (string) json_encode( OpenAPI::normalize_schema( $schema ) ) );
	}

	#[DataProvider( 'documented_args' )]
	public function test_args_are_described_and_unvalidated( array $args ): void {
		$this->assertNotEmpty( $args );
		foreach ( $args as $name => $arg ) {
			$this->assertNotSame( '', $arg['description'] ?? '', $name );
			$this->assertNull( $arg['sanitize_callback'], $name );
			$this->assertNull( $arg['validate_callback'], $name );
		}
	}

	public function test_admin_body_args_are_never_core_required(): void {
		// The callbacks answer their own field errors; a core `required` would pre-empt them.
		$bodies = array(
			Admin_Schema::settings_args(),
			Admin_Schema::index_settings_args( 'x' ),
			Admin_Schema::type_only_args(),
			Admin_Schema::index_key_args( true ),
			Admin_Schema::search_log_args(),
			Admin_Schema::ai_answer_args(),
		);
		foreach ( $bodies as $args ) {
			foreach ( $args as $name => $arg ) {
				$this->assertArrayNotHasKey( 'required', $arg, $name );
			}
		}
	}

	public function test_describe_keeps_existing_validation(): void {
		$arg = array(
			'required'          => true,
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		);
		$out = Admin_Schema::describe( $arg, 'Name.' );

		$this->assertSame( 'Name.', $out['description'] );
		$this->assertSame( $arg, array_diff_key( $out, array( 'description' => 1 ) ) );
	}

	public function test_described_enforced_args_keep_their_keys(): void {
		$jobs = Admin_Schema::jobs_args(
			array(
				'type' => array(
					'required' => true,
					'type'     => 'string',
				),
				'kind' => array(
					'required' => true,
					'type'     => 'string',
				),
			)
		);
		$this->assertTrue( $jobs['kind']['required'] );
		$this->assertArrayNotHasKey( 'sanitize_callback', $jobs['kind'] );
		$this->assertStringContainsString( 'reindex', $jobs['kind']['description'] );
	}

	public function test_export_args_follow_segments(): void {
		$this->assertSame( array( 'type', 'item' ), array_keys( Global_Schema::export_args( array( 'type', 'item' ) ) ) );
		$this->assertSame( array( 'type' ), array_keys( Global_Schema::otd_args( array( 'type' ) ) ) );
	}
}
