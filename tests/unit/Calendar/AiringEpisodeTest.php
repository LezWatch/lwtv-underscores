<?php
/**
 * Unit tests for normalizing a TVMaze episode lookup into an airing row.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Calendar;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LWTV\Calendar\Build\Airing_Episode;

class AiringEpisodeTest extends TestCase {

	/**
	 * The Dig 1x01 answer from /episodes/3695782?embed=show, trimmed.
	 *
	 * @param array $overrides Top-level keys to replace.
	 * @param array $show      Embedded show keys to replace.
	 *
	 * @return array
	 */
	private function dig( array $overrides = array(), array $show = array() ): array {
		return array_merge(
			array(
				'id'        => 3695782,
				'name'      => 'Pilot',
				'season'    => 1,
				'number'    => 1,
				'airdate'   => '2026-11-23',
				'airtime'   => '',
				'airstamp'  => '2026-11-23T17:00:00+00:00',
				'_embedded' => array(
					'show' => array_merge(
						array(
							'id'         => 84536,
							'network'    => null,
							'webChannel' => array(
								'name'    => 'Peacock',
								'country' => array( 'timezone' => 'America/New_York' ),
							),
						),
						$show
					),
				),
			),
			$overrides
		);
	}

	public function test_normalizes_streaming_episode(): void {
		$this->assertSame(
			array(
				'episode_id'     => 3695782,
				'tvmaze_show_id' => 84536,
				'show_name'      => 'Dig',
				'airdate'        => '2026-11-23',
				'airstamp'       => '2026-11-23T17:00:00+00:00',
				'has_time'       => false,
				'web_channel'    => true,
				'season'         => 1,
				'number'         => 1,
				'title'          => 'Pilot',
				'show_tz'        => 'America/New_York',
			),
			Airing_Episode::normalize( $this->dig(), 'Dig' )
		);
	}

	public function test_normalizes_broadcast_episode(): void {
		$row = Airing_Episode::normalize(
			$this->dig(
				array( 'airtime' => '21:00' ),
				array(
					'network'    => array(
						'name'    => 'BBC One',
						'country' => array( 'timezone' => 'Europe/London' ),
					),
					'webChannel' => null,
				)
			),
			'Dig'
		);

		$this->assertTrue( $row['has_time'] );
		$this->assertFalse( $row['web_channel'] );
		$this->assertSame( 'Europe/London', $row['show_tz'] );
	}

	public function test_null_season_and_number_stay_null(): void {
		$row = Airing_Episode::normalize(
			$this->dig(
				array(
					'season' => null,
					'number' => null,
				)
			),
			'Dig'
		);

		$this->assertNull( $row['season'] );
		$this->assertNull( $row['number'] );
	}

	public function test_numeric_strings_become_ints(): void {
		$row = Airing_Episode::normalize(
			$this->dig(
				array(
					'season' => '2',
					'number' => '7',
				)
			),
			'Dig'
		);

		$this->assertSame( 2, $row['season'] );
		$this->assertSame( 7, $row['number'] );
	}

	public function test_non_string_title_becomes_null(): void {
		$this->assertNull( Airing_Episode::normalize( $this->dig( array( 'name' => null ) ), 'Dig' )['title'] );
	}

	/**
	 * Lookups missing something the row needs.
	 *
	 * @return array
	 */
	public static function broken(): array {
		return array(
			'no id'          => array( array( 'id' => null ), array() ),
			'no show id'     => array( array(), array( 'id' => null ) ),
			'bad airdate'    => array( array( 'airdate' => '2026-13-40' ), array() ),
			'empty airstamp' => array( array( 'airstamp' => '' ), array() ),
			'bad airstamp'   => array( array( 'airstamp' => 'soon' ), array() ),
		);
	}

	/**
	 * @param array $overrides Top-level keys to replace.
	 * @param array $show      Embedded show keys to replace.
	 */
	#[DataProvider( 'broken' )]
	public function test_missing_required_fields_returns_null( array $overrides, array $show ): void {
		$this->assertNull( Airing_Episode::normalize( $this->dig( $overrides, $show ), 'Dig' ) );
	}

	public function test_no_embed_returns_null(): void {
		$json = $this->dig();
		unset( $json['_embedded'] );

		$this->assertNull( Airing_Episode::normalize( $json, 'Dig' ) );
	}

	public function test_webchannel_without_country_gives_empty_tz(): void {
		$row = Airing_Episode::normalize(
			$this->dig(
				array(),
				array(
					'webChannel' => array(
						'name'    => 'Netflix',
						'country' => null,
					),
				)
			),
			'Dig'
		);

		$this->assertTrue( $row['web_channel'] );
		$this->assertSame( '', $row['show_tz'] );
	}
}
