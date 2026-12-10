<?php
/**
 * Template: PWA Settings (PWA Management).
 *
 * Markup only. Pwa_Settings registers the section and fields.
 *
 * @package LWTV
 */

use LWTV\Admin_Menu\Pwa_Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap lwtv-pwa-settings">
	<h1><?php esc_html_e( 'PWA Settings', 'lwtv-underscores' ); ?></h1>

	<?php
	// options.php only adds its "settings-updated" notice on Settings screens.
	settings_errors();
	?>

	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php
		settings_fields( Pwa_Settings::GROUP );
		do_settings_sections( Pwa_Settings::SLUG );
		submit_button();
		?>
	</form>
</div>
