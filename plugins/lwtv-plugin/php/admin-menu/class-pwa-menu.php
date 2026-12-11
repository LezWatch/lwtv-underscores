<?php
/**
 * PWA Management: the top-level admin menu for the companion app's screens.
 *
 * Streaming Services is its first page, and the menu opens it. Settings
 * follows it. Later app screens (viewer score review, #757) add submenus to
 * PARENT.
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
	const PARENT = Streaming_Services::SLUG;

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

	/**
	 * @param Streaming_Services $services The page the menu opens.
	 * @param Pwa_Settings       $settings The PWA Settings page.
	 */
	public function __construct( Streaming_Services $services, Pwa_Settings $settings ) {
		$this->services = $services;
		$this->settings = $settings;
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
			array( $this->services, 'render' ),
			lwtv_plugin()->get_menu_icon( 'phone', 'dashicons-smartphone' ),
			self::POSITION
		);

		$this->services->init();
		$this->settings->init();
	}
}
