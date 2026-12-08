<?php
/**
 * Unit tests for the /stats/{actors,characters,shows}/complex keying.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\Complex_Entries;

class ComplexEntriesTest extends TestCase {

	public function test_posts_sharing_a_title_both_survive(): void {
		$keyed = Complex_Entries::keyed(
			array(
				array(
					'slug'   => 'sam-smith',
					'name'   => 'Sam Smith',
					'fields' => array( 'id' => 10 ),
				),
				array(
					'slug'   => 'sam-smith-2',
					'name'   => 'Sam Smith',
					'fields' => array( 'id' => 11 ),
				),
			)
		);

		$this->assertSame(
			array(
				'sam-smith'   => array(
					'name' => 'Sam Smith',
					'id'   => 10,
				),
				'sam-smith-2' => array(
					'name' => 'Sam Smith',
					'id'   => 11,
				),
			),
			$keyed
		);
	}

	public function test_name_comes_first_and_field_order_is_kept(): void {
		$keyed = Complex_Entries::keyed(
			array(
				array(
					'slug'   => 'the-l-word',
					'name'   => 'The L Word',
					'fields' => array(
						'id'  => 5,
						'url' => 'https://example.test/show/the-l-word/',
					),
				),
			)
		);

		$this->assertSame( array( 'name', 'id', 'url' ), array_keys( $keyed['the-l-word'] ) );
	}

	public function test_empty_slug_falls_back_to_the_id(): void {
		$keyed = Complex_Entries::keyed(
			array(
				array(
					'slug'   => '',
					'name'   => 'Untitled',
					'fields' => array( 'id' => 42 ),
				),
			)
		);

		$this->assertSame( array( '42' ), array_map( 'strval', array_keys( $keyed ) ) );
		$this->assertSame( 'Untitled', $keyed[42]['name'] );
	}

	public function test_a_repeated_slug_never_overwrites(): void {
		$keyed = Complex_Entries::keyed(
			array(
				array(
					'slug'   => 'alex',
					'name'   => 'Alex',
					'fields' => array( 'id' => 1 ),
				),
				array(
					'slug'   => 'alex',
					'name'   => 'Alex',
					'fields' => array( 'id' => 7 ),
				),
			)
		);

		$this->assertCount( 2, $keyed );
		$this->assertSame( 1, $keyed['alex']['id'] );
		$this->assertSame( 7, $keyed['alex-7']['id'], 'A repeat is suffixed with its post ID.' );
	}

	public function test_no_posts_is_an_empty_array(): void {
		$this->assertSame( array(), Complex_Entries::keyed( array() ) );
	}
}
