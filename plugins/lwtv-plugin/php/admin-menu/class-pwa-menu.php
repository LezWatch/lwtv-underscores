<?php
/**
 * PWA Management: the top-level admin menu for the companion app's screens.
 *
 * Settings is its first page, and the menu opens it. Viewer Scores (the
 * held viewer scores, #757) and Streaming Services follow it. Later app
 * screens add submenus to PARENT.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Pwa_Menu {

	/**
	 * Parent slug for every app page: the page the menu opens.
	 */
	const PARENT = Pwa_Settings::SLUG;

	/**
	 * Editors and up: the same right needed to fix a grouping on a term.
	 */
	const CAPABILITY = 'manage_categories';

	/**
	 * Right after the Search menu (position 3).
	 */
	const POSITION = 4;

	private Streaming_Services $services;

	private Pwa_Settings $settings;

	private Viewer_Scores_Page $viewer_scores;

	/**
	 * @param Streaming_Services $services      The Streaming Services page.
	 * @param Pwa_Settings       $settings      The page the menu opens.
	 * @param Viewer_Scores_Page $viewer_scores The held viewer scores.
	 */
	public function __construct( Streaming_Services $services, Pwa_Settings $settings, Viewer_Scores_Page $viewer_scores ) {
		$this->services      = $services;
		$this->settings      = $settings;
		$this->viewer_scores = $viewer_scores;
	}

	/**
	 * Add the menu and its pages. Called from Admin_Menu on `admin_menu`.
	 *
	 * @return void
	 */
	public function init(): void {
		add_menu_page(
			__( 'PWA Management', 'lwtv-underscores' ),
			// Short, so the label fits the sidebar on one line.
			__( 'PWA Mgmt.', 'lwtv-underscores' ),
			self::CAPABILITY,
			self::PARENT,
			array( $this->settings, 'render' ),
			lwtv_plugin()->get_menu_icon( 'phone', 'dashicons-smartphone' ),
			self::POSITION
		);

		// Settings first: the first submenu added is the first item listed.
		$this->settings->init();
		$this->viewer_scores->init();
		$this->services->init();
	}
}
