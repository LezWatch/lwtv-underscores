/**
 * Small formatters shared by the Analytics screen.
 */
import { __ } from '@wordpress/i18n';

export const SCOPES = {
	all: __( 'All', 'lwtv-underscores' ),
	shows: __( 'Shows', 'lwtv-underscores' ),
	characters: __( 'Characters', 'lwtv-underscores' ),
	actors: __( 'Actors', 'lwtv-underscores' ),
	content: __( 'Content', 'lwtv-underscores' ),
};

/**
 * A scope's label.
 *
 * @param {string} scope Scope slug.
 * @return {string} Label.
 */
export function scopeLabel( scope ) {
	return SCOPES[ scope ] || scope;
}

/**
 * A number in the reader's locale.
 *
 * @param {number} n Number.
 * @return {string} Text.
 */
export function num( n ) {
	return Number( n || 0 ).toLocaleString();
}

/**
 * A site date (`Y-m-d`) as a Date at local midnight, so formatting it never
 * shifts the day.
 *
 * @param {string} ymd Date.
 * @return {Date} Date.
 */
function toDate( ymd ) {
	const [ y, m, d ] = String( ymd ).split( '-' ).map( Number );
	return new Date( y, ( m || 1 ) - 1, d || 1 );
}

/**
 * "Thu, 3 Dec" (the reader's locale).
 *
 * @param {string} ymd Date.
 * @return {string} Text.
 */
export function longDay( ymd ) {
	return toDate( ymd ).toLocaleDateString( undefined, {
		weekday: 'short',
		day: 'numeric',
		month: 'short',
	} );
}

/**
 * "3 Dec" (the reader's locale).
 *
 * @param {string} ymd Date.
 * @return {string} Text.
 */
export function shortDay( ymd ) {
	return toDate( ymd ).toLocaleDateString( undefined, {
		day: 'numeric',
		month: 'short',
	} );
}

/**
 * "Thu" (the reader's locale).
 *
 * @param {string} ymd Date.
 * @return {string} Text.
 */
export function weekday( ymd ) {
	return toDate( ymd ).toLocaleDateString( undefined, { weekday: 'short' } );
}
