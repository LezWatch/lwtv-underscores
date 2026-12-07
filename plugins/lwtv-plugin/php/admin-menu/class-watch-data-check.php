<?php
/*
 * Watch Data Check
 *
 * The admin-only page for the watch-provider checks. They create, assign and
 * retire provider terms and fire live URL sweeps, so editors don't get them.
 * The page itself is Validation's: same registry, picker, counts and intro,
 * filtered to the entries whose `page` is this one.
 *
 * See docs/architecture/validation-screen.md#pages.
 */

namespace LWTV\Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Watch_Data_Check {

	/**
	 * Page slug, also the `page` key of the TOOL_TABS entries shown here.
	 */
	const PAGE = 'lwtv_watch_data_check';

	/**
	 * Capability for the page and for every admin-post action on it.
	 *
	 * The same as API Usage and Exclusions. Validator\Watch_Providers and
	 * Validator\Watch_Term_Check use it as their CAP_MANAGE.
	 */
	const CAPABILITY = 'activate_plugins';

	/**
	 * Register the submenu.
	 *
	 * Called from inside Admin_Menu's admins-only block, so the menu item is
	 * hidden from everyone else; the capability here refuses a typed URL.
	 *
	 * @return void
	 */
	public function init(): void {
		add_submenu_page( 'lwtv', 'Watch Data Check', 'Watch Data Check', self::CAPABILITY, self::PAGE, array( $this, 'settings_page' ) );
	}

	/**
	 * Page content.
	 *
	 * @return void
	 */
	public static function settings_page(): void {
		Validation::render( self::PAGE, __( 'Watch Data Check', 'lwtv-underscores' ) );
	}
}
