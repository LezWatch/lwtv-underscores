<?php
/**
 * Unit tests for the viewer score's wording: the public line on show pages and
 * the rows in the editors' box on the show edit screen.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Grading;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LWTV\Grading\Viewer_Score;

class ViewerScoreTest extends TestCase {

	/**
	 * Averages and the face word each one rounds to.
	 *
	 * @return array
	 */
	public static function words(): array {
		return array(
			'exactly 1'       => array( 1.0, 'Hate' ),
			'just under 1.5'  => array( 1.49, 'Hate' ),
			'1.5 rounds up'   => array( 1.5, 'Dislike' ),
			'just under 2.5'  => array( 2.49, 'Dislike' ),
			'2.5 rounds up'   => array( 2.5, 'Meh' ),
			'3.92'            => array( 3.92, 'Like' ),
			'4.2'             => array( 4.2, 'Like' ),
			'4.5 rounds up'   => array( 4.5, 'Love' ),
			'exactly 5'       => array( 5.0, 'Love' ),
			'under 1 clamps'  => array( 0.0, 'Hate' ),
			'over 5 clamps'   => array( 7.0, 'Love' ),
			'not a number'    => array( NAN, 'Meh' ),
			'infinite is Meh' => array( INF, 'Meh' ),
		);
	}

	#[DataProvider( 'words' )]
	public function test_word_is_the_nearest_face( float $average, string $expected ): void {
		$this->assertSame( $expected, Viewer_Score::word( $average ) );
	}

	public function test_summary_for_a_published_score(): void {
		$this->assertSame(
			array(
				'word'    => 'Like',
				'average' => '4.2',
				'votes'   => 312,
				'text'    => 'Like (4.2 / 5) · 312 ratings',
			),
			Viewer_Score::summary( 4.2, 312 )
		);
	}

	public function test_summary_takes_post_meta_strings(): void {
		$summary = Viewer_Score::summary( '3.96', '12' );

		$this->assertSame( 'Like (4.0 / 5) · 12 ratings', $summary['text'] );
		$this->assertSame( 12, $summary['votes'] );
	}

	public function test_summary_says_rating_for_one(): void {
		$this->assertSame( 'Love (5.0 / 5) · 1 rating', Viewer_Score::summary( 5, 1 )['text'] );
	}

	public function test_summary_separates_thousands(): void {
		$this->assertSame( 'Meh (3.1 / 5) · 1,204 ratings', Viewer_Score::summary( 3.1, 1204 )['text'] );
	}

	/**
	 * Score and vote pairs that mean there's nothing to show.
	 *
	 * @return array
	 */
	public static function unpublished(): array {
		return array(
			'no meta'           => array( '', '' ),
			'no score'          => array( '', '12' ),
			'no votes'          => array( '4.2', '' ),
			'false from meta'   => array( false, false ),
			'null'              => array( null, null ),
			'garbled score'     => array( 'great', '12' ),
			'garbled votes'     => array( '4.2', 'lots' ),
			'zero votes'        => array( '4.2', '0' ),
			'negative votes'    => array( '4.2', '-3' ),
			'fractional votes'  => array( '4.2', '12.5' ),
			'score under 1'     => array( '0.5', '12' ),
			'score over 5'      => array( '5.5', '12' ),
			'an array of score' => array( array( 4.2 ), '12' ),
		);
	}

	#[DataProvider( 'unpublished' )]
	public function test_summary_is_null_without_a_published_score( $score, $votes ): void {
		$this->assertNull( Viewer_Score::summary( $score, $votes ) );
	}

	public function test_editor_rows_for_a_published_score(): void {
		$this->assertSame(
			array(
				array(
					'label' => 'Score',
					'value' => 'Like (4.2 / 5)',
				),
				array(
					'label' => 'Ratings',
					'value' => '312',
				),
				array(
					'label' => 'Low (Hate, Dislike)',
					'value' => '41',
				),
				array(
					'label' => 'High (Like, Love)',
					'value' => '230',
				),
				array(
					'label' => 'Controversial',
					'value' => 'No',
				),
			),
			Viewer_Score::editor_rows( '4.2', '312', '41', '230', '', 10 )
		);
	}

	public function test_editor_rows_flag_a_controversial_show(): void {
		$rows = Viewer_Score::editor_rows( '3.0', '40', '16', '18', '1', 10 );

		$this->assertSame(
			array(
				'label' => 'Controversial',
				'value' => 'Yes',
			),
			end( $rows )
		);
	}

	public function test_editor_rows_below_the_minimum(): void {
		$this->assertSame(
			array(
				array(
					'label' => 'Score',
					'value' => 'Not published: fewer than 10 ratings',
				),
				array(
					'label' => 'Low (Hate, Dislike)',
					'value' => '2',
				),
				array(
					'label' => 'High (Like, Love)',
					'value' => '4',
				),
				array(
					'label' => 'Controversial',
					'value' => 'No',
				),
			),
			Viewer_Score::editor_rows( '', '', '2', '4', '', 10 )
		);
	}

	public function test_editor_rows_count_a_zero_split(): void {
		$rows = Viewer_Score::editor_rows( '', '', '0', '6', '', 10 );

		$this->assertSame( '0', $rows[1]['value'] );
	}

	public function test_editor_rows_without_any_viewer_meta(): void {
		$this->assertSame(
			array(
				array(
					'label' => 'Ratings',
					'value' => 'No viewer ratings yet',
				),
			),
			Viewer_Score::editor_rows( '', '', '', '', '', 10 )
		);
	}

	public function test_split_public(): void {
		$summary = Viewer_Score::summary( 3.0, 40 );

		$this->assertTrue( Viewer_Score::split_public( '1', '1', $summary ) );
		$this->assertTrue( Viewer_Score::split_public( 1, 1, $summary ) );
		$this->assertFalse( Viewer_Score::split_public( '1', '', $summary ) );
		$this->assertFalse( Viewer_Score::split_public( '', '1', $summary ) );
		$this->assertFalse( Viewer_Score::split_public( '1', '1', null ) );
	}

	public function test_viewer_meta_is_protected(): void {
		$this->assertTrue( Viewer_Score::is_protected_key( 'lezshows_viewer_split_public' ) );
		$this->assertTrue( Viewer_Score::is_protected_key( 'lezshows_viewer_hold_votes' ) );
		$this->assertTrue( Viewer_Score::is_protected_key( 'lezshows_viewer_score' ) );
		$this->assertFalse( Viewer_Score::is_protected_key( 'lezshows_the_score' ) );
		$this->assertFalse( Viewer_Score::is_protected_key( 'lezshows_viewer' ) );
	}
}
