<?php
/**
 * Fetches what the AI image rules need.
 *
 * Candidates are attachments with AI signals saved at upload, or that an
 * editor marked as AI. See Media\Ai_Check.
 *
 * @package LWTV
 */

namespace LWTV\Debugger\Collect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Media\Ai_Check;
use LWTV\Media\Build\Ai_Answer;

class Ai_Image_Collector {

	/**
	 * Attachments the check could have something to say about.
	 *
	 * One query with one join. Joining wp_posts keeps out rows whose post is
	 * gone; a meta_query OR of EXISTS clauses would join postmeta once per clause.
	 *
	 * @return array<int>
	 */
	public function candidate_ids(): array {
		global $wpdb;

		$query = $wpdb->prepare(
			"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.post_type = 'attachment' AND p.post_status = 'inherit'
			AND ( pm.meta_key = %s OR ( pm.meta_key = %s AND pm.meta_value = 'yes' ) )",
			Ai_Check::META_SIGNALS,
			Ai_Check::META_ANSWER
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( 'intval', (array) $wpdb->get_col( $query ) );
	}

	/**
	 * Candidates in the shape Ai_Image_Rules::evaluate() reads.
	 *
	 * @param  array<int> $ids Attachment IDs.
	 * @return array<int, array<string, mixed>>
	 */
	public function collect( array $ids ): array {
		$candidates = array();

		foreach ( $ids as $id ) {
			$id      = (int) $id;
			$by      = (int) get_post_meta( $id, Ai_Check::META_BY, true );
			$at      = (int) get_post_meta( $id, Ai_Check::META_AT, true );
			$user    = $by ? get_userdata( $by ) : false;
			$signals = get_post_meta( $id, Ai_Check::META_SIGNALS, true );

			$candidates[] = array(
				'post_id'     => $id,
				'signals'     => is_array( $signals ) ? array_values( array_filter( $signals, 'is_array' ) ) : array(),
				'answer'      => Ai_Answer::normalize( get_post_meta( $id, Ai_Check::META_ANSWER, true ) ),
				'answered_by' => $user ? $user->display_name : __( 'Someone', 'lwtv-underscores' ),
				'answered_on' => $at ? date_i18n( get_option( 'date_format' ), $at ) : '',
				'attribution' => (string) get_post_meta( $id, 'lwtv_attribution', true ),
			);
		}

		return $candidates;
	}
}
