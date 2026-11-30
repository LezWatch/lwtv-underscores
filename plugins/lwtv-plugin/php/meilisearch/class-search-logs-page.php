<?php
/**
 * Name: Search Logs Page
 * Description: Search > MS Logs, the search server's recent tasks.
 *
 * Admins only. Third under the Search menu, after Settings and Synonyms and
 * before Compare. The page is the admin React app (the `admin/` npm
 * workspace) reading GET lwtv/v1/meili-settings/tasks; this class only adds
 * its submenu item, prints the mount point and loads the build on its own
 * screen.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Logs_Page {

	const SLUG       = 'lwtv_meili_logs';
	const CAPABILITY = 'manage_options';

	/**
	 * Hook suffix of the page, set when the menu item is added.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Register the hooks. After Settings (20) and Synonyms (21), before Compare (23).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 22 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the page under the Search menu, labelled MS Logs.
	 *
	 * @return void
	 */
	public function admin_menu(): void {
		$hook = add_submenu_page( Search_Menu::PARENT, __( 'Meilisearch Logs', 'lwtv-underscores' ), __( 'MS Logs', 'lwtv-underscores' ), self::CAPABILITY, self::SLUG, array( $this, 'render' ) );

		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Load the app on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		// The tasks route lives with the Settings routes.
		$loaded = Admin_App::enqueue( 'lwtvMeiliSettings', array( 'restPath' => 'lwtv/v1/meili-settings' ) );
		if ( ! $loaded ) {
			add_action( 'admin_notices', array( Admin_App::class, 'missing_build_notice' ) );
		}
	}

	/**
	 * The mount point for the app.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Meilisearch Logs', 'lwtv-underscores' ); ?></h1>
			<div id="lwtv-meili-logs-root"></div>
			<noscript><p><?php esc_html_e( 'The Meilisearch Logs page needs JavaScript.', 'lwtv-underscores' ); ?></p></noscript>
		</div>
		<?php
	}
}
