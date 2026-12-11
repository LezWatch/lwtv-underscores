<?php
/**
 * Name: Search Log Dismissals
 * Description: Failed searches an admin has dismissed from the Analytics
 * worklist, one row per term and scope.
 *
 * A term is matched by Build\Search_Log_Worklist::key(), so every spelling of
 * it is dismissed together; each scope is dismissed on its own.
 * Build\Search_Log_Worklist decides when a dismissed scope comes back. Clearing the search log leaves this table alone,
 * and a masked term ("(hidden name)") is never stored.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

use LWTV\Meilisearch\Build\Search_Log_Entry;
use LWTV\Meilisearch\Build\Search_Log_Mask;
use LWTV\Meilisearch\Build\Search_Log_Worklist;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Dismissals {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'lwtv_search_dismissed_db_version';

	/**
	 * Transient set when the table could not be created, to stop retries.
	 */
	const INSTALL_FAILED_TRANSIENT = 'lwtv_search_dismissed_install_failed';

	/**
	 * Longest term, matching the log's query_term column.
	 */
	const MAX_LENGTH = 191;

	/**
	 * Table name, with prefix.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'lwtv_search_dismissed';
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
  term_key VARCHAR(191) NOT NULL DEFAULT '',
  index_scope VARCHAR(32) NOT NULL DEFAULT 'all',
  term VARCHAR(191) NOT NULL DEFAULT '',
  dismissed_at DATETIME NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY term_scope (term_key, index_scope)
) {$charset};";

		dbDelta( $sql );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema check.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			lwtv_plugin()->debug_log( 'search-logs', 'Search_Log_Dismissals::maybe_install(): table was not created: ' . $wpdb->last_error );
			set_transient( self::INSTALL_FAILED_TRANSIENT, 1, 10 * MINUTE_IN_SECONDS );
			return;
		}

		delete_transient( self::INSTALL_FAILED_TRANSIENT );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Install if needed, then say whether the table is there to use.
	 *
	 * @return bool
	 */
	private static function ready(): bool {
		self::maybe_install();
		return get_option( self::DB_VERSION_OPTION ) === self::DB_VERSION;
	}

	/**
	 * Every dismissal, for Build\Search_Log_Worklist::build().
	 *
	 * @return array Rows of {term (the key), scope, dismissed_at (UTC `Y-m-d H:i:s`)}.
	 */
	public static function all(): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT term_key AS term, index_scope AS scope, dismissed_at FROM %i', self::table() ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Dismissals for the admin's list, newest first.
	 *
	 * @return array Rows of {term, scope, dismissed_at (UTC), user_id}.
	 */
	public static function recent(): array {
		if ( ! self::ready() ) {
			return array();
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT term, index_scope AS scope, dismissed_at, user_id FROM %i ORDER BY dismissed_at DESC, id DESC', self::table() ),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Dismiss a term in one scope. Dismissing it again restarts its hold.
	 *
	 * @param string $term    Term as the worklist showed it.
	 * @param string $scope   Scope (Build\Search_Log_Entry::SCOPES).
	 * @param int    $user_id Admin who dismissed it.
	 * @return bool False when the term can't be dismissed or the write failed.
	 */
	public static function dismiss( string $term, string $scope, int $user_id ): bool {
		$term = self::clean( $term );
		if ( '' === $term || ! self::valid_scope( $scope ) || ! self::ready() ) {
			return false;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$ok = Search_Log_Store::quietly(
			fn() => $wpdb->replace(
				self::table(),
				array(
					'term_key'     => Search_Log_Worklist::key( $term ),
					'index_scope'  => $scope,
					'term'         => $term,
					'dismissed_at' => gmdate( 'Y-m-d H:i:s' ),
					'user_id'      => $user_id,
				),
				array( '%s', '%s', '%s', '%s', '%d' )
			)
		);

		// No last_error in the log line: it can quote the term.
		if ( false === $ok ) {
			lwtv_plugin()->debug_log( 'search-logs', 'Search_Log_Dismissals::dismiss() failed.' );
			return false;
		}

		return true;
	}

	/**
	 * Undo a dismissal.
	 *
	 * @param string $term  Term, any spelling.
	 * @param string $scope Scope.
	 * @return bool True when a dismissal was removed.
	 */
	public static function undo( string $term, string $scope ): bool {
		$term = self::clean( $term );
		if ( '' === $term || ! self::valid_scope( $scope ) || ! self::ready() ) {
			return false;
		}

		global $wpdb;

		// Every key the term has had, so a dismissal stored before leading
		// articles were dropped from keys is undone too.
		$total = 0;
		foreach ( Search_Log_Worklist::keys_of( $term ) as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
			$deleted = Search_Log_Store::quietly(
				fn() => $wpdb->delete(
					self::table(),
					array(
						'term_key'    => $key,
						'index_scope' => $scope,
					),
					array( '%s', '%s' )
				)
			);
			$total  += is_int( $deleted ) ? $deleted : 0;
		}

		return $total > 0;
	}

	/**
	 * Whether a scope is one the log stores.
	 *
	 * @param string $scope Scope.
	 * @return bool
	 */
	public static function valid_scope( string $scope ): bool {
		return in_array( $scope, Search_Log_Entry::SCOPES, true );
	}

	/**
	 * Trim a term, refusing masked and over-long ones.
	 *
	 * @param string $term Raw term.
	 * @return string The term, or '' when it can't be stored.
	 */
	private static function clean( string $term ): string {
		$term = trim( (string) preg_replace( '/\s+/u', ' ', $term ) );

		if ( Search_Log_Mask::PLACEHOLDER === $term || mb_strlen( $term ) > self::MAX_LENGTH || '' === Search_Log_Worklist::key( $term ) ) {
			return '';
		}

		return $term;
	}
}
