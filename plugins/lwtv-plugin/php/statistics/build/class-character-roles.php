<?php
/**
 * Characters → Roles (#874): how many characters are Regular, Recurring or
 * Guest, each counted once by their biggest role (Regular > Recurring >
 * Guest; Mika, 2026-12-17). Actors → Roles counts appearances instead.
 *
 * tally() is the pure transform; generate() is the WordPress edge that
 * reads the rows and caches the result. See
 * docs/statistics/data-model.md#role-type.
 *
 * @package LezWatch.TV
 */

namespace LWTV\Statistics\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Character_Roles {

	/**
	 * Fold appearance rows to one biggest role per character, and count the
	 * characters who've had more than one role type.
	 *
	 * @param array $rows List of [ 'id' => int|string, 'type' => string ], one per tagged show appearance.
	 * @return array {
	 *   @type array $counts     Role type => characters whose biggest role it is, in Role_Podium::ORDER.
	 *   @type int   $characters Characters with at least one role (the counts' sum).
	 *   @type int   $multi      Characters with more than one role type.
	 *   @type array $mixes      'regular+guest' style key (types in display order) => characters, most first.
	 * }
	 */
	public static function tally( array $rows ): array {
		$rank = array_flip( Role_Podium::ORDER );

		// Character id => role type => true.
		$types = array();
		foreach ( $rows as $row ) {
			$id   = (int) ( $row['id'] ?? 0 );
			$type = (string) ( $row['type'] ?? '' );
			if ( $id <= 0 || ! isset( $rank[ $type ] ) ) {
				continue;
			}
			$types[ $id ][ $type ] = true;
		}

		$counts = array_fill_keys( Role_Podium::ORDER, 0 );
		$mixes  = array();
		foreach ( $types as $held ) {
			$ordered = array_values( array_intersect( Role_Podium::ORDER, array_keys( $held ) ) );
			++$counts[ $ordered[0] ];
			if ( count( $ordered ) > 1 ) {
				$key           = implode( '+', $ordered );
				$mixes[ $key ] = ( $mixes[ $key ] ?? 0 ) + 1;
			}
		}

		// Most first; ties keep display order (regular+recurring before regular+guest).
		$order = static function ( string $key ) use ( $rank ): array {
			return array_map( static fn( $t ) => $rank[ $t ], explode( '+', $key ) );
		};
		uksort(
			$mixes,
			static fn( $a, $b ) => ( $mixes[ $b ] <=> $mixes[ $a ] ) ?: ( $order( $a ) <=> $order( $b ) )
		);

		return array(
			'counts'     => $counts,
			'characters' => array_sum( $counts ),
			'multi'      => array_sum( $mixes ),
			'mixes'      => $mixes,
		);
	}

	/**
	 * Every published character's tagged show appearances, tallied. Cached a
	 * week, like the other character-data views.
	 *
	 * @return array See tally().
	 */
	public function generate(): array {
		$transient = 'character_roles_tally';
		$cached    = lwtv_plugin()->get_transient( $transient );

		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		// Joining wp_posts on type and status keeps ACF's revision copies out.
		// LIKE range-scans the meta_key index; REGEXP keeps the match exact.
		// See docs/servers/sql-optimization.md#repeater-sub-field-key-matching.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT chars.ID as id, pm.meta_value as type
					FROM {$wpdb->posts} chars
					INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = chars.ID
						AND pm.meta_key LIKE %s
						AND pm.meta_key REGEXP '^lezchars_show_group_[0-9]+_type$'
						AND pm.meta_value != ''
					WHERE chars.post_type = 'post_type_characters'
					AND chars.post_status = 'publish'",
				$wpdb->esc_like( 'lezchars_show_group_' ) . '%' . $wpdb->esc_like( '_type' )
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			lwtv_plugin()->debug_log( 'statistics', 'Character roles query failed: ' . $wpdb->last_error );
			return self::tally( array() );
		}

		$tally = self::tally( $rows );
		lwtv_plugin()->set_transient( $transient, $tally, WEEK_IN_SECONDS );

		return $tally;
	}
}
