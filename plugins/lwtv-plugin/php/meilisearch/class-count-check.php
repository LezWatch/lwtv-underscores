<?php
/**
 * Name: Count Check
 * Description: Each index's document count against the posts it should hold.
 *
 * WordPress glue: verified against the running site, not unit-tested. The
 * comparison and its threshold live in Build\Count_Drift; the expected count
 * comes from each index (Index::expected_count()), so it follows the same
 * rules as the documents themselves.
 *
 * Shared by the daily cron, `wp lwtv meili counts` and the Search Settings
 * Status tab.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Meilisearch\Build\Count_Drift;
use LWTV\Meilisearch\Build\Index_State;

class Count_Check {

	private Indexes $indexes;
	private Client $client;

	/**
	 * @param Indexes $indexes Registered indexes.
	 * @param Client  $client  Meilisearch client.
	 */
	public function __construct( Indexes $indexes, Client $client ) {
		$this->indexes = $indexes;
		$this->client  = $client;
	}

	/**
	 * Compare an index whose document count is already known.
	 *
	 * @param Index $index     Index.
	 * @param int   $documents numberOfDocuments from its stats.
	 * @return array A Count_Drift::check() result.
	 */
	public static function compare( Index $index, int $documents ): array {
		return Count_Drift::check( $index->expected_count(), $documents, $index->recent_count( Count_Drift::WINDOW ) );
	}

	/**
	 * Check every registered index (or the given types).
	 *
	 * Each row says whether the check failed (drift, a missing index or an
	 * unreachable server) and why, in one line. Drift while the index is
	 * busy indexing is reported but doesn't fail: the count is still moving.
	 *
	 * @param string[]|null $types Index types, null for all.
	 * @return array<string, array{label:string, uid:string, line:string, failed:bool, count:array|null}>
	 */
	public function run( ?array $types = null ): array {
		$rows = array();
		foreach ( $this->indexes->all() as $type => $index ) {
			if ( null !== $types && ! in_array( $type, $types, true ) ) {
				continue;
			}

			$rows[ $type ] = $this->row( $index );
		}

		return $rows;
	}

	/**
	 * One index's row.
	 *
	 * @param Index $index Index.
	 * @return array{label:string, uid:string, line:string, failed:bool, count:array|null}
	 */
	private function row( Index $index ): array {
		$row = array(
			'label'  => $index->label(),
			'uid'    => $index->uid(),
			'line'   => '',
			'failed' => true,
			'count'  => null,
		);

		$stats = $this->client->index_stats( $index->uid() );
		if ( is_wp_error( $stats ) ) {
			$state       = Index_State::classify( $stats->get_error_message() );
			$row['line'] = Index_State::MISSING === $state
				/* translators: %s: index label */
				? sprintf( __( '%s: the index is not set up.', 'lwtv-underscores' ), $index->label() )
				/* translators: 1: index label, 2: error message */
				: sprintf( __( '%1$s: could not read the index: %2$s', 'lwtv-underscores' ), $index->label(), $stats->get_error_message() );
			return $row;
		}

		$count         = self::compare( $index, (int) ( $stats['numberOfDocuments'] ?? 0 ) );
		$indexing      = ! empty( $stats['isIndexing'] );
		$row['count']  = $count;
		$row['line']   = Count_Drift::summary( $index->label(), $count ) . ( $indexing && $count['drifted'] ? ' ' . __( 'Still indexing; check again later.', 'lwtv-underscores' ) : '' );
		$row['failed'] = $count['drifted'] && ! $indexing;

		return $row;
	}
}
