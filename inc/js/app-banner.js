/**
 * App banner (issue #827): points visitors to the LezWatch.TV web app.
 *
 * The markup comes from template-parts/header/app-banner.php, hidden, with
 * every string already translated. This script picks a variant and unhides it:
 *
 * - ios:     iPhone and iPad. Apple has no install prompt, so it gives the
 *            Share → Add to Home Screen steps and links to the app.
 * - android: links to the app, whose own Install button does the rest.
 * - install: desktop browsers with the Web Install API (Chrome 158+). A button
 *            calls navigator.install(); on failure it opens the app instead.
 *
 * Anything else, standalone mode, or a "No thanks" stored in localStorage
 * leaves the banner hidden. Nothing is sent anywhere: no cookie, no analytics.
 */

( () => {
	const STORAGE_KEY = 'lwtv-app-banner';
	const DISMISSED = 'dismissed';

	const banner = document.getElementById( 'lwtv-app-banner' );
	if ( ! banner ) {
		return;
	}

	const appUrl = banner.dataset.appUrl;

	/**
	 * Whether this visitor already said "No thanks". Storage can throw in
	 * private windows or with site data blocked; then show the banner.
	 *
	 * @return {boolean} True when dismissed.
	 */
	const isDismissed = () => {
		try {
			return window.localStorage.getItem( STORAGE_KEY ) === DISMISSED;
		} catch {
			return false;
		}
	};

	/**
	 * The banner variant for this browser, or null for none.
	 *
	 * User-agent sniffing is a best guess, which is fine for a banner. iPadOS
	 * reports itself as a Mac, so a touch "Mac" counts as iOS. Android goes
	 * first: an Android user agent is never an iPad, even where the platform
	 * and touch points look like one (such as a desktop's mobile emulation).
	 * Both win over the Web Install API, which is desktop-only for now.
	 *
	 * @return {string|null} 'ios', 'android', 'install' or null.
	 */
	const pickVariant = () => {
		const ua = window.navigator.userAgent;

		if ( /Android/.test( ua ) ) {
			return 'android';
		}

		const ios =
			/iPhone|iPad|iPod/.test( ua ) ||
			( window.navigator.platform === 'MacIntel' &&
				window.navigator.maxTouchPoints > 1 );

		if ( ios ) {
			return 'ios';
		}
		if ( 'install' in window.navigator ) {
			return 'install';
		}
		return null;
	};

	if (
		window.matchMedia( '(display-mode: standalone)' ).matches ||
		window.navigator.standalone === true ||
		isDismissed()
	) {
		return;
	}

	const variant = pickVariant();
	if ( ! variant || ! appUrl ) {
		return;
	}

	banner.querySelectorAll( '[data-variant]' ).forEach( ( el ) => {
		if ( el.dataset.variant.split( ' ' ).includes( variant ) ) {
			el.hidden = false;
		}
	} );
	banner.hidden = false;

	const installButton = banner.querySelector( '[data-app-install]' );
	if ( installButton && variant === 'install' ) {
		installButton.addEventListener( 'click', async () => {
			// Shipped Web Install API: a dictionary with the manifest URL and
			// the manifest id. The click is the user activation it needs.
			try {
				await window.navigator.install( {
					manifest: new URL( 'manifest.webmanifest', appUrl ).href,
					manifestId: new URL( '/', appUrl ).href,
				} );
				banner.hidden = true;
			} catch ( e ) {
				// AbortError means the visitor closed the install dialog: they
				// chose not to, so leave them on the page. Anything else is the
				// browser refusing (no permission, bad manifest, old signature):
				// open the app, which offers its own install.
				if ( e && e.name === 'AbortError' ) {
					return;
				}
				window.location.href = appUrl;
			}
		} );
	}

	const dismissButton = banner.querySelector( '[data-app-dismiss]' );
	if ( dismissButton ) {
		dismissButton.addEventListener( 'click', () => {
			try {
				window.localStorage.setItem( STORAGE_KEY, DISMISSED );
			} catch {
				// No storage: it hides for this page view only.
			}
			banner.hidden = true;

			// The focused button just vanished; send focus to the content
			// (#main has tabindex="-1") so keyboard users aren't dropped at
			// the top of the document.
			const main = document.getElementById( 'main' );
			if ( main ) {
				main.focus();
			}
		} );
	}
} )();
