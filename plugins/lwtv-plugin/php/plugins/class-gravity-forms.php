<?php
/*
 * Gravity Forms for WordPress hooks
 * @package lwtv-plugin
 */

namespace LWTV\Plugins;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Plugins\Gravity_Forms\Duplicate_Check;
use LWTV\Plugins\Gravity_Forms\Edit_Form_Fields;
use LWTV\Plugins\Gravity_Forms\Stop_Spammers;
use LWTV\Plugins\Gravity_Forms\Submission_Triage;
use LWTV\Plugins\Gravity_Forms\GF_Slack_Approvals;

class Gravity_Forms {

	public function __construct() {
		// https://docs.gravityforms.com/gform_disable_view_counter/#1-disable-for-all-forms
		add_filter( 'gform_disable_view_counter', '__return_true' );

		// Disable recaptcha on front page
		add_action( 'wp_print_scripts', array( $this, 'dequeue_scripts' ), 100 );

		new Stop_Spammers();
		new Submission_Triage();
		new Duplicate_Check();
		new Edit_Form_Fields();

		// Call addon code.
		if ( method_exists( 'GFForms', 'include_feed_addon_framework' ) ) {
			new GF_Slack_Approvals();
		}
	}

	/**
	 * Dequeue scripts for recaptcha UNLESS we're on a page with a form.
	 *
	 * @return void
	 */
	public function dequeue_scripts() {
		if ( is_front_page() || is_home() || is_singular( 'post' ) || is_page_template( '/lwtv-underscores/page-templates/statistics.php' ) || is_page_template( '/lwtv-underscores/page-templates/thisyear.php' ) || is_archive() ) {
			wp_dequeue_script( 'gforms_recaptcha_recaptcha' );
			wp_dequeue_script( 'gforms_recaptcha_recaptcha_strings' );
		}
	}
}
