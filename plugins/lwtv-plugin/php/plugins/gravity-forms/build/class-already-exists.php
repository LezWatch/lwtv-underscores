<?php
/**
 * Name: Already Exists
 * Description: Pure Yes/No value for the To Add "Already Exists" column.
 *
 * Tells a volunteer at a glance whether a row means editing something on
 * LWTV or creating it. Edit suggestions always come from a page that is on
 * the site, so they are always Yes. A new-content submission is Yes when its
 * show is live on LWTV (the same published-title-or-alternate-title match the
 * submit-time duplicate check uses), No otherwise. No WordPress calls, so it
 * is unit-testable.
 *
 * @package LWTV
 */

namespace LWTV\Plugins\Gravity_Forms\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Already_Exists {

	/**
	 * To Add header text, and the two values written under it.
	 */
	const HEADER = 'Already Exists';
	const YES    = 'Yes';
	const NO     = 'No';

	/**
	 * Value for an edit suggestion from a show, character or actor page.
	 *
	 * @return string
	 */
	public static function for_edit(): string {
		return self::YES;
	}

	/**
	 * Value for a new-content submission.
	 *
	 * @param int[] $live_show_ids IDs of published shows matching the submitted show title.
	 * @return string
	 */
	public static function for_new_content( array $live_show_ids ): string {
		foreach ( $live_show_ids as $id ) {
			if ( (int) $id > 0 ) {
				return self::YES;
			}
		}
		return self::NO;
	}
}
