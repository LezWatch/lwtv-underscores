<?php
/**
 * Viewer Scores: PWA Management's queue of viewer scores held for review.
 *
 * Editors and Administrators approve held scores here; Administrators also
 * set a show's hold thresholds. Each row is its own form, posted to
 * admin-post.php with a per-show nonce, and every change goes through
 * Viewer_Score_Review, which checks the capability. The Slack digest links
 * here. See docs/superpowers/specs/2026-12-21-viewer-score-review-design.md.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\CPTs\Shows as CPT_Shows;
use LWTV\CPTs\Shows\Viewer_Score_Box;
use LWTV\Grading\Viewer_Score;
use LWTV\Schedulers\Viewer_Score_Task;

class Viewer_Scores_Page {

	const SLUG = 'lwtv_viewer_scores';

	/**
	 * admin-post.php actions, and the start of their nonce actions.
	 */
	const ACTION_APPROVE = 'lwtv_viewer_score_approve';
	const ACTION_LIMITS  = 'lwtv_viewer_score_limits';

	/**
	 * Notices the page shows after a redirect.
	 */
	const NOTICES = array( 'approved', 'saved', 'stale', 'forbidden' );

	/**
	 * The admin-post handlers. They must be attached on every admin request,
	 * not on `admin_menu`, which admin-post.php never fires. Called from the
	 * Admin_Menu component.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION_APPROVE, array( $this, 'handle_approve' ) );
		add_action( 'admin_post_' . self::ACTION_LIMITS, array( $this, 'handle_limits' ) );
	}

	/**
	 * Add the submenu. Called from Pwa_Menu.
	 *
	 * @return void
	 */
	public function init(): void {
		add_submenu_page( Pwa_Menu::PARENT, __( 'Viewer Scores', 'lwtv-underscores' ), __( 'Viewer Scores', 'lwtv-underscores' ), Viewer_Score::EDITOR_CAP, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * The page's URL, with a notice.
	 *
	 * @param string $notice One of NOTICES, or ''.
	 *
	 * @return string
	 */
	public static function url( string $notice = '' ): string {
		$url = admin_url( 'admin.php?page=' . self::SLUG );

		return ( '' === $notice ) ? $url : add_query_arg( 'lwtv_notice', $notice, $url );
	}

	/**
	 * Approve one held score.
	 *
	 * @return void
	 */
	public function handle_approve(): void {
		$show_id = isset( $_POST['show_id'] ) ? absint( $_POST['show_id'] ) : 0;
		check_admin_referer( self::ACTION_APPROVE . '_' . $show_id );

		$result = Viewer_Score_Review::approve(
			$show_id,
			isset( $_POST['pull'] ) ? absint( $_POST['pull'] ) : 0,
			isset( $_POST['score'] ) ? sanitize_text_field( wp_unslash( $_POST['score'] ) ) : ''
		);

		$this->done( $result, 'approved' );
	}

	/**
	 * Save one show's thresholds.
	 *
	 * @return void
	 */
	public function handle_limits(): void {
		$show_id = isset( $_POST['show_id'] ) ? absint( $_POST['show_id'] ) : 0;
		check_admin_referer( self::ACTION_LIMITS . '_' . $show_id );

		$result = Viewer_Score_Review::set_limits(
			$show_id,
			isset( $_POST['hold_delta'] ) ? sanitize_text_field( wp_unslash( $_POST['hold_delta'] ) ) : '',
			isset( $_POST['hold_votes'] ) ? sanitize_text_field( wp_unslash( $_POST['hold_votes'] ) ) : ''
		);

		$this->done( $result, 'saved' );
	}

	/**
	 * Page content.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( Viewer_Score::EDITOR_CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'lwtv-underscores' ) );
		}

		$can_manage = current_user_can( Viewer_Score::MANAGE_CAP );
		$defaults   = array(
			'delta' => Pwa_Settings::hold_delta(),
			'votes' => Pwa_Settings::hold_votes(),
		);
		$held       = array();
		$own        = array();

		foreach ( $this->show_ids( array( Viewer_Score_Task::META_HELD ) ) as $id ) {
			$values = Viewer_Score_Box::held( $id );
			if ( null === $values ) {
				continue;
			}

			$held[] = $this->row( $id ) + array(
				'held'    => $values,
				'approve' => self::ACTION_APPROVE . '_' . $id,
			);
		}

		if ( $can_manage ) {
			foreach ( $this->show_ids( array( Viewer_Score_Task::META_HOLD_DELTA, Viewer_Score_Task::META_HOLD_VOTES ) ) as $id ) {
				$own[] = $this->row( $id );
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a notice name after our own redirect; nothing is changed.
		$notice = isset( $_GET['lwtv_notice'] ) ? sanitize_key( wp_unslash( $_GET['lwtv_notice'] ) ) : '';
		$notice = in_array( $notice, self::NOTICES, true ) ? $notice : '';

		include __DIR__ . '/templates/viewer-scores.php';
	}

	/**
	 * Redirect back to the page with a notice.
	 *
	 * @param true|\WP_Error $result  Viewer_Score_Review's answer.
	 * @param string         $success The notice when it worked.
	 *
	 * @return void
	 */
	private function done( $result, string $success ): void {
		$notice = $success;

		if ( is_wp_error( $result ) ) {
			$notice = ( 'lwtv_viewer_stale' === $result->get_error_code() ) ? 'stale' : 'forbidden';
		}

		wp_safe_redirect( self::url( $notice ) );
		exit;
	}

	/**
	 * The parts of a row every table shows.
	 *
	 * @param int $id The show.
	 *
	 * @return array
	 */
	private function row( int $id ): array {
		$published = Viewer_Score::summary( get_post_meta( $id, Viewer_Score_Task::META_SCORE, true ), get_post_meta( $id, Viewer_Score_Task::META_VOTES, true ) );

		return array(
			'id'        => $id,
			'title'     => get_the_title( $id ),
			'edit'      => Viewer_Score_Task::edit_link( $id ),
			'published' => $published ? $published['text'] : __( 'Not published', 'lwtv-underscores' ),
			'low'       => (int) get_post_meta( $id, Viewer_Score_Task::META_LOW, true ),
			'high'      => (int) get_post_meta( $id, Viewer_Score_Task::META_HIGH, true ),
			'delta'     => get_post_meta( $id, Viewer_Score_Task::META_HOLD_DELTA, true ),
			'votes'     => get_post_meta( $id, Viewer_Score_Task::META_HOLD_VOTES, true ),
			'limits'    => self::ACTION_LIMITS . '_' . $id,
		);
	}

	/**
	 * Shows that have any of these meta keys, by title.
	 *
	 * @param string[] $keys Meta keys.
	 *
	 * @return int[]
	 */
	private function show_ids( array $keys ): array {
		// One clause with an array of keys is one postmeta join (meta_key IN),
		// where an OR of EXISTS clauses would join once per key.
		$clauses = array(
			array(
				'key'         => $keys,
				'compare_key' => 'IN',
			),
		);

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'              => CPT_Shows::SLUG,
					'post_status'            => 'any',
					'posts_per_page'         => -1,
					'fields'                 => 'ids',
					'orderby'                => 'title',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a short admin list.
					'meta_query'             => $clauses,
				)
			)
		);
	}
}
