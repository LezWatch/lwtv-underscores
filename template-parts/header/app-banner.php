<?php
/**
 * App banner: points visitors to the LezWatch.TV web app (issue #827).
 *
 * Rendered hidden. inc/js/app-banner.js unhides it, and the variant that fits
 * the browser, only for desktop browsers with the Web Install API, Android and
 * iOS, and never in standalone mode or after "No thanks". The web-apps page
 * already explains installing, so lwtv_show_app_banner() leaves it off there.
 *
 * Every variant element carries data-variant; the script shows those whose
 * list contains the detected one and leaves the rest hidden.
 *
 * @package LWTV Underscores
 */

$lwtv_app_url = LWTV_APP_URL;
?>
<aside id="lwtv-app-banner" class="lwtv-app-banner" aria-label="<?php esc_attr_e( 'LezWatch.TV app', 'lwtv-underscores' ); ?>" data-app-url="<?php echo esc_url( $lwtv_app_url ); ?>" hidden>
	<div class="container lwtv-app-banner__inner">
		<p class="lwtv-app-banner__text">
			<span data-variant="install" hidden><?php esc_html_e( 'LezWatch.TV has an app. Install it to get to shows, characters and actors in one click.', 'lwtv-underscores' ); ?></span>
			<span data-variant="android" hidden><?php esc_html_e( 'LezWatch.TV has an app for your phone. Open it and tap Install.', 'lwtv-underscores' ); ?></span>
			<span data-variant="ios" hidden><?php esc_html_e( 'LezWatch.TV has an app for your phone. Open it, tap Share, then Add to Home Screen.', 'lwtv-underscores' ); ?></span>
		</p>
		<div class="lwtv-app-banner__actions">
			<button type="button" class="lwtv-app-banner__primary" data-variant="install" data-app-install hidden><?php esc_html_e( 'Install the app', 'lwtv-underscores' ); ?></button>
			<a class="lwtv-app-banner__primary" href="<?php echo esc_url( $lwtv_app_url ); ?>" data-variant="android" hidden><?php esc_html_e( 'Get the app', 'lwtv-underscores' ); ?></a>
			<a class="lwtv-app-banner__primary" href="<?php echo esc_url( $lwtv_app_url ); ?>" data-variant="ios" hidden><?php esc_html_e( 'Open the app', 'lwtv-underscores' ); ?></a>
			<button type="button" class="lwtv-app-banner__dismiss" data-app-dismiss><?php esc_html_e( 'No thanks', 'lwtv-underscores' ); ?></button>
		</div>
	</div>
</aside>
