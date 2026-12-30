<?php
/**
 * Find uploaded images flagged as AI, and the ones an editor disputed.
 *
 * @package LWTV
 */

namespace LWTV\Debugger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Debugger\Build\Ai_Image_Rules;
use LWTV\Debugger\Collect\Ai_Image_Collector;
use LWTV\Debugger\Format\Rows;

class Media {

	/**
	 * Findings from find_ai_images().
	 */
	const FINDINGS_AI = 'lwtv_debug_ai_images';

	/**
	 * The check, as Scan::finish() takes it.
	 */
	const CHECK = array(
		'scope'    => 'ai_images',
		'findings' => self::FINDINGS_AI,
		'label'    => 'AI Images',
	);

	/**
	 * Find AI Images
	 *
	 * The scheduled run and the admin Recheck. A full run stores the baseline
	 * that the next one reports new and resolved images against.
	 *
	 * @param array $items Findings rows to recheck. Empty for a full scan.
	 * @return array
	 */
	public function find_ai_images( $items = array() ): array {
		$collector  = new Ai_Image_Collector();
		$is_recheck = ! empty( $items ) && is_array( $items );
		$ids        = $is_recheck ? array_map( 'intval', wp_list_pluck( $items, 'id' ) ) : $collector->candidate_ids();

		return Scan::finish( self::CHECK, $this->findings( $collector, $ids ), $is_recheck );
	}

	/**
	 * Bring the report up to date after an upload or an answer.
	 *
	 * Looks at every candidate, like a full run, but leaves the baseline and
	 * the last-run time alone. Saving one answer would otherwise re-baseline
	 * the check: the weekly run's "new since last time" would only cover the
	 * time since that save, and a stopped weekly run would never look stale.
	 *
	 * @return array
	 */
	public function refresh_ai_images(): array {
		$collector = new Ai_Image_Collector();
		$tagged    = Baseline_Store::tag_only( self::CHECK['scope'], $this->findings( $collector, $collector->candidate_ids() ) );
		$items     = Rows::from_findings( $tagged['findings'] );

		Scan::store( self::CHECK['findings'], $items );
		Status::update_count( self::CHECK['scope'], self::CHECK['label'], count( $items ) );

		return $items;
	}

	/**
	 * Findings for a set of attachments.
	 *
	 * @param  Ai_Image_Collector $collector Collector.
	 * @param  array<int>         $ids       Attachment IDs.
	 * @return array
	 */
	private function findings( Ai_Image_Collector $collector, array $ids ): array {
		$findings = array();

		foreach ( $collector->collect( $ids ) as $candidate ) {
			$findings = array_merge( $findings, Ai_Image_Rules::evaluate( $candidate ) );
		}

		return $findings;
	}
}
