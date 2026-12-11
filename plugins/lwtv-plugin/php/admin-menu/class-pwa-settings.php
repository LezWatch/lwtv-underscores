<?php
/**
 * PWA Settings: site options for the companion app.
 *
 * For now one setting: whether the theme shows the web app banner that points
 * visitors to pwa.lezwatchtv.com. Saved through the Settings API (options.php),
 * so settings_fields() supplies the nonce. See
 * docs/architecture/app-api.md#pwa-settings-page.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pwa_Settings {

	const SLUG       = 'lwtv_pwa_settings';
	const CAPABILITY = Pwa_Menu::CAPABILITY;

	/**
	 * Settings group: the option_page value options.php checks.
	 */
	const GROUP = 'lwtv_pwa_settings';

	/**
	 * Whether the web app banner shows. Missing means on, so a site that has
	 * never saved the page keeps the banner.
	 */
	const OPTION_BANNER = 'lwtv_pwa_show_banner';

	/**
	 * Hooks that must run on every request, not just on `admin_menu`: the
	 * banner check runs on the front end, and the setting must be registered
	 * when options.php saves it. Called from the Admin_Menu component.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		// options.php wants manage_options by default; editors open this page.
		add_filter( 'option_page_capability_' . self::GROUP, array( $this, 'capability' ) );
		add_filter( 'lwtv_show_app_banner', array( $this, 'filter_banner' ) );
	}

	/**
	 * Add the submenu with the parent's slug, so the first item reads
	 * "Settings" rather than repeating the menu name. Called from Pwa_Menu.
	 *
	 * @return void
	 */
	public function init(): void {
		$title = __( 'Settings', 'lwtv-underscores' );
		add_submenu_page( Pwa_Menu::PARENT, __( 'PWA Settings', 'lwtv-underscores' ), $title, self::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Register the option, its section and its field.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			self::OPTION_BANNER,
			array(
				'type'              => 'boolean',
				'description'       => __( 'Whether the web app banner shows on the site.', 'lwtv-underscores' ),
				'sanitize_callback' => array( self::class, 'sanitize_bool' ),
				'default'           => true,
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'lwtv_pwa_banner',
			__( 'Web App Banner', 'lwtv-underscores' ),
			array( $this, 'section_banner' ),
			self::SLUG
		);

		add_settings_field(
			self::OPTION_BANNER,
			__( 'Show Banner?', 'lwtv-underscores' ),
			array( $this, 'field_banner' ),
			self::SLUG,
			'lwtv_pwa_banner',
			array( 'label_for' => self::OPTION_BANNER )
		);
	}

	/**
	 * Capability for saving the settings group.
	 *
	 * @return string
	 */
	public function capability(): string {
		return self::CAPABILITY;
	}

	/**
	 * Checkbox to boolean. An unchecked box isn't posted, so options.php
	 * passes null, which is false.
	 *
	 * @param mixed $value Posted value.
	 *
	 * @return bool
	 */
	public static function sanitize_bool( $value ): bool {
		return wp_validate_boolean( $value );
	}

	/**
	 * Whether the banner is switched on. Defaults to on.
	 *
	 * @return bool
	 */
	public static function show_banner(): bool {
		return wp_validate_boolean( get_option( self::OPTION_BANNER, true ) );
	}

	/**
	 * Hide the banner when the setting is off. Never turns it on where the
	 * theme already hid it (the web-apps pages).
	 *
	 * @param bool $show Whether the theme would show it.
	 *
	 * @return bool
	 */
	public function filter_banner( $show ): bool {
		return (bool) $show && self::show_banner();
	}

	/**
	 * Section intro.
	 *
	 * @return void
	 */
	public function section_banner(): void {
		echo '<p>' . esc_html__( 'The dismissible banner at the top of the site that points visitors to the web app.', 'lwtv-underscores' ) . '</p>';
	}

	/**
	 * The Show Banner? checkbox.
	 *
	 * @return void
	 */
	public function field_banner(): void {
		printf(
			'<input type="checkbox" id="%1$s" name="%1$s" value="1" %2$s /> <span class="description">%3$s</span>',
			esc_attr( self::OPTION_BANNER ),
			checked( self::show_banner(), true, false ),
			esc_html__( 'When unchecked, the banner and its script are not loaded on any page.', 'lwtv-underscores' )
		);
	}

	/**
	 * Page content.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'lwtv-underscores' ) );
		}

		include __DIR__ . '/templates/pwa-settings.php';
	}
}
