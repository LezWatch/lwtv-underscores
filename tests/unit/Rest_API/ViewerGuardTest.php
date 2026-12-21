<?php
/**
 * Unit tests for the viewer score hold guard: which new scores are held for
 * an editor, which are published, and when an approval is valid.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\Viewer_Guard;

class ViewerGuardTest extends TestCase {

	const PULL = 1000;

	/**
	 * A plan from Viewer_Aggregates::plan() that publishes one show.
	 *
	 * @param float $score New score.
	 * @param int   $votes New votes.
	 *
	 * @return array
	 */
	private function plan( float $score, int $votes ): array {
		return array(
			'publish'     => array(
				7 => array(
					'score' => $score,
					'votes' => $votes,
				),
			),
			'unpublish'   => array(),
			'split'       => array(
				7 => array(
					'low'           => 9,
					'high'          => 8,
					'controversial' => false,
				),
			),
			'clear_split' => array(),
		);
	}

	/**
	 * Published meta for show 7.
	 *
	 * @param mixed $score Published score.
	 * @param mixed $votes Published votes.
	 *
	 * @return array
	 */
	private function current( $score = 4.0, $votes = 20 ): array {
		return array(
			7 => array(
				'score' => $score,
				'votes' => $votes,
			),
		);
	}

	/**
	 * Default limits.
	 *
	 * @return array
	 */
	private function defaults(): array {
		return Viewer_Guard::limits( '', '', Viewer_Guard::DEFAULT_DELTA, Viewer_Guard::DEFAULT_VOTES );
	}

	public function test_holds_a_big_swing_on_a_small_show(): void {
		$result = Viewer_Guard::decide( $this->plan( 3.1, 22 ), $this->current(), array(), array( 7 => $this->defaults() ), self::PULL );

		$this->assertSame(
			array(
				'score'     => 3.1,
				'votes'     => 22,
				'pull'      => self::PULL,
				'was_score' => 4.0,
				'was_votes' => 20,
			),
			$result['hold'][7]
		);
		$this->assertArrayNotHasKey( 7, $result['publish'] );
		$this->assertSame( array( 7 ), $result['newly_held'] );
		$this->assertSame( array(), $result['release'] );
	}

	public function test_a_show_missing_from_limits_uses_the_defaults(): void {
		$result = Viewer_Guard::decide( $this->plan( 3.1, 22 ), $this->current(), array(), array(), self::PULL );

		$this->assertArrayHasKey( 7, $result['hold'] );
	}

	public function test_exactly_the_delta_publishes(): void {
		$result = Viewer_Guard::decide( $this->plan( 3.5, 22 ), $this->current(), array(), array( 7 => $this->defaults() ), self::PULL );

		$this->assertArrayHasKey( 7, $result['publish'] );
		$this->assertSame( array(), $result['hold'] );
	}

	public function test_at_the_vote_limit_publishes(): void {
		$result = Viewer_Guard::decide( $this->plan( 3.0, 50 ), $this->current(), array(), array( 7 => $this->defaults() ), self::PULL );

		$this->assertArrayHasKey( 7, $result['publish'] );
		$this->assertSame( array(), $result['hold'] );
	}

	public function test_a_first_score_is_never_held(): void {
		$result = Viewer_Guard::decide( $this->plan( 1.5, 12 ), $this->current( '', '' ), array(), array( 7 => $this->defaults() ), self::PULL );

		$this->assertArrayHasKey( 7, $result['publish'] );
		$this->assertSame( array(), $result['hold'] );
	}

	public function test_a_zero_vote_limit_never_holds(): void {
		$limits = array(
			7 => array(
				'delta' => 0.5,
				'votes' => 0,
			),
		);
		$result = Viewer_Guard::decide( $this->plan( 1.0, 12 ), $this->current(), array(), $limits, self::PULL );

		$this->assertArrayHasKey( 7, $result['publish'] );
	}

	public function test_per_show_limits_override_defaults(): void {
		$wide = array( 7 => Viewer_Guard::limits( '1.0', '', Viewer_Guard::DEFAULT_DELTA, Viewer_Guard::DEFAULT_VOTES ) );

		$this->assertArrayHasKey( 7, Viewer_Guard::decide( $this->plan( 3.2, 22 ), $this->current(), array(), $wide, self::PULL )['publish'] );
		$this->assertArrayHasKey( 7, Viewer_Guard::decide( $this->plan( 3.2, 22 ), $this->current(), array(), array( 7 => $this->defaults() ), self::PULL )['hold'] );
	}

	public function test_a_close_score_releases_an_old_hold(): void {
		$held   = array(
			7 => array(
				'score'     => 3.1,
				'votes'     => 22,
				'pull'      => 900,
				'was_score' => 4.0,
				'was_votes' => 20,
			),
		);
		$result = Viewer_Guard::decide( $this->plan( 3.8, 24 ), $this->current(), $held, array( 7 => $this->defaults() ), self::PULL );

		$this->assertArrayHasKey( 7, $result['publish'] );
		$this->assertSame( array( 7 ), $result['release'] );
	}

	public function test_unpublish_releases_a_hold(): void {
		$plan              = $this->plan( 3.1, 22 );
		$plan['publish']   = array();
		$plan['unpublish'] = array( 7 );
		$held              = array(
			7 => array(
				'score'     => 3.1,
				'votes'     => 22,
				'pull'      => 900,
				'was_score' => 4.0,
				'was_votes' => 20,
			),
		);

		$result = Viewer_Guard::decide( $plan, $this->current(), $held, array(), self::PULL );

		$this->assertSame( array( 7 ), $result['release'] );
		$this->assertSame( array( 7 ), $result['unpublish'] );
		$this->assertSame( array(), $result['hold'] );
	}

	public function test_a_repeat_hold_is_not_newly_held(): void {
		$held = array(
			7 => array(
				'score'     => 3.1,
				'votes'     => 22,
				'pull'      => 900,
				'was_score' => 4.0,
				'was_votes' => 20,
			),
		);

		$same = Viewer_Guard::decide( $this->plan( 3.1, 22 ), $this->current(), $held, array(), self::PULL );
		$this->assertArrayHasKey( 7, $same['hold'] );
		$this->assertSame( self::PULL, $same['hold'][7]['pull'] );
		$this->assertSame( array(), $same['newly_held'] );

		$changed = Viewer_Guard::decide( $this->plan( 3.0, 23 ), $this->current(), $held, array(), self::PULL );
		$this->assertSame( array( 7 ), $changed['newly_held'] );
	}

	public function test_string_meta_from_wordpress_is_read(): void {
		$result = Viewer_Guard::decide( $this->plan( 3.1, 22 ), $this->current( '4', '20' ), array(), array(), self::PULL );

		$this->assertSame( 4.0, $result['hold'][7]['was_score'] );
		$this->assertSame( 20, $result['hold'][7]['was_votes'] );
	}

	public function test_split_and_clear_split_pass_through(): void {
		$plan                = $this->plan( 3.1, 22 );
		$plan['clear_split'] = array( 9 );

		$result = Viewer_Guard::decide( $plan, $this->current(), array(), array(), self::PULL );

		$this->assertSame( $plan['split'], $result['split'] );
		$this->assertSame( array( 9 ), $result['clear_split'] );
	}

	public function test_can_approve(): void {
		$held = array(
			'score'     => 3.10,
			'votes'     => 22,
			'pull'      => self::PULL,
			'was_score' => 4.0,
			'was_votes' => 20,
		);

		$this->assertTrue( Viewer_Guard::can_approve( $held, self::PULL, '3.1' ) );
		$this->assertFalse( Viewer_Guard::can_approve( $held, 999, '3.1' ) );
		$this->assertFalse( Viewer_Guard::can_approve( $held, self::PULL, '3.2' ) );
		$this->assertFalse( Viewer_Guard::can_approve( null, self::PULL, '3.1' ) );
		$this->assertFalse( Viewer_Guard::can_approve( '', self::PULL, '3.1' ) );
	}

	/**
	 * @return array<string, array{mixed, ?float}>
	 */
	public static function deltas(): array {
		return array(
			'blank'   => array( '', null ),
			'null'    => array( null, null ),
			'garbled' => array( 'x', null ),
			'tiny'    => array( '0.05', 0.1 ),
			'huge'    => array( '9', 4.0 ),
			'rounded' => array( '0.75', 0.8 ),
			'float'   => array( 0.5, 0.5 ),
		);
	}

	#[DataProvider( 'deltas' )]
	public function test_delta( $value, ?float $expected ): void {
		$this->assertSame( $expected, Viewer_Guard::delta( $value ) );
	}

	/**
	 * @return array<string, array{mixed, ?int}>
	 */
	public static function vote_limits(): array {
		return array(
			'blank'    => array( '', null ),
			'garbled'  => array( 'abc', null ),
			'negative' => array( '-1', null ),
			'zero'     => array( '0', 0 ),
			'thirty'   => array( '30', 30 ),
			'int'      => array( 50, 50 ),
		);
	}

	#[DataProvider( 'vote_limits' )]
	public function test_vote_limit( $value, ?int $expected ): void {
		$this->assertSame( $expected, Viewer_Guard::vote_limit( $value ) );
	}

	public function test_limits_fall_back_to_defaults(): void {
		$this->assertSame(
			array(
				'delta' => 0.5,
				'votes' => 50,
			),
			Viewer_Guard::limits( 'garbled', '', 0.5, 50 )
		);
		$this->assertSame(
			array(
				'delta' => 1.5,
				'votes' => 0,
			),
			Viewer_Guard::limits( '1.5', '0', 0.5, 50 )
		);
	}

	public function test_newly_controversial(): void {
		$split = array(
			1 => array(
				'low'           => 4,
				'high'          => 4,
				'controversial' => true,
			),
			2 => array(
				'low'           => 4,
				'high'          => 4,
				'controversial' => true,
			),
			3 => array(
				'low'           => 1,
				'high'          => 9,
				'controversial' => false,
			),
		);

		$this->assertSame(
			array( 1 ),
			Viewer_Guard::newly_controversial(
				$split,
				array(
					1 => '',
					2 => '1',
					3 => '',
				)
			)
		);
	}

	public function test_repeat_approval(): void {
		$this->assertTrue( Viewer_Guard::repeat_approval( '', '3.1', '3.10' ) );
		$this->assertFalse( Viewer_Guard::repeat_approval( '', '4.0', '3.1' ) );
		$this->assertFalse( Viewer_Guard::repeat_approval( array( 'score' => 3.1 ), '3.1', '3.1' ) );
		$this->assertFalse( Viewer_Guard::repeat_approval( '', '', '3.1' ) );
	}
}
