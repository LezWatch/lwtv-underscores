<?php
/**
 * Name: Trope Category Store
 * Description: Reads every lez_tropes term's stored category
 * (Trope_Categories::META_KEY) into a cached slug => category map, and
 * clears that cache whenever a trope or its category changes. The show
 * score and the Statistics layer get their lists from here.
 *
 * @package LWTV
 */

namespace LWTV\CPTs\Shows;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\CPTs\Shows\Scoring\Trope_Categories;

class Trope_Category_Store {

	/**
	 * Object cache key for the resolved map.
	 */
	const CACHE_KEY = 'lwtv_trope_category_map';

	/**
	 * Object cache group.
	 */
	const CACHE_GROUP = 'lwtv';

	/**
	 * Cache lifetime. On production wp-cli doesn't share the web's Redis
	 * cache, so a category written from the CLI can't flush the web's copy;
	 * the expiry bounds how long the web can go on scoring with the old one.
	 * After a CLI change, flush the object cache from wp-admin to see it at once.
	 */
	const CACHE_TTL = DAY_IN_SECONDS;

	/**
	 * Register the cache flush hooks.
	 */
	public function __construct() {
		add_action( 'created_lez_tropes', array( self::class, 'flush' ) );
		add_action( 'edited_lez_tropes', array( self::class, 'flush' ) );
		add_action( 'delete_lez_tropes', array( self::class, 'flush' ) );

		foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'flush_on_meta' ), 10, 3 );
		}
	}

	/**
	 * Every trope's category.
	 *
	 * @return array [ slug => category ] for every lez_tropes term.
	 */
	public static function map(): array {
		$map = wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP );
		if ( is_array( $map ) ) {
			return $map;
		}

		global $wpdb;

		// The LEFT JOIN keeps tropes with no stored category, so they take
		// their seed fallback in resolve() instead of vanishing.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- cached just below.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.slug, tm.meta_value
				FROM {$wpdb->term_taxonomy} tt
				INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				LEFT JOIN {$wpdb->termmeta} tm ON tm.term_id = tt.term_id AND tm.meta_key = %s
				WHERE tt.taxonomy = %s
				ORDER BY tm.meta_id DESC",
				Trope_Categories::META_KEY,
				'lez_tropes'
			),
			ARRAY_A
		);

		// Rows run newest meta first, so the oldest row is written last and
		// wins, matching get_term_meta( ..., true ) if a term ever has two.
		$stored = array();
		foreach ( (array) $rows as $row ) {
			$stored[ (string) $row['slug'] ] = $row['meta_value'];
		}

		$map = Trope_Categories::resolve( $stored );
		wp_cache_set( self::CACHE_KEY, $map, self::CACHE_GROUP, self::CACHE_TTL );

		return $map;
	}

	/**
	 * The four scoring lists, as Trope_Categories::lists() returns them.
	 *
	 * @return array [ 'good' => slug[], 'maybe' => slug[], 'bad' => slug[], 'ploy' => slug[] ]
	 */
	public static function lists(): array {
		return Trope_Categories::lists( self::map() );
	}

	/**
	 * Drop the cached map.
	 */
	public static function flush(): void {
		wp_cache_delete( self::CACHE_KEY, self::CACHE_GROUP );
	}

	/**
	 * Flush when a trope category meta row changes.
	 *
	 * @param int|int[] $meta_ids  Meta row id(s).
	 * @param int       $object_id Term id.
	 * @param string    $meta_key  Meta key.
	 */
	public function flush_on_meta( $meta_ids, $object_id, $meta_key ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		if ( Trope_Categories::META_KEY === $meta_key ) {
			self::flush();
		}
	}
}
