<?php
/**
 * Statistics Enqueues Class
 *
 * @package LezWatch.TV
 */

namespace LWTV\Statistics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Stats_Enqueues {

	/**
	 * Enqueue the scripts and styles depending on the view
	 *
	 * @param array $versioning The versioning array
	 */
	public function enqueue_scripts( $versioning ) {
		$statistics = sanitize_key( get_query_var( 'statistics', 'none' ) );
		$stat_view  = sanitize_key( get_query_var( 'view', 'main' ) );

		// Overview + Shows + Characters + Actors + Nations + Stations + Death:
		// count-up + bar-grow animations. No jQuery dependency.
		if ( in_array( $statistics, array( 'none', 'shows', 'characters', 'actors', 'nations', 'stations', 'death' ), true ) ) {
			wp_enqueue_script(
				'lwtv-stats-overview',
				LWTV_PLUGIN_URL . '/assets/js/statistics-overview.js',
				array(),
				$versioning['stats-overview'],
				true
			);
		}

		// Only the death record list has a sortable table, so load the sorter on
		// that view alone. No jQuery: TableSorter needed APIs jQuery 4 removes (#805).
		if ( 'death' === $statistics && 'list' === $stat_view ) {
			wp_enqueue_script( 'lwtv-table-sort', LWTV_PLUGIN_URL . '/assets/js/table-sort.js', array(), $versioning['table-sort'], true );
		}
	}
}
