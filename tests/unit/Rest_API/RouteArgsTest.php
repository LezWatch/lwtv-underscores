<?php
/**
 * Unit tests for the REST route args helper.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\Route_Args;

class RouteArgsTest extends TestCase {

	public function test_documented_arg_opts_out_of_core_validation(): void {
		$arg = Route_Args::documented( 'string', 'Statistics group.' );

		// array_key_exists, not isset: core only skips rest_parse_request_arg
		// when the key is present and empty.
		$this->assertArrayHasKey( 'sanitize_callback', $arg );
		$this->assertNull( $arg['sanitize_callback'] );
		$this->assertArrayHasKey( 'validate_callback', $arg );
		$this->assertNull( $arg['validate_callback'] );
		$this->assertSame( 'string', $arg['type'] );
		$this->assertSame( 'Statistics group.', $arg['description'] );
	}

	public function test_documented_arg_keeps_schema_keywords(): void {
		$arg = Route_Args::documented(
			'string',
			'Format.',
			array(
				'enum'    => array( 'simple', 'complex' ),
				'default' => 'simple',
			)
		);

		$this->assertSame( array( 'simple', 'complex' ), $arg['enum'] );
		$this->assertSame( 'simple', $arg['default'] );
	}

	public function test_extras_cannot_reenable_validation(): void {
		$arg = Route_Args::documented(
			'string',
			'Format.',
			array(
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => 'rest_validate_request_arg',
			)
		);

		$this->assertNull( $arg['sanitize_callback'] );
		$this->assertNull( $arg['validate_callback'] );
	}

	public function test_path_param_is_required(): void {
		$arg = Route_Args::path( 'string', 'Statistics group.' );

		$this->assertTrue( $arg['required'] );
		$this->assertNull( $arg['sanitize_callback'] );
	}

	public function test_enforced_arg_leaves_core_validation_on(): void {
		$arg = Route_Args::enforced( 'integer', 'Post ID.', array( 'minimum' => 1 ) );

		$this->assertArrayNotHasKey( 'sanitize_callback', $arg );
		$this->assertArrayNotHasKey( 'validate_callback', $arg );
		$this->assertSame( 1, $arg['minimum'] );
	}

	public function test_enforced_arg_keeps_explicit_callbacks(): void {
		$arg = Route_Args::enforced( 'string', 'Name.', array( 'sanitize_callback' => 'sanitize_text_field' ) );

		$this->assertSame( 'sanitize_text_field', $arg['sanitize_callback'] );
	}
}
