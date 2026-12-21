<?php
/**
 * Library: Grading
 * Description: Display for LWTV Show Scores
 */

namespace LWTV\_Components;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Grading\Display;
use LWTV\Grading\LWTV;
use LWTV\Grading\TMDB;
use LWTV\Grading\TVMaze;
use LWTV\Grading\Viewer_Score;

class Grading implements Component, Templater {

	/*
	 * Init
	 */
	public function init(): void {
		// Void
	}

	/**
	 * Template Tags
	 *
	 * @return array
	 */
	public function get_template_tags(): array {
		return array(
			'display_scores'   => array( $this, 'display' ),
			'get_all_scores'   => array( $this, 'all_scores' ),
			'get_viewer_score' => array( $this, 'viewer_score' ),
		);
	}

	/**
	 * The viewer score for a show page, from the meta the weekly pull writes.
	 * Never calls the PWA. The low/high split is for editors only, so it
	 * isn't read here, and the controversial flag only counts once an
	 * administrator has made it public for this show.
	 *
	 * @param  int        $show_id - ID of the show
	 * @return array      summary (Viewer_Score::summary(), or null), split and url
	 */
	public function viewer_score( $show_id ) {
		$summary = Viewer_Score::summary(
			get_post_meta( $show_id, 'lezshows_viewer_score', true ),
			get_post_meta( $show_id, 'lezshows_viewer_votes', true )
		);

		return array(
			'summary' => $summary,
			'split'   => Viewer_Score::split_public(
				get_post_meta( $show_id, 'lezshows_viewer_controversial', true ),
				get_post_meta( $show_id, 'lezshows_viewer_split_public', true ),
				$summary
			),
			'url'     => site_url( Viewer_Score::WEB_APPS_PATH ),
		);
	}

	/**
	 * Collect array of all scores
	 *
	 * @param  int   $show_id - ID of the show being graded
	 * @return array $scores - an array of show scores by source
	 */
	public function all_scores( $show_id ) {

		// Build Array
		$scores = array(
			'lwtv'   => ( new LWTV() )->get_all_data( $show_id ),
			'tmdb'   => ( new TMDB() )->get_all_data( $show_id ),
			'tvmaze' => ( new TVMaze() )->get_all_data( $show_id ),
		);

		return $scores;
	}

	/**
	 * Determine color of display, based on score
	 * Currently both are light, but that's subject to edits.
	 *
	 * @param  int    $score - the score being calculated from (default 0)
	 * @return string $color - the color based on the score
	 */
	public function color( $score = 0 ) {

		// force numbers all around
		$score = ( 'TBD' === strtoupper( $score ) || '0.00' === $score ) ? 0 : (int) $score - 1;

		// Invert because I math'ed the colors backwards.
		$number = 100 - $score;

		if ( $number < 50 ) {
			// green to yellow
			$r = floor( 255 * ( $number / 50 ) );
			$g = 200;
		} else {
			// yellow to red
			$r = 255;
			$g = floor( 200 * ( ( 50 - $number % 50 ) / 50 ) );
		}
		$b = 0;

		$return = $r . ',' . $g . ',' . $b;

		return $return;
	}

	/**
	 * Display Scores
	 *
	 * @param  array $scores
	 * @return void
	 */
	public function display( $scores ) {
		return ( new Display() )->make( $scores );
	}

	/**
	 * Update all the scores.
	 *
	 * @param  int   $show_id - ID of the show being graded
	 * @return n/a   Saves to DB.
	 */
	public function update_scores( $show_id ) {
		$scores = array(
			'tmdb'   => ( new TMDB() )->update_scores( $show_id ),
			'tvmaze' => ( new TVMaze() )->update_scores( $show_id ),
		);

		update_post_meta( $show_id, 'lezshows_3rd_scores', $scores );
	}
}
