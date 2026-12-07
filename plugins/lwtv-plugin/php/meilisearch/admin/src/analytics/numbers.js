/**
 * Number formatting for the Analytics screen. A rate or time the range can't
 * give (null) shows a dash.
 */
import { __, sprintf } from '@wordpress/i18n';

export const DASH = '—';

/**
 * A percentage, or a dash.
 *
 * @param {?number} value Percent, one decimal.
 * @return {string} Text.
 */
export function percent( value ) {
	if ( null === value || undefined === value ) {
		return DASH;
	}
	return sprintf(
		/* translators: %s: a percentage, e.g. 12.5. */
		__( '%s%%', 'lwtv-underscores' ),
		Number( value ).toLocaleString()
	);
}

/**
 * Milliseconds, or a dash.
 *
 * @param {?number} value Milliseconds.
 * @return {string} Text.
 */
export function ms( value ) {
	if ( null === value || undefined === value ) {
		return DASH;
	}
	return sprintf(
		/* translators: %s: a time in milliseconds. */
		__( '%s ms', 'lwtv-underscores' ),
		Number( value ).toLocaleString()
	);
}
