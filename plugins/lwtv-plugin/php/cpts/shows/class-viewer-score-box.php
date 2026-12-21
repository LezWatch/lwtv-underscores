<?php
/*
 * Name: Viewer Score Box
 * Desc: Box on the show edit screen with the viewer score, the low/high
 *       split and the controversial flag, for Editors and Administrators.
 *       Editors can approve a held score here; Administrators also set the
 *       show's hold thresholds and make its controversial flag public. It's
 *       not ACF, so saving a show can't overwrite what the weekly pull wrote:
 *       its own fields save on save_post, through Viewer_Score_Review, which
 *       checks every capability itself.
 */

namespace LWTV\CPTs\Shows;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Admin_Menu\Pwa_Settings;
use LWTV\Admin_Menu\Viewer_Score_Review;
use LWTV\Grading\Viewer_Score;
use LWTV\Rest_API\Build\Viewer_Guard;
use LWTV\Schedulers\Viewer_Score_Task;

class Viewer_Score_Box {

	/**
	 * Nonce field name. Its action is NONCE_ACTION followed by the show id.
	 */
	const NONCE_FIELD  = 'lwtv_viewer_score_box_nonce';
	const NONCE_ACTION = 'lwtv_viewer_score_box_';

	/**
	 * Per-user, per-show transient with the last approval's result, shown in
	 * the box on the next load. The block editor hides admin notices and
	 * doesn't redraw meta boxes after saving them, so the box says it itself.
	 */
	const NOTICE_TRANSIENT = 'lwtv_viewer_score_notice_';

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'add_meta_boxes_post_type_shows', array( $this, 'add_box' ) );
		add_action( 'save_post_post_type_shows', array( $this, 'save' ) );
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
			get_post_meta( $post->ID, Viewer_Score_Task::META_SCORE, true ),
			get_post_meta( $post->ID, Viewer_Score_Task::META_VOTES, true ),
			get_post_meta( $post->ID, Viewer_Score_Task::META_LOW, true ),
			get_post_meta( $post->ID, Viewer_Score_Task::META_HIGH, true ),
			get_post_meta( $post->ID, Viewer_Score_Task::META_CONTROVERSIAL, true ),
			Pwa_Settings::viewer_min_votes()
		);

		$held         = self::held( $post->ID );
		$can_manage   = current_user_can( Viewer_Score::MANAGE_CAP );
		$limits       = array(
			'delta'         => get_post_meta( $post->ID, Viewer_Score_Task::META_HOLD_DELTA, true ),
			'votes'         => get_post_meta( $post->ID, Viewer_Score_Task::META_HOLD_VOTES, true ),
			'default_delta' => Pwa_Settings::hold_delta(),
			'default_votes' => Pwa_Settings::hold_votes(),
		);
		$split_public = '1' === (string) get_post_meta( $post->ID, Viewer_Score_Task::META_CONTROVERSIAL_PUBLIC, true );
		$history      = array_map( array( Viewer_Score_Review::class, 'history_line' ), Viewer_Score_Review::history( $post->ID ) );
		$nonce_field  = self::NONCE_FIELD;
		$nonce_action = self::NONCE_ACTION . $post->ID;
		$result       = self::take_result( $post->ID );

		include __DIR__ . '/templates/viewer-score-box.php';
	}

	/**
	 * Save the box's fields. Runs on every show save, so it does nothing
	 * unless the box's own nonce came with it. Viewer_Score_Review checks the
	 * capability for each change, so an editor posting the administrators'
	 * fields changes nothing.
	 *
	 * @param int $post_id The show.
	 */
	public function save( $post_id ) {
		$post_id = (int) $post_id;

		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION . $post_id ) ) {
			return;
		}

		if ( ! empty( $_POST['lwtv_viewer_approve'] ) ) {
			$score = isset( $_POST['lwtv_viewer_held_score'] ) ? sanitize_text_field( wp_unslash( $_POST['lwtv_viewer_held_score'] ) ) : '';

			// Updating the show again re-posts the ticked box. That approval
			// already went through, so it isn't an error.
			if ( ! Viewer_Guard::repeat_approval( get_post_meta( $post_id, Viewer_Score_Task::META_HELD, true ), get_post_meta( $post_id, Viewer_Score_Task::META_SCORE, true ), $score ) ) {
				$result = Viewer_Score_Review::approve(
					$post_id,
					isset( $_POST['lwtv_viewer_held_pull'] ) ? absint( $_POST['lwtv_viewer_held_pull'] ) : 0,
					$score
				);

				self::keep_result(
					$post_id,
					is_wp_error( $result )
						? array( 'error', $result->get_error_message() )
						: array( 'success', __( 'Approved. The viewer score is published.', 'lwtv-underscores' ) )
				);
			}
		}

		// Only administrators get these fields. The check here just skips the
		// work; Viewer_Score_Review checks the capability again.
		if ( current_user_can( Viewer_Score::MANAGE_CAP ) && isset( $_POST['lwtv_viewer_hold_delta'], $_POST['lwtv_viewer_hold_votes'] ) ) {
			Viewer_Score_Review::set_limits(
				$post_id,
				sanitize_text_field( wp_unslash( $_POST['lwtv_viewer_hold_delta'] ) ),
				sanitize_text_field( wp_unslash( $_POST['lwtv_viewer_hold_votes'] ) )
			);
			// An unchecked box isn't posted; the threshold fields say the box was there.
			Viewer_Score_Review::set_controversial_public( $post_id, ! empty( $_POST['lwtv_viewer_split_public'] ) );
		}
	}

	/**
	 * Keep an approval's result for the box's next load.
	 *
	 * @param int   $post_id The show.
	 * @param array $result  Notice type (success or error) and message.
	 */
	private static function keep_result( int $post_id, array $result ) {
		set_transient( self::NOTICE_TRANSIENT . get_current_user_id() . '_' . $post_id, $result, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * The last approval's result for this user and show, once.
	 *
	 * @param int $post_id The show.
	 *
	 * @return array|null Notice type and message.
	 */
	private static function take_result( int $post_id ): ?array {
		$key    = self::NOTICE_TRANSIENT . get_current_user_id() . '_' . $post_id;
		$result = get_transient( $key );

		if ( ! is_array( $result ) || 2 !== count( $result ) ) {
			return null;
		}

		delete_transient( $key );

		return array_values( $result );
	}

	/**
	 * A show's held value for the box, or null.
	 *
	 * @param int $post_id The show.
	 *
	 * @return array|null score (two places, as posted back), pull, text and when.
	 */
	public static function held( int $post_id ): ?array {
		$held = get_post_meta( $post_id, Viewer_Score_Task::META_HELD, true );

		if ( ! is_array( $held ) || ! isset( $held['score'], $held['votes'], $held['pull'] ) ) {
			return null;
		}

		$summary = Viewer_Score::summary( $held['score'], $held['votes'] );
		$was     = Viewer_Score::summary( $held['was_score'] ?? null, $held['was_votes'] ?? null );

		return array(
			'score' => number_format( (float) $held['score'], 2, '.', '' ),
			'pull'  => (int) $held['pull'],
			'text'  => $summary ? $summary['text'] : '',
			'was'   => $was ? $was['text'] : '',
			'when'  => wp_date( get_option( 'date_format' ), (int) $held['pull'] ),
		);
	}
}
