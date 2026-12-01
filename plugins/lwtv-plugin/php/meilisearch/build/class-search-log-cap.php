<?php
/**
 * Name: Search Log Cap
 * Description: The per-minute cap on logged searches, so a flood of public
 * requests can't fill the table.
 *
 * Pure: no WordPress, no I/O. The caller counts this minute's rows in the
 * table; this decides whether another row fits.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Cap {

	/**
	 * Rows allowed per UTC minute.
	 */
	const CAP = 120;

	/**
	 * Is there room for another row?
	 *
	 * @param int $count Rows already logged this minute.
	 * @return bool
	 */
	public static function allow( int $count ): bool {
		return $count < self::CAP;
	}
}
