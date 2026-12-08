<?php
/**
 * Unit tests for the /this-year/ args and schema.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\This_Year_JSON;
use LWTV\Rest_API\Schemas\This_Year_Schema;

class ThisYearSchemaTest extends TestCase {

	public static function setUpBeforeClass(): void {
		// Only the SLICES constant is read; loading the class runs no WordPress code.
		require_once __DIR__ . '/../../../plugins/lwtv-plugin/php/rest-api/class-this-year-json.php';
	}

	public function test_slices_match_the_endpoint(): void {
		$this->assertSame( array_keys( This_Year_JSON::SLICES ), This_Year_Schema::SLICES );
	}

	public function test_every_type_has_a_branch(): void {
		$types = array_merge( This_Year_Schema::COUNT_TYPES, This_Year_Schema::SLICES );

		$this->assertSame( $types, array_keys( This_Year_Schema::branches() ) );
		$this->assertSame( $types, $this->type_enum() );
		$this->assertSame( $types, array_column( This_Year_Schema::schema()['anyOf'], 'title' ) );
	}

	public function test_args_follow_the_route_segments(): void {
		$this->assertSame( array(), This_Year_Schema::args( array() ) );
		$this->assertSame( array( 'year' ), array_keys( This_Year_Schema::args( array( 'year' ) ) ) );
		$this->assertSame( array( 'type', 'year' ), array_keys( This_Year_Schema::args( array( 'type', 'year' ) ) ) );

		foreach ( This_Year_Schema::args( array( 'type', 'year' ) ) as $arg ) {
			$this->assertTrue( $arg['required'] );
			$this->assertNull( $arg['sanitize_callback'] );
		}
	}

	private function type_enum(): array {
		return This_Year_Schema::args( array( 'type' ) )['type']['enum'];
	}
}
