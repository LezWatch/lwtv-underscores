<?php
/**
 * Unit tests for the To Add "Already Exists" value.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Plugins\Gravity_Forms;

use PHPUnit\Framework\TestCase;
use LWTV\Plugins\Gravity_Forms\Build\Already_Exists;

class AlreadyExistsTest extends TestCase {

	public function test_header_and_values(): void {
		$this->assertSame( 'Already Exists', Already_Exists::HEADER );
		$this->assertSame( 'Yes', Already_Exists::YES );
		$this->assertSame( 'No', Already_Exists::NO );
	}

	public function test_edit_suggestion_is_always_yes(): void {
		$this->assertSame( 'Yes', Already_Exists::for_edit() );
	}

	public function test_new_content_is_yes_when_the_show_is_live(): void {
		$this->assertSame( 'Yes', Already_Exists::for_new_content( array( 12 ) ) );
	}

	public function test_new_content_is_no_when_the_show_is_not_live(): void {
		$this->assertSame( 'No', Already_Exists::for_new_content( array() ) );
	}

	public function test_non_positive_ids_do_not_count(): void {
		$this->assertSame( 'No', Already_Exists::for_new_content( array( 0, -3 ) ) );
	}
}
