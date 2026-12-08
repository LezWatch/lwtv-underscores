<?php
/**
 * Unit tests for the /stats/ args and schema.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Schemas\Stats_Schema;

class StatsSchemaTest extends TestCase {

	/**
	 * Branch keys the schema should have: group/format for groups with
	 * formats, the group alone for the rest.
	 */
	private function expected_branches(): array {
		$keys = array();
		foreach ( Stats_Schema::TYPES as $type ) {
			if ( isset( Stats_Schema::FORMATS[ $type ] ) ) {
				foreach ( Stats_Schema::FORMATS[ $type ] as $format ) {
					$keys[] = $type . '/' . $format;
				}
			} else {
				$keys[] = $type;
			}
		}
		sort( $keys );
		return $keys;
	}

	public function test_every_type_and_format_has_a_response_branch(): void {
		$branches = array_keys( Stats_Schema::branches() );
		sort( $branches );

		$this->assertSame( $this->expected_branches(), $branches );
	}

	public function test_every_formats_group_is_a_type(): void {
		foreach ( array_keys( Stats_Schema::FORMATS ) as $type ) {
			$this->assertContains( $type, Stats_Schema::TYPES );
		}
	}

	public function test_schema_titles_branches_in_any_of(): void {
		$schema = Stats_Schema::schema();
		$titles = array_column( $schema['anyOf'], 'title' );
		sort( $titles );

		$this->assertSame( 'Statistics', $schema['title'] );
		$this->assertSame( $this->expected_branches(), $titles );
	}

	public function test_format_enum_is_every_format_once(): void {
		$args = Stats_Schema::args( array( 'type', 'format' ) );
		$enum = $args['format']['enum'];

		$this->assertSame( count( $enum ), count( array_unique( $enum ) ) );
		foreach ( Stats_Schema::FORMATS as $formats ) {
			foreach ( $formats as $format ) {
				$this->assertContains( $format, $enum );
			}
		}
	}

	public function test_args_follow_the_route_segments(): void {
		$this->assertSame( array(), Stats_Schema::args( array() ) );
		$this->assertSame( array( 'type' ), array_keys( Stats_Schema::args( array( 'type' ) ) ) );

		// Without a {page} segment, page is the ?page= query arg, defaulting to 1.
		$two = Stats_Schema::args( array( 'type', 'format' ) );
		$this->assertSame( 1, $two['page']['default'] );
		$this->assertArrayNotHasKey( 'required', $two['page'] );

		$three = Stats_Schema::args( array( 'type', 'format', 'page' ) );
		$this->assertTrue( $three['page']['required'] );
		$this->assertArrayNotHasKey( 'default', $three['page'] );
	}

	/**
	 * #816: complex entries are keyed by slug, with the title inside as `name`.
	 */
	public function test_complex_entries_carry_their_name(): void {
		$branches = Stats_Schema::branches();
		foreach ( array( 'characters', 'actors', 'shows' ) as $type ) {
			$branch = $branches[ $type . '/complex' ];
			$entry  = $branch['additionalProperties']['properties'];

			$this->assertSame( 'name', array_key_first( $entry ), $type );
			$this->assertSame( 'string', $entry['name']['type'], $type );
			$this->assertStringContainsString( 'slug', $branch['description'], $type );
		}
	}

	public function test_args_never_turn_on_core_validation(): void {
		foreach ( Stats_Schema::args( array( 'type', 'format', 'page' ) ) as $arg ) {
			$this->assertNull( $arg['sanitize_callback'] );
			$this->assertNull( $arg['validate_callback'] );
		}
	}
}
