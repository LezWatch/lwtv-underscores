<?php
/**
 * PWA Settings: site options for the companion app.
 *
 * Whether the theme shows the web app banner that points visitors to
 * pwa.lezwatchtv.com, and the Minimum viewer ratings for the viewer score
 * (#757). Saved through the Settings API (options.php), so settings_fields()
 * supplies the nonce. Editors can open the page and see the values; only
 * administrators can change them, and options.php checks that server-side.
 * See docs/architecture/app-api.md#pwa-settings-page.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu;

use LWTV\Rest_API\Build\Viewer_Aggregates;
use LWTV\Schedulers\Viewer_Score_Task;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pwa_Settings {

	const SLUG       = 'lwtv_pwa_settings';
	const CAPABILITY = Pwa_Menu::CAPABILITY;

	/**
	 * Needed to change any setting here. Editors open the page with
	 * CAPABILITY but can't save it.
	 */
	const SAVE_CAPABILITY = 'manage_options';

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
	 * Fewest viewer ratings a show needs before its viewer score is published.
	 * Missing means Viewer_Aggregates::DEFAULT_MIN_VOTES; never below its FLOOR.
	 */
	const OPTION_MIN_VOTES = 'lwtv_pwa_viewer_min_votes';

	/**
	 * Hooks that must run on every request, not just on `admin_menu`: the
	 * banner check runs on the front end, and the setting must be registered
	 * when options.php saves it. Called from the Admin_Menu component.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		// Editors open this page, but only administrators may save it.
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
	 * Register the options, their sections and their fields.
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

		register_setting(
			self::GROUP,
			self::OPTION_MIN_VOTES,
			array(
				'type'              => 'integer',
				'description'       => __( 'Fewest viewer ratings a show needs before its viewer score is published.', 'lwtv-underscores' ),
				'sanitize_callback' => array( Viewer_Aggregates::class, 'min_votes' ),
				'default'           => Viewer_Aggregates::DEFAULT_MIN_VOTES,
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'lwtv_pwa_viewer',
			__( 'Viewer Score', 'lwtv-underscores' ),
			array( $this, 'section_viewer' ),
			self::SLUG
		);

		add_settings_field(
			self::OPTION_MIN_VOTES,
			__( 'Minimum viewer ratings', 'lwtv-underscores' ),
			array( $this, 'field_min_votes' ),
			self::SLUG,
			'lwtv_pwa_viewer',
			array( 'label_for' => self::OPTION_MIN_VOTES )
		);
	}

	/**
	 * Capability for saving the settings group: administrators only. options.php
	 * checks it before it saves anything, so a disabled field isn't the only
	 * thing stopping an editor.
	 *
	 * @return string
	 */
	public function capability(): string {
		return self::SAVE_CAPABILITY;
	}

	/**
	 * Whether the current user can change these settings.
	 *
	 * @return bool
	 */
	public static function can_save(): bool {
		return current_user_can( self::SAVE_CAPABILITY );
	}

	/**
	 * Minimum viewer ratings. Defaults to Viewer_Aggregates::DEFAULT_MIN_VOTES.
	 *
	 * @return int
	 */
	public static function viewer_min_votes(): int {
		return Viewer_Aggregates::min_votes( get_option( self::OPTION_MIN_VOTES, Viewer_Aggregates::DEFAULT_MIN_VOTES ) );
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
			'<input type="checkbox" id="%1$s" name="%1$s" value="1" %2$s %3$s /> <span class="description">%4$s</span>',
			esc_attr( self::OPTION_BANNER ),
			checked( self::show_banner(), true, false ),
			disabled( self::can_save(), false, false ),
			esc_html__( 'When unchecked, the banner and its script are not loaded on any page.', 'lwtv-underscores' )
		);
	}

	/**
	 * Viewer Score section intro, and how the last pull went.
	 *
	 * @return void
	 */
	public function section_viewer(): void {
		echo '<p>' . esc_html__( 'Viewer scores come from ratings in the web app, pulled every Sunday. Below the minimum, a show has no viewer score on the site or in the app.', 'lwtv-underscores' ) . '</p>';

		$last = Viewer_Score_Task::last_pull();
		if ( null === $last ) {
			echo '<p>' . esc_html__( 'Last pull: none yet.', 'lwtv-underscores' ) . '</p>';
			return;
		}

		$when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] );

		if ( $last['ok'] ) {
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: date and time, 2: shows listed by the web app, 3: shows with a published viewer score. */
						__( 'Last pull: %1$s. The web app listed %2$d shows; %3$d have a published viewer score.', 'lwtv-underscores' ),
						$when,
						(int) $last['listed'],
						(int) $last['published']
					)
				)
			);
			return;
		}

		printf(
			'<div class="notice notice-error inline"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: date and time, 2: the error. */
					__( 'Last pull failed: %1$s. %2$s Scores from the previous pull are unchanged.', 'lwtv-underscores' ),
					$when,
					(string) $last['error']
				)
			)
		);
	}

	/**
	 * The Minimum viewer ratings field.
	 *
	 * @return void
	 */
	public function field_min_votes(): void {
		printf(
			'<input type="number" id="%1$s" name="%1$s" value="%2$d" min="%3$d" step="1" class="small-text" %4$s /> <p class="description">%5$s</p>',
			esc_attr( self::OPTION_MIN_VOTES ),
			(int) self::viewer_min_votes(),
			(int) Viewer_Aggregates::FLOOR,
			disabled( self::can_save(), false, false ),
			esc_html(
				sprintf(
					/* translators: %d: the lowest allowed value. */
					__( 'A show needs at least this many ratings before its viewer score is shown. It can\'t go below %d: with fewer raters, each one could work out how the others voted.', 'lwtv-underscores' ),
					(int) Viewer_Aggregates::FLOOR
				)
			)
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
