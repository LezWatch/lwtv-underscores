<?php
/**
 * Name: Search Analytics Access
 * Description: What the Search Analytics screen is sent for an admin or an editor.
 *
 * Editors get a read-only screen. They aren't sent the links to admin-only
 * screens or the CSV download's nonce, and canManage tells the app to hide
 * every write control. Hiding is not the security boundary: the REST routes
 * and the CSV handler check the capability on their own.
 *
 * Pure: no WordPress, no I/O.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Analytics_Access {

	/**
	 * Config keys only admins are sent: the CSV download (with its nonce),
	 * Search → Synonyms and Search → Compare.
	 */
	const ADMIN_ONLY = array( 'csvUrl', 'rulesUrl', 'compareUrl' );

	/**
	 * The screen's start-up config for this user.
	 *
	 * @param array<string, mixed> $config     Everything an admin is sent.
	 * @param bool                 $can_manage The user can change analytics (manage_options).
	 * @return array<string, mixed>
	 */
	public static function screen_config( array $config, bool $can_manage ): array {
		if ( ! $can_manage ) {
			$config = array_diff_key( $config, array_flip( self::ADMIN_ONLY ) );
		}

		$config['canManage'] = $can_manage;

		return $config;
	}
}
