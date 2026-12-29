<?php
/**
 * Name: Trope Rescore Task
 * Description: Background fan-out for #909. A trope's category changed, so
 * queue the normal calculation task for every show tagged with it. Queued by
 * CPTs\Shows\Trope_Rescore; runs on lwtv_trope_rescore_task.
 *
 * @package LWTV
 */

namespace LWTV\Schedulers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\CPTs\Shows as CPT_Shows;

class Trope_Rescore_Task {

	/**
	 * Show statuses worth rescoring. Trash and auto-drafts are left alone.
	 */
	const STATUSES = array( 'publish', 'draft', 'pending', 'future', 'private' );

	/**
	 * Register the task hook.
	 */
	public function __construct() {
		add_action( 'lwtv_trope_rescore_task', array( $this, 'process' ) );
	}

	/**
	 * Queue a calculation for every show with this trope.
	 *
	 * @param int $term_id lez_tropes term id.
	 */
	public function process( int $term_id ): void {
		$show_ids = get_posts(
			array(
				'post_type'        => CPT_Shows::SLUG,
				'post_status'      => self::STATUSES,
				'fields'           => 'ids',
				'posts_per_page'   => -1,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one background query per category change.
					array(
						'taxonomy' => 'lez_tropes',
						'field'    => 'term_id',
						'terms'    => $term_id,
					),
				),
			)
		);

		foreach ( $show_ids as $show_id ) {
			lwtv_plugin()->schedule_task( 'calculation', (int) $show_id );
		}

		lwtv_plugin()->debug_log( 'calculations', sprintf( 'Trope %d changed category: queued %d show calculations.', $term_id, count( $show_ids ) ) );
	}
}
