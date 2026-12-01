<?php
/**
 * Name: Compare Search
 * Description: The pure parts of Search → Compare: its columns, the
 * WordPress query it runs, and the cut every server-side column goes through.
 *
 * Pure: no WordPress, no I/O. The WordPress and SearchWP columns run on the
 * server and come back to a browser that also holds the public search key,
 * so their rows must never carry more than that key could read. cut() is the
 * one place that rule lives.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Compare_Search {

	/**
	 * Results per column.
	 */
	const LIMIT = 20;

	/**
	 * The columns Compare draws, in order. SearchWP only while it's active.
	 *
	 * @param bool $searchwp Whether SearchWP is active.
	 * @return string[]
	 */
	public static function columns( bool $searchwp ): array {
		$columns = array( 'meilisearch', 'wordpress' );
		if ( $searchwp ) {
			$columns[] = 'searchwp';
		}

		return $columns;
	}

	/**
	 * WP_Query arguments for the WordPress column: WordPress's own search on
	 * an index's post types, published only, IDs in relevance order.
	 *
	 * @param string[] $post_types The index's post types.
	 * @param string   $term       Search term.
	 * @param int      $limit      Results wanted.
	 * @return array Empty when there is nothing to search.
	 */
	public static function query_args( array $post_types, string $term, int $limit = self::LIMIT ): array {
		$post_types = array_values( array_unique( array_filter( array_map( 'strval', $post_types ) ) ) );
		$term       = trim( $term );
		if ( empty( $post_types ) || '' === $term ) {
			return array();
		}

		return array(
			's'                   => $term,
			'post_type'           => $post_types,
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, $limit ),
			'paged'               => 1,
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		);
	}

	/**
	 * Cut documents to what the public search key could read: the index's
	 * displayed fields, then without its private fields (an actor's
	 * other_names, content's body) even if displayed were widened to `*`.
	 *
	 * @param string     $type      Index type.
	 * @param array[]    $documents Documents, in rank order.
	 * @param array|null $settings  Settings to cut by; the type's defaults when null.
	 * @return array[] A list; empty for an unknown type.
	 */
	public static function cut( string $type, array $documents, ?array $settings = null ): array {
		try {
			$settings = $settings ?? Index_Defaults::for( $type );
			$private  = array_flip( Index_Defaults::private_fields( $type ) );
		} catch ( \InvalidArgumentException $e ) {
			return array();
		}

		$shown = Index_Settings::displayed( $settings, array_values( $documents ) );

		return array_map( fn( $document ) => array_diff_key( $document, $private ), $shown );
	}
}
