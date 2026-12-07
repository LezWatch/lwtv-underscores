<?php
/**
 * Name: Search Log Store
 * Description: The search analytics table, its install and its queries.
 *
 * One row per finalised search: the (masked) term, scope, hit count, response
 * time, whether the fallback served it, and when (UTC). No IP, user agent,
 * user ID, cookie or token is ever stored. Rows older than RETENTION_DAYS are
 * pruned by the daily cron.
 *
 * Report reads return raw SQL rows; LWTV\Meilisearch\Build\Search_Log_Report
 * and Search_Log_Csv shape them.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

use LWTV\Meilisearch\Build\Search_Log_Mask;
use LWTV\Meilisearch\Build\Search_Log_Report;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Store {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'lwtv_search_logs_db_version';

	/**
	 * Transient set when the table could not be created, to stop retries.
	 */
	const INSTALL_FAILED_TRANSIENT = 'lwtv_search_logs_install_failed';

	/**
	 * Days a row is kept.
	 */
	const RETENTION_DAYS = 90;

	/**
	 * Column formats, matching columns().
	 */
	const FORMATS = array( '%s', '%s', '%d', '%d', '%d', '%s' );

	/**
	 * Table name, with prefix.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'lwtv_search_logs';
	}

	/**
	 * Create or update the table when the stored schema version is stale.
	 *
	 * @return void
	 */
	public static function maybe_install(): void {
		if ( get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION ) {
			return;
		}

		if ( false !== get_transient( self::INSTALL_FAILED_TRANSIENT ) ) {
			return;
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  query_term VARCHAR(191) NOT NULL DEFAULT '',
  index_scope VARCHAR(32) NOT NULL DEFAULT 'all',
  hits_count INT UNSIGNED NOT NULL DEFAULT 0,
  response_time_ms INT UNSIGNED NOT NULL DEFAULT 0,
  used_fallback TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY term_hits (query_term, hits_count),
  KEY fallback_created (used_fallback, created_at)
) {$charset};";

		dbDelta( $sql );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			lwtv_plugin()->debug_log( 'search-logs', 'maybe_install(): table was not created: ' . $wpdb->last_error );
			set_transient( self::INSTALL_FAILED_TRANSIENT, 1, 10 * MINUTE_IN_SECONDS );
			return;
		}

		delete_transient( self::INSTALL_FAILED_TRANSIENT );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Install if needed, then say whether the table is there to use.
	 *
	 * Front-end and REST requests don't run admin_init, so every query
	 * checks first.
	 *
	 * @return bool
	 */
	private static function ready(): bool {
		self::maybe_install();
		return self::installed();
	}

	/**
	 * Whether the table is at the current version, without installing it.
	 *
	 * Used by prune(), clear() and mask_existing(), so the daily cron and the
	 * mask rebuild don't create the table on a site that has never logged a
	 * search.
	 *
	 * @return bool
	 */
	private static function installed(): bool {
		return get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION;
	}

	/**
	 * Run database calls with wpdb's error printing off.
	 *
	 * wpdb::print_error() writes the failed SQL to the PHP error log, and
	 * these statements can hold a search term or an actor's other name.
	 * Callers log their own name-free line instead.
	 *
	 * @param callable $work Work to run.
	 * @return mixed Whatever $work returns.
	 */
	public static function quietly( callable $work ) {
		global $wpdb;

		$previous = $wpdb->suppress_errors( true );
		try {
			return $work();
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	/**
	 * Column values for a validated entry.
	 *
	 * @param array  $entry Output of Build\Search_Log_Entry::validate().
	 * @param string $term  The term to store, already masked.
	 * @return array
	 */
	private static function columns( array $entry, string $term ): array {
		return array(
			'query_term'       => $term,
			'index_scope'      => (string) $entry['scope'],
			'hits_count'       => (int) $entry['hits'],
			'response_time_ms' => (int) $entry['ms'],
			'used_fallback'    => ! empty( $entry['fallback'] ) ? 1 : 0,
			'created_at'       => gmdate( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Write one row.
	 *
	 * @param array  $entry Output of Build\Search_Log_Entry::validate().
	 * @param string $term  The term to store, already masked.
	 * @return int The new row's ID, or 0.
	 */
	public static function insert( array $entry, string $term ): int {
		if ( ! self::ready() ) {
			return 0;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$ok = self::quietly( fn() => $wpdb->insert( self::table(), self::columns( $entry, $term ), self::FORMATS ) );

		// Quietly, and no last_error in the log line: both can quote the term.
		if ( false === $ok ) {
			lwtv_plugin()->debug_log( 'search-logs', 'insert() failed.' );
			return 0;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Replace one row's values (a search that grew within the dedupe window).
	 *
	 * @param int    $id    Row ID.
	 * @param array  $entry Output of Build\Search_Log_Entry::validate().
	 * @param string $term  The term to store, already masked.
	 * @return bool False on a database error.
	 */
	public static function update( int $id, array $entry, string $term ): bool {
		if ( $id <= 0 || ! self::ready() ) {
			return false;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$ok = self::quietly( fn() => $wpdb->update( self::table(), self::columns( $entry, $term ), array( 'id' => $id ), self::FORMATS, array( '%d' ) ) );

		if ( false === $ok ) {
			lwtv_plugin()->debug_log( 'search-logs', sprintf( 'update(%d) failed.', $id ) );
			return false;
		}

		return true;
	}

	/**
	 * Rows logged at or after a moment, for the endpoint's per-minute cap.
	 *
	 * @param string $start UTC `Y-m-d H:i:s`, inclusive.
	 * @return int
	 */
	public static function count_since( string $start ): int {
		if ( ! self::ready() ) {
			return 0;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table; must be live, not cached.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', self::table(), $start ) );
	}

	/**
	 * Delete rows older than RETENTION_DAYS.
	 *
	 * @param int $now Current Unix time.
	 * @return int Rows deleted.
	 */
	public static function prune( int $now ): int {
		if ( ! self::installed() ) {
			return 0;
		}

		global $wpdb;

		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', $now - self::RETENTION_DAYS * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; table name comes from $wpdb.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );

		return (int) $deleted;
	}

	/**
	 * Delete every row.
	 *
	 * @return int Rows deleted.
	 */
	public static function clear(): int {
		if ( ! self::installed() ) {
			return 0;
		}

		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; table name comes from $wpdb, no values.
		$deleted = $wpdb->query( "DELETE FROM {$table}" );

		return (int) $deleted;
	}

	/**
	 * Aggregates for the summary cards, for Search_Log_Report::summary().
	 *
	 * @param string $start UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $end   UTC `Y-m-d H:i:s`, inclusive.
	 * @return array {total, zero, non_fallback, fallback, avg_ms}; SUM/AVG are null on an empty range.
	 */
	public static function summary( string $start, string $end ): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COUNT(*) AS total,
					SUM( used_fallback = 0 AND hits_count = 0 ) AS zero,
					SUM( used_fallback = 0 ) AS non_fallback,
					SUM( used_fallback = 1 ) AS fallback,
					AVG( response_time_ms ) AS avg_ms
				FROM %i
				WHERE created_at >= %s AND created_at <= %s',
				$table,
				$start,
				$end
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : array();
	}

	/**
	 * Top zero-result queries: non-fallback rows with no hits.
	 *
	 * @param string $start UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $end   UTC `Y-m-d H:i:s`, inclusive.
	 * @return array Rows of {query_term, index_scope, searches}.
	 */
	public static function zero( string $start, string $end ): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT query_term, index_scope, COUNT(*) AS searches
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
					AND used_fallback = 0 AND hits_count = 0
				GROUP BY query_term, index_scope
				ORDER BY searches DESC, query_term ASC
				LIMIT %d',
				$table,
				$start,
				$end,
				Search_Log_Report::LIMIT
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Top queries, with their average hit count.
	 *
	 * The average leaves out fallback rows, whose hit counts aren't
	 * Meilisearch's; it is NULL for a group where every row fell back.
	 *
	 * @param string $start UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $end   UTC `Y-m-d H:i:s`, inclusive.
	 * @return array Rows of {query_term, index_scope, searches, avg_hits}.
	 */
	public static function top( string $start, string $end ): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT query_term, index_scope, COUNT(*) AS searches,
					AVG( CASE WHEN used_fallback = 0 THEN hits_count END ) AS avg_hits
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
				GROUP BY query_term, index_scope
				ORDER BY searches DESC, query_term ASC
				LIMIT %d',
				$table,
				$start,
				$end,
				Search_Log_Report::LIMIT
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Slow and fallback queries.
	 *
	 * @param string $start UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $end   UTC `Y-m-d H:i:s`, inclusive.
	 * @return array Rows of {query_term, index_scope, searches, avg_ms, fallbacks}.
	 */
	public static function slow( string $start, string $end ): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT query_term, index_scope, COUNT(*) AS searches,
					AVG( response_time_ms ) AS avg_ms, SUM( used_fallback = 1 ) AS fallbacks
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
					AND ( used_fallback = 1 OR response_time_ms > %d )
				GROUP BY query_term, index_scope
				ORDER BY searches DESC, query_term ASC
				LIMIT %d',
				$table,
				$start,
				$end,
				Search_Log_Report::SLOW_MS,
				Search_Log_Report::LIMIT
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Most term-and-scope groups the worklist reads. Far above what 90 days
	 * of failed searches produce; it only bounds a runaway table.
	 */
	const WORKLIST_LIMIT = 5000;

	/**
	 * Rows for Build\Search_Log_Worklist::build(): every term that found
	 * nothing at least once in the range, grouped by term and scope, with
	 * that term's successful searches in other scopes too.
	 *
	 * Fallback rows count in neither zero nor hit_searches: their hit counts
	 * aren't Meilisearch's.
	 *
	 * @param string $start UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $end   UTC `Y-m-d H:i:s`, inclusive.
	 * @return array Rows of {query_term, index_scope, zero, hit_searches, avg_hits, last_zero_at}.
	 */
	public static function worklist( string $start, string $end ): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		$table = self::table();

		// The join matches with the column's collation (case-insensitive), so
		// "The hunting wives" brings in the hits of "the hunting wives".
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.query_term, l.index_scope,
					SUM( l.used_fallback = 0 AND l.hits_count = 0 ) AS zero,
					SUM( l.used_fallback = 0 AND l.hits_count > 0 ) AS hit_searches,
					AVG( CASE WHEN l.used_fallback = 0 AND l.hits_count > 0 THEN l.hits_count END ) AS avg_hits,
					MAX( CASE WHEN l.used_fallback = 0 AND l.hits_count = 0 THEN l.created_at END ) AS last_zero_at
				FROM %i AS l
				INNER JOIN (
					SELECT DISTINCT query_term
					FROM %i
					WHERE created_at >= %s AND created_at <= %s
						AND used_fallback = 0 AND hits_count = 0
				) AS failed ON failed.query_term = l.query_term
				WHERE l.created_at >= %s AND l.created_at <= %s
				GROUP BY l.query_term, l.index_scope
				LIMIT %d',
				$table,
				$table,
				$start,
				$end,
				$start,
				$end,
				self::WORKLIST_LIMIT
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Terms that found nothing at least once in a range, for the worklist's
	 * "new this week" flag.
	 *
	 * @param string $start UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $end   UTC `Y-m-d H:i:s`, inclusive.
	 * @return string[]
	 */
	public static function failed_terms( string $start, string $end ): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$terms = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT query_term
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
					AND used_fallback = 0 AND hits_count = 0
				LIMIT %d',
				self::table(),
				$start,
				$end,
				self::WORKLIST_LIMIT
			)
		);

		return is_array( $terms ) ? array_map( 'strval', $terms ) : array();
	}

	/**
	 * Counts in 15-minute UTC buckets, for Build\Search_Log_Daily::series(),
	 * which moves each bucket onto its site-time day. 15 minutes fits every
	 * real timezone offset.
	 *
	 * @param string $start UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $end   UTC `Y-m-d H:i:s`, inclusive.
	 * @return array Rows of {bucket (UTC `Y-m-d H:i:s`), total, zero, non_fallback}.
	 */
	public static function daily( string $start, string $end ): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		// %% is a literal % for DATE_FORMAT once prepare() has run.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT CONCAT( DATE_FORMAT( created_at, '%%Y-%%m-%%d %%H:' ), LPAD( FLOOR( MINUTE( created_at ) / 15 ) * 15, 2, '0' ), ':00' ) AS bucket,
					COUNT(*) AS total,
					SUM( used_fallback = 0 AND hits_count = 0 ) AS zero,
					SUM( used_fallback = 0 ) AS non_fallback
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
				GROUP BY bucket",
				self::table(),
				$start,
				$end
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * How many searches took each response time, for
	 * Build\Search_Log_Report::timing(). Grouped in SQL so a long range
	 * doesn't send every row to PHP.
	 *
	 * @param string $start UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $end   UTC `Y-m-d H:i:s`, inclusive.
	 * @return array Rows of {ms, n}.
	 */
	public static function timing( string $start, string $end ): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT response_time_ms AS ms, COUNT(*) AS n
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
				GROUP BY response_time_ms',
				self::table(),
				$start,
				$end
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Rows to export, for Search_Log_Csv::rows().
	 *
	 * One chunk of the range, oldest first: the rows after $after_id, up to
	 * $limit. Paging by id (which is insert order; a dedupe update never
	 * moves created_at) keeps memory flat however big the range is.
	 * Columns are aliased to the keys Search_Log_Csv reads.
	 *
	 * @param string $start    UTC `Y-m-d H:i:s`, inclusive.
	 * @param string $end      UTC `Y-m-d H:i:s`, inclusive.
	 * @param int    $after_id The last id already exported; 0 to start.
	 * @param int    $limit    Most rows to return.
	 * @return array Rows of {id, created_at, query_term, index_scope, hits, response_time_ms, fallback}.
	 */
	public static function csv( string $start, string $end, int $after_id, int $limit ): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, created_at, query_term, index_scope, hits_count AS hits, response_time_ms, used_fallback AS fallback
				FROM %i
				WHERE created_at >= %s AND created_at <= %s AND id > %d
				ORDER BY id ASC
				LIMIT %d',
				$table,
				$start,
				$end,
				$after_id,
				max( 1, $limit )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Replace stored terms that match an other name with the placeholder.
	 *
	 * Runs when the mask list gains names, so a name added after it was
	 * searched doesn't stay readable in the log.
	 *
	 * @param string[] $folded_names Output of Build\Search_Log_Mask::names().
	 * @return int Rows masked.
	 */
	public static function mask_existing( array $folded_names ): int {
		if ( empty( $folded_names ) || ! self::installed() ) {
			return 0;
		}

		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; table name comes from $wpdb, values are prepared.
		$terms = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT query_term FROM {$table} WHERE query_term <> %s", Search_Log_Mask::PLACEHOLDER ) );

		list( $one, $two ) = Search_Log_Masks::typo_sizes();

		$masked = 0;
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$term = (string) $term;
			if ( ! Search_Log_Mask::masked( $term, $folded_names, 'remove_accents', $one, $two ) ) {
				continue;
			}

			// The WHERE holds the other name: keep it out of the error log.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			$updated = self::quietly( fn() => $wpdb->update( $table, array( 'query_term' => Search_Log_Mask::PLACEHOLDER ), array( 'query_term' => $term ), array( '%s' ), array( '%s' ) ) );
			if ( false === $updated ) {
				lwtv_plugin()->debug_log( 'search-logs', 'mask_existing(): an update failed.' );
				continue;
			}
			$masked += (int) $updated;
		}

		return $masked;
	}
}
