<?php
/**
 * PWA Settings: site options for the companion app.
 *
 * Whether the theme shows the web app banner that points visitors to
 * pwa.lezwatchtv.com, whether show pages display the viewer score, and the
 * Minimum viewer ratings for it (#757). Saved through the Settings API (options.php), so settings_fields()
 * supplies the nonce. Editors can open the page and see the values; only
 * administrators can change them, and options.php checks that server-side.
 * See docs/architecture/app-api.md#pwa-settings-page.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu;

use LWTV\Rest_API\Build\Viewer_Aggregates;
use LWTV\Rest_API\Build\Viewer_Guard;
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
	 * Whether show pages display the viewer score line under the score discs.
	 * Missing means off: the scores are still pulled, reviewed and sent to
	 * the app, only the show page leaves them out.
	 */
	const OPTION_DISPLAY_VIEWER = 'lwtv_pwa_display_viewer_scores';

	/**
	 * Fewest viewer ratings a show needs before its viewer score is published.
	 * Missing means Viewer_Aggregates::DEFAULT_MIN_VOTES; never below its FLOOR.
	 */
	const OPTION_MIN_VOTES = 'lwtv_pwa_viewer_min_votes';

	/**
	 * The hold guard's defaults: hold a new score that moves by more than
	 * OPTION_HOLD_DELTA on a show with fewer than OPTION_HOLD_VOTES ratings.
	 * A show's own values override them. Missing means Viewer_Guard's defaults.
	 */
	const OPTION_HOLD_DELTA = 'lwtv_pwa_viewer_hold_delta';
	const OPTION_HOLD_VOTES = 'lwtv_pwa_viewer_hold_votes';

	/**
	 * Who changed the viewer score settings, when, and from what. The
	 * newest SETTINGS_LOG_KEEP are kept.
	 */
	const OPTION_SETTINGS_LOG = 'lwtv_viewer_score_settings_log';
	const SETTINGS_LOG_KEEP   = 100;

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
		add_filter( 'lwtv_show_viewer_score', array( $this, 'filter_viewer_score' ) );

		foreach ( array( self::OPTION_DISPLAY_VIEWER, self::OPTION_MIN_VOTES, self::OPTION_HOLD_DELTA, self::OPTION_HOLD_VOTES ) as $option ) {
			add_action( 'update_option_' . $option, array( $this, 'log_change' ), 10, 3 );
			add_action( 'add_option_' . $option, array( $this, 'log_added' ), 10, 2 );
		}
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
			self::OPTION_DISPLAY_VIEWER,
			array(
				'type'              => 'boolean',
				'description'       => __( 'Whether show pages display the viewer score.', 'lwtv-underscores' ),
				'sanitize_callback' => array( self::class, 'sanitize_bool' ),
				'default'           => false,
				'show_in_rest'      => false,
			)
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
			self::OPTION_DISPLAY_VIEWER,
			__( 'Display Viewer Scores', 'lwtv-underscores' ),
			array( $this, 'field_display_viewer' ),
			self::SLUG,
			'lwtv_pwa_viewer',
			array( 'label_for' => self::OPTION_DISPLAY_VIEWER )
		);

		add_settings_field(
			self::OPTION_MIN_VOTES,
			__( 'Minimum viewer ratings', 'lwtv-underscores' ),
			array( $this, 'field_min_votes' ),
			self::SLUG,
			'lwtv_pwa_viewer',
			array( 'label_for' => self::OPTION_MIN_VOTES )
		);

		register_setting(
			self::GROUP,
			self::OPTION_HOLD_DELTA,
			array(
				'type'              => 'number',
				'description'       => __( 'Hold a new viewer score for review when it moves by more than this.', 'lwtv-underscores' ),
				'sanitize_callback' => array( self::class, 'sanitize_hold_delta' ),
				'default'           => Viewer_Guard::DEFAULT_DELTA,
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::GROUP,
			self::OPTION_HOLD_VOTES,
			array(
				'type'              => 'integer',
				'description'       => __( 'Hold a new viewer score for review only on shows with fewer ratings than this.', 'lwtv-underscores' ),
				'sanitize_callback' => array( self::class, 'sanitize_hold_votes' ),
				'default'           => Viewer_Guard::DEFAULT_VOTES,
				'show_in_rest'      => false,
			)
		);

		add_settings_field(
			self::OPTION_HOLD_DELTA,
			__( 'Hold if it moves by more than', 'lwtv-underscores' ),
			array( $this, 'field_hold_delta' ),
			self::SLUG,
			'lwtv_pwa_viewer',
			array( 'label_for' => self::OPTION_HOLD_DELTA )
		);

		add_settings_field(
			self::OPTION_HOLD_VOTES,
			__( 'Hold if fewer ratings than', 'lwtv-underscores' ),
			array( $this, 'field_hold_votes' ),
			self::SLUG,
			'lwtv_pwa_viewer',
			array( 'label_for' => self::OPTION_HOLD_VOTES )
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
	 * The hold guard's default amount.
	 *
	 * @return float
	 */
	public static function hold_delta(): float {
		return Viewer_Guard::delta( get_option( self::OPTION_HOLD_DELTA, Viewer_Guard::DEFAULT_DELTA ) ) ?? Viewer_Guard::DEFAULT_DELTA;
	}

	/**
	 * The hold guard's default vote limit.
	 *
	 * @return int
	 */
	public static function hold_votes(): int {
		return Viewer_Guard::vote_limit( get_option( self::OPTION_HOLD_VOTES, Viewer_Guard::DEFAULT_VOTES ) ) ?? Viewer_Guard::DEFAULT_VOTES;
	}

	/**
	 * The hold amount as saved: blank or garbled is the default.
	 *
	 * @param mixed $value Posted value.
	 *
	 * @return float
	 */
	public static function sanitize_hold_delta( $value ): float {
		return Viewer_Guard::delta( $value ) ?? Viewer_Guard::DEFAULT_DELTA;
	}

	/**
	 * The vote limit as saved: blank or garbled is the default.
	 *
	 * @param mixed $value Posted value.
	 *
	 * @return int
	 */
	public static function sanitize_hold_votes( $value ): int {
		return Viewer_Guard::vote_limit( $value ) ?? Viewer_Guard::DEFAULT_VOTES;
	}

	/**
	 * Log a change to a viewer score setting.
	 *
	 * @param mixed  $old_value The old value.
	 * @param mixed  $value     The new value.
	 * @param string $option    The option name.
	 *
	 * @return void
	 */
	public function log_change( $old_value, $value, $option ): void {
		if ( (string) $old_value === (string) $value ) {
			return;
		}

		$user = wp_get_current_user();
		$log  = self::settings_log( self::SETTINGS_LOG_KEEP );
		$log  = array_reverse( $log );

		$log[] = array(
			'time'       => time(),
			'user_id'    => (int) $user->ID,
			'user_login' => (string) $user->user_login,
			'option'     => (string) $option,
			'old'        => $old_value,
			'new'        => $value,
		);

		update_option( self::OPTION_SETTINGS_LOG, array_slice( $log, -self::SETTINGS_LOG_KEEP ), false );
	}

	/**
	 * Log the first save of a viewer score setting, when it didn't exist yet.
	 *
	 * @param string $option The option name.
	 * @param mixed  $value  The new value.
	 *
	 * @return void
	 */
	public function log_added( $option, $value ): void {
		$this->log_change( '', $value, $option );
	}

	/**
	 * The settings log, newest first.
	 *
	 * @param int $limit How many rows.
	 *
	 * @return array
	 */
	public static function settings_log( int $limit = 10 ): array {
		$log = get_option( self::OPTION_SETTINGS_LOG, array() );
		$log = is_array( $log ) ? array_filter( $log, 'is_array' ) : array();

		return array_slice( array_reverse( $log ), 0, $limit );
	}

	/**
	 * One settings log row as a sentence.
	 *
	 * @param array $row A log row.
	 *
	 * @return string
	 */
	public static function settings_log_line( array $row ): string {
		$labels = array(
			self::OPTION_DISPLAY_VIEWER => __( 'Display Viewer Scores', 'lwtv-underscores' ),
			self::OPTION_MIN_VOTES      => __( 'Minimum viewer ratings', 'lwtv-underscores' ),
			self::OPTION_HOLD_DELTA     => __( 'Hold if it moves by more than', 'lwtv-underscores' ),
			self::OPTION_HOLD_VOTES     => __( 'Hold if fewer ratings than', 'lwtv-underscores' ),
		);
		$option = (string) ( $row['option'] ?? '' );
		$old    = $row['old'] ?? '';
		$new    = $row['new'] ?? null;

		// A checkbox saves true/false, which would print as 1 and nothing.
		if ( self::OPTION_DISPLAY_VIEWER === $option ) {
			$old = ( '' === (string) $old ) ? '' : ( wp_validate_boolean( $old ) ? __( 'on', 'lwtv-underscores' ) : __( 'off', 'lwtv-underscores' ) );
			$new = wp_validate_boolean( $new ) ? __( 'on', 'lwtv-underscores' ) : __( 'off', 'lwtv-underscores' );
		}

		return sprintf(
			/* translators: 1: date and time; 2: user login; 3: setting name; 4: new value; 5: old value. */
			__( '%1$s, %2$s: %3$s set to %4$s (was %5$s)', 'lwtv-underscores' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $row['time'] ?? 0 ) ),
			(string) ( $row['user_login'] ?? '' ),
			$labels[ $option ] ?? $option,
			is_scalar( $new ) ? (string) $new : '',
			( is_scalar( $old ) && '' !== (string) $old ) ? (string) $old : __( 'unset', 'lwtv-underscores' )
		);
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
	 * Whether show pages display the viewer score. Defaults to off.
	 *
	 * @return bool
	 */
	public static function display_viewer_scores(): bool {
		return wp_validate_boolean( get_option( self::OPTION_DISPLAY_VIEWER, false ) );
	}

	/**
	 * Hide the show page's viewer score line when the setting is off.
	 *
	 * @param bool $show Whether the theme would show it.
	 *
	 * @return bool
	 */
	public function filter_viewer_score( $show ): bool {
		return (bool) $show && self::display_viewer_scores();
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
						/* translators: 1: date and time, 2: shows listed by the web app, 3: shows with a published viewer score, 4: shows held for review, 5: how the Slack digest went. */
						__( 'Last pull: %1$s. The web app listed %2$d shows; %3$d have a published viewer score; %4$d are held for review. Slack digest: %5$s.', 'lwtv-underscores' ),
						$when,
						(int) $last['listed'],
						(int) $last['published'],
						(int) ( $last['held'] ?? 0 ),
						( '' !== (string) ( $last['digest'] ?? '' ) ) ? (string) $last['digest'] : __( 'not recorded', 'lwtv-underscores' )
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
	 * The Display Viewer Scores checkbox.
	 *
	 * @return void
	 */
	public function field_display_viewer(): void {
		printf(
			'<input type="checkbox" id="%1$s" name="%1$s" value="1" %2$s %3$s /> <span class="description">%4$s</span>',
			esc_attr( self::OPTION_DISPLAY_VIEWER ),
			checked( self::display_viewer_scores(), true, false ),
			disabled( self::can_save(), false, false ),
			esc_html__( 'When unchecked, show pages leave out the viewer score under the Show Scores. Scores are still pulled, held for review and sent to the app.', 'lwtv-underscores' )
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
	 * The hold amount field.
	 *
	 * @return void
	 */
	public function field_hold_delta(): void {
		printf(
			'<input type="number" id="%1$s" name="%1$s" value="%2$s" min="%3$s" max="%4$s" step="0.1" class="small-text" %5$s /> <p class="description">%6$s</p>',
			esc_attr( self::OPTION_HOLD_DELTA ),
			esc_attr( (string) self::hold_delta() ),
			esc_attr( (string) Viewer_Guard::MIN_DELTA ),
			esc_attr( (string) Viewer_Guard::MAX_DELTA ),
			disabled( self::can_save(), false, false ),
			esc_html__( 'Out of 5. A new viewer score that moves by more than this from the published one is held for an editor to approve, on shows with fewer ratings than the limit below. A show can have its own values on its edit screen.', 'lwtv-underscores' )
		);
	}

	/**
	 * The vote limit field, with a warning when it can never hold anything.
	 *
	 * @return void
	 */
	public function field_hold_votes(): void {
		printf(
			'<input type="number" id="%1$s" name="%1$s" value="%2$d" min="0" step="1" class="small-text" %3$s /> <p class="description">%4$s</p>',
			esc_attr( self::OPTION_HOLD_VOTES ),
			(int) self::hold_votes(),
			disabled( self::can_save(), false, false ),
			esc_html__( 'Shows with this many ratings or more are never held. 0 turns the guard off.', 'lwtv-underscores' )
		);

		if ( self::hold_votes() > 0 && self::hold_votes() <= self::viewer_min_votes() ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'The guard only holds shows with fewer ratings than its limit, so with this limit at or below Minimum viewer ratings it never holds anything.', 'lwtv-underscores' )
			);
		}

		$log = self::settings_log();
		if ( empty( $log ) ) {
			return;
		}

		echo '<p><strong>' . esc_html__( 'Recent changes', 'lwtv-underscores' ) . '</strong></p><ul class="ul-disc">';
		foreach ( $log as $row ) {
			echo '<li>' . esc_html( self::settings_log_line( $row ) ) . '</li>';
		}
		echo '</ul>';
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
