<?php
/**
 * Unit tests for the BYQ (last death, on this day, when died) schemas.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Schemas\BYQ_Schema;

class ByqSchemaTest extends TestCase {

	public function test_each_route_schema_is_titled(): void {
		$this->assertSame( 'Last Death', BYQ_Schema::last_death()['title'] );
		$this->assertSame( 'On This Day', BYQ_Schema::on_this_day()['title'] );
		$this->assertSame( 'When Died', BYQ_Schema::when_died()['title'] );
	}

	public function test_on_this_day_documents_month_first(): void {
		$this->assertStringContainsString( 'MM-DD', BYQ_Schema::on_this_day_args()['date']['description'] );
	}

	public function test_path_args_are_required_and_unvalidated(): void {
		foreach ( array( BYQ_Schema::on_this_day_args(), BYQ_Schema::when_died_args() ) as $args ) {
			foreach ( $args as $arg ) {
				$this->assertTrue( $arg['required'] );
				$this->assertNull( $arg['sanitize_callback'] );
				$this->assertNull( $arg['validate_callback'] );
			}
		}
	}
}
