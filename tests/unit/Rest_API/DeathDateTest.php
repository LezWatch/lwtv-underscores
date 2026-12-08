<?php
/**
 * Unit tests for the BYQ death-date parser.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\Death_Date;

class DeathDateTest extends TestCase {

	public function test_parses_acf_raw_ymd(): void {
		$this->assertSame(
			array(
				'year'  => 2016,
				'month' => 1,
				'day'   => 5,
			),
			Death_Date::parse( '20160105' )
		);
	}

	public function test_parses_legacy_y_m_d(): void {
		$this->assertSame(
			array(
				'year'  => 2016,
				'month' => 3,
				'day'   => 3,
			),
			Death_Date::parse( '2016-03-03' )
		);
	}

	public function test_both_formats_give_the_same_result(): void {
		$this->assertSame( Death_Date::parse( '2018-12-24' ), Death_Date::parse( '20181224' ) );
	}

	public function test_accepts_a_real_leap_day(): void {
		$this->assertSame(
			array(
				'year'  => 2016,
				'month' => 2,
				'day'   => 29,
			),
			Death_Date::parse( '20160229' )
		);
	}

	public function test_rejects_empty(): void {
		$this->assertNull( Death_Date::parse( '' ) );
		$this->assertNull( Death_Date::parse( null ) );
	}

	#[DataProvider( 'provide_malformed' )]
	public function test_rejects_malformed( $raw ): void {
		$this->assertNull( Death_Date::parse( $raw ) );
	}

	public static function provide_malformed(): array {
		return array(
			'garbage'          => array( 'not a date' ),
			'impossible date'  => array( '20160231' ),
			'impossible dash'  => array( '2016-02-31' ),
			'not a leap year'  => array( '20170229' ),
			'month 13'         => array( '20161305' ),
			'day zero'         => array( '20160100' ),
			'too short'        => array( '2016015' ),
			'too long'         => array( '201601051' ),
			'slashes'          => array( '2016/01/05' ),
			'mixed separators' => array( '2016-0105' ),
			'trailing time'    => array( '2016-01-05 12:00' ),
			'array'            => array( array( '20160105' ) ),
			'integer'          => array( 20160105 ),
		);
	}

	public function test_timestamp_is_8pm_local_on_the_death_day(): void {
		$this->assertSame( mktime( 20, 0, 0, 1, 5, 2016 ), Death_Date::timestamp( '20160105' ) );
		$this->assertSame( mktime( 20, 0, 0, 1, 5, 2016 ), Death_Date::timestamp( '2016-01-05' ) );
	}

	public function test_timestamp_is_null_for_malformed(): void {
		$this->assertNull( Death_Date::timestamp( '20160231' ) );
		$this->assertNull( Death_Date::timestamp( '' ) );
	}
}
