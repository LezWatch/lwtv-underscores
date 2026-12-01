/**
 * Mounts the Analytics screen when its page printed the root. Imported once
 * from ../index.js, so adding this screen there is a single line.
 */
import { createRoot } from '@wordpress/element';

import AnalyticsApp from './AnalyticsApp';

const root = document.getElementById( 'lwtv-meili-analytics-root' );
if ( root ) {
	createRoot( root ).render( <AnalyticsApp /> );
}
