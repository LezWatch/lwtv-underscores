<?php
/**
 * Unit tests for the viewer score aggregates: parsing the PWA's response and
 * planning the meta writes.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\Viewer_Aggregates;

class ViewerAggregatesTest extends TestCase {

	/**
	 * One listed show, with overrides.
	 *
	 * @param array $overrides Keys to replace.
	 *
	 * @return array
	 */
	private function show( array $overrides = array() ): array {
		return array_merge(
			array(
				'show_id'       => 1234,
				'votes'         => 12,
				'average'       => 3.92,
				'low'           => 2,
				'high'          => 8,
				'controversial' => false,
			),
			$overrides
		);
	}

	/**
	 * A response body, as decoded JSON.
	 *
	 * @param array $shows     Listed shows.
	 * @param array $overrides Envelope keys to replace.
	 *
	 * @return array
	 */
	private function body( array $shows, array $overrides = array() ): array {
		return array_merge(
			array(
				'schema_version' => 1,
				'generated_at'   => '2026-12-20T03:04:05Z',
				'floor'          => 5,
				'shows'          => $shows,
			),
			$overrides
		);
	}

	public function test_a_good_body_parses_keyed_by_show_id(): void {
		$parsed = Viewer_Aggregates::parse( $this->body( array( $this->show(), $this->show( array( 'show_id' => 7 ) ) ) ) );

		$this->assertSame( '', $parsed['error'] );
		$this->assertSame( 5, $parsed['floor'] );
		$this->assertSame( array( 1234, 7 ), array_keys( $parsed['shows'] ) );
		$this->assertSame( 3.92, $parsed['shows'][1234]['average'] );
	}

	public function test_a_whole_number_average_parses_as_a_float(): void {
		$parsed = Viewer_Aggregates::parse( $this->body( array( $this->show( array( 'average' => 5 ) ) ) ) );

		$this->assertSame( '', $parsed['error'] );
		$this->assertSame( 5.0, $parsed['shows'][1234]['average'] );
	}

	public function test_no_shows_is_a_good_body(): void {
		$parsed = Viewer_Aggregates::parse( $this->body( array() ) );

		$this->assertSame( '', $parsed['error'] );
		$this->assertSame( array(), $parsed['shows'] );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function bad_bodies(): array {
		$show = array(
			'show_id'       => 1,
			'votes'         => 5,
			'average'       => 3.0,
			'low'           => 1,
			'high'          => 1,
			'controversial' => false,
		);
		$wrap = static function ( array $shows, array $envelope = array() ): array {
			return array_merge(
				array(
					'schema_version' => 1,
					'generated_at'   => '2026-12-20T03:04:05Z',
					'floor'          => 5,
					'shows'          => $shows,
				),
				$envelope
			);
		};

		return array(
			'not an array'        => array( null ),
			'schema 2'            => array( $wrap( array( $show ), array( 'schema_version' => 2 ) ) ),
			'floor under 5'       => array( $wrap( array( $show ), array( 'floor' => 4 ) ) ),
			'floor not an int'    => array( $wrap( array( $show ), array( 'floor' => '5' ) ) ),
			'shows not a list'    => array( $wrap( array( 'a' => $show ) ) ),
			'missing field'       => array( $wrap( array( array_diff_key( $show, array( 'high' => true ) ) ) ) ),
			'string votes'        => array( $wrap( array( array_merge( $show, array( 'votes' => '5' ) ) ) ) ),
			'average 0'           => array( $wrap( array( array_merge( $show, array( 'average' => 0 ) ) ) ) ),
			'average 6'           => array( $wrap( array( array_merge( $show, array( 'average' => 6 ) ) ) ) ),
			'votes below floor'   => array( $wrap( array( array_merge( $show, array( 'votes' => 4 ) ) ) ) ),
			'show id 0'           => array( $wrap( array( array_merge( $show, array( 'show_id' => 0 ) ) ) ) ),
			'low over votes'      => array( $wrap( array( array_merge( $show, array( 'low' => 6 ) ) ) ) ),
			'controversial a 1'   => array( $wrap( array( array_merge( $show, array( 'controversial' => 1 ) ) ) ) ),
			'show listed twice'   => array( $wrap( array( $show, $show ) ) ),
		);
	}

	/**
	 * @param mixed $body Decoded body.
	 */
	#[DataProvider( 'bad_bodies' )]
	public function test_a_bad_body_is_an_error( $body ): void {
		$parsed = Viewer_Aggregates::parse( $body );

		$this->assertNotSame( '', $parsed['error'] );
		$this->assertSame( array(), $parsed['shows'] );
	}

	public function test_min_votes_is_never_below_five(): void {
		$this->assertSame( 5, Viewer_Aggregates::min_votes( 4 ) );
		$this->assertSame( 5, Viewer_Aggregates::min_votes( '' ) );
		$this->assertSame( 5, Viewer_Aggregates::min_votes( 'garbled' ) );
		$this->assertSame( 5, Viewer_Aggregates::min_votes( null ) );
		$this->assertSame( 10, Viewer_Aggregates::min_votes( '10' ) );
		$this->assertSame( 12, Viewer_Aggregates::min_votes( 12 ) );
	}

	public function test_plan_publishes_at_or_above_the_minimum(): void {
		$shows = Viewer_Aggregates::parse(
			$this->body(
				array(
					$this->show( array( 'show_id' => 1, 'votes' => 10 ) ),
					$this->show( array( 'show_id' => 2, 'votes' => 11 ) ),
					$this->show( array( 'show_id' => 3, 'votes' => 9, 'high' => 7 ) ),
				)
			)
		)['shows'];

		$plan = Viewer_Aggregates::plan( $shows, 10, array( 1, 2, 3 ), array() );

		$this->assertSame( array( 1, 2 ), array_keys( $plan['publish'] ) );
		$this->assertSame( array( 'score' => 3.92, 'votes' => 10 ), $plan['publish'][1] );
		$this->assertSame( array( 3 ), $plan['unpublish'] );
	}

	public function test_plan_stores_the_split_for_every_listed_show(): void {
		$shows = Viewer_Aggregates::parse(
			$this->body(
				array(
					$this->show( array( 'show_id' => 1, 'votes' => 10, 'controversial' => true, 'low' => 4, 'high' => 5 ) ),
					$this->show( array( 'show_id' => 3, 'votes' => 6, 'high' => 4 ) ),
				)
			)
		)['shows'];

		$plan = Viewer_Aggregates::plan( $shows, 10, array( 1, 3 ), array() );

		$this->assertSame(
			array(
				1 => array( 'low' => 4, 'high' => 5, 'controversial' => true ),
				3 => array( 'low' => 2, 'high' => 4, 'controversial' => false ),
			),
			$plan['split']
		);
	}

	public function test_plan_clears_shows_that_dropped_out(): void {
		$shows = Viewer_Aggregates::parse( $this->body( array( $this->show( array( 'show_id' => 1 ) ) ) ) )['shows'];

		// 5 and 6 had viewer meta from an earlier pull; neither is listed now.
		$plan = Viewer_Aggregates::plan( $shows, 10, array( 1, 5, 6 ), array( 1, 5, 6 ) );

		$this->assertSame( array( 1 ), array_keys( $plan['publish'] ) );
		$this->assertSame( array( 5, 6 ), $plan['unpublish'] );
		$this->assertSame( array( 5, 6 ), $plan['clear_split'] );
	}

	public function test_plan_skips_ids_that_are_not_published_shows(): void {
		$shows = Viewer_Aggregates::parse(
			$this->body(
				array(
					$this->show( array( 'show_id' => 1 ) ),
					$this->show( array( 'show_id' => 99 ) ),
				)
			)
		)['shows'];

		$plan = Viewer_Aggregates::plan( $shows, 10, array( 1 ), array() );

		$this->assertSame( array( 1 ), array_keys( $plan['publish'] ) );
		$this->assertSame( array( 1 ), array_keys( $plan['split'] ) );
		$this->assertSame( array(), $plan['unpublish'] );
	}

	public function test_plan_with_no_shows_clears_everything_that_had_meta(): void {
		$plan = Viewer_Aggregates::plan( array(), 10, array( 1, 2 ), array( 2 ) );

		$this->assertSame( array(), $plan['publish'] );
		$this->assertSame( array( 2 ), $plan['unpublish'] );
		$this->assertSame( array( 2 ), $plan['clear_split'] );
	}
}
