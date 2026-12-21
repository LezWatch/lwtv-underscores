<?php
/*
 * Name: Viewer Score Box
 * Desc: Read-only box on the show edit screen with the viewer score, the
 *       low/high split and the controversial flag, for Editors and
 *       Administrators. Not ACF, so saving a show can't overwrite what the
 *       weekly pull wrote. No inputs and no save handler.
 */

namespace LWTV\CPTs\Shows;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Grading\Viewer_Score;

class Viewer_Score_Box {

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'add_meta_boxes_post_type_shows', array( $this, 'add_box' ) );
	}

	/**
	 * Add the box, for Editors and Administrators only.
	 */
	public function add_box() {
		if ( ! current_user_can( Viewer_Score::EDITOR_CAP ) ) {
			return;
		}

		add_meta_box(
			'lwtv-viewer-score',
			__( 'Viewer Score', 'lwtv-underscores' ),
			array( $this, 'render' ),
			'post_type_shows',
			'side',
			'low'
		);
	}

	/**
	 * Render the box. The capability is checked again here, so nothing that
	 * calls the callback another way shows the split or the flag.
	 *
	 * @param \WP_Post $post The show.
	 */
	public function render( $post ) {
		if ( ! current_user_can( Viewer_Score::EDITOR_CAP ) ) {
			return;
		}

		$rows = Viewer_Score::editor_rows(
			get_post_meta( $post->ID, 'lezshows_viewer_score', true ),
			get_post_meta( $post->ID, 'lezshows_viewer_votes', true ),
			get_post_meta( $post->ID, 'lezshows_viewer_low', true ),
			get_post_meta( $post->ID, 'lezshows_viewer_high', true ),
			get_post_meta( $post->ID, 'lezshows_viewer_controversial', true ),
			(int) get_option( 'lwtv_pwa_viewer_min_votes', 10 )
		);

		include __DIR__ . '/templates/viewer-score-box.php';
	}
}
