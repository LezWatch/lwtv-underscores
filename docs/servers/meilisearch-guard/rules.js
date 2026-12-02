/**
 * LezWatch.TV — Meilisearch guard rules. Pure: no I/O, so `node --test` covers it.
 *
 * Why: the public search key sits in every page's HTML, and Meilisearch can't
 * limit what a search key's searches ask for. Actors' other_names (which hold
 * dead names) are searchable but never displayed, yet a hand-made request could
 * still probe them: `attributesToSearchOn: ["other_names"]` with one-letter
 * queries lists every actor who has one, and `filter: "id = 123"` with prefix
 * queries and ranking scores rebuilds a name letter by letter. Anyone can also
 * sign a tenant token with the public key.
 *
 * So the guard sorts each request by its key:
 * - no Authorization header: passed through (Meilisearch answers /health and
 *   CORS preflights, and refuses the rest itself);
 * - one of the trusted indexing keys, exactly: passed through untouched;
 * - anything else (the public search key, a tenant token, a malformed header):
 *   only an exact search call, carrying only ALLOWED parameters.
 * An unknown key is checked, never trusted, so a key nobody listed fails
 * closed. If the theme starts sending a new search parameter, add it to
 * ALLOWED first, or those searches get a 400 (the modal falls back to
 * WordPress search).
 */

import { createHash, timingSafeEqual } from 'node:crypto';

/**
 * Parameters one search may carry: the browser modal, Search Compare, the
 * results page, FacetWP and the Rules test, between them.
 */
export const ALLOWED = [
	'indexUid',
	'q',
	'limit',
	'offset',
	'matchingStrategy',
	'showRankingScore',
	'attributesToRetrieve',
	'attributesToHighlight',
];

/**
 * The only paths a checked request may use. Raw, query string included, so a
 * path Meilisearch might normalise differently (trailing slash, ?params) is
 * refused rather than guessed at.
 */
const MULTI = '/multi-search';
const SINGLE = /^\/indexes\/[A-Za-z0-9_-]+\/search$/;

/** The largest search body a checked request may send. */
export const MAX_SEARCH_BODY = 64 * 1024;

const sha = ( value ) => createHash( 'sha256' ).update( value ).digest();

/**
 * Hash the trusted keys once, for constant-time comparison.
 *
 * @param {string} list Comma-separated keys.
 * @return {Buffer[]} SHA-256 of each non-empty key.
 */
export function trustedHashes( list ) {
	return String( list || '' )
		.split( ',' )
		.map( ( key ) => key.trim() )
		.filter( Boolean )
		.map( sha );
}

/**
 * How to treat a request, from its Authorization header(s).
 *
 * @param {string[]|undefined} headers Every Authorization header sent (req.headersDistinct).
 * @param {Buffer[]}           trusted trustedHashes() output.
 * @return {'pass'|'check'} pass: forward untouched; check: search rules apply.
 */
export function classify( headers, trusted ) {
	if ( ! headers || 0 === headers.length ) {
		return 'pass';
	}
	if ( 1 !== headers.length || ! headers[ 0 ].startsWith( 'Bearer ' ) ) {
		return 'check';
	}
	const token = sha( headers[ 0 ].slice( 'Bearer '.length ) );
	return trusted.some( ( hash ) => timingSafeEqual( hash, token ) )
		? 'pass'
		: 'check';
}

/**
 * Whether a checked request is a search call it may make at all.
 *
 * @param {string} method HTTP method.
 * @param {string} url    Raw request target, query string included.
 * @return {boolean} True for POST /multi-search or POST /indexes/{uid}/search.
 */
export function isSearch( method, url ) {
	return 'POST' === method && ( MULTI === url || SINGLE.test( url ) );
}

/**
 * Whether a value is a plain JSON object (not an array or null).
 *
 * @param {Object|Array|string|number|boolean|null} value Parsed JSON.
 * @return {boolean} True for an object.
 */
function isObject( value ) {
	return (
		null !== value && 'object' === typeof value && ! Array.isArray( value )
	);
}

/**
 * Whether one search's parameters are all allowed.
 *
 * @param {Object|Array|string|number|boolean|null} query      One search.
 * @param {boolean}                                 needsIndex Whether indexUid must be there (multi-search).
 * @return {boolean} True when it may pass.
 */
function queryAllowed( query, needsIndex ) {
	if ( ! isObject( query ) ) {
		return false;
	}
	const keys = Object.keys( query );
	if ( needsIndex !== keys.includes( 'indexUid' ) ) {
		return false;
	}
	return keys.every( ( key ) => ALLOWED.includes( key ) );
}

/**
 * Whether a search body may reach Meilisearch. Parsed as JSON, so an escaped
 * key ("filter") is seen for what it is.
 *
 * @param {string} url  /multi-search or /indexes/{uid}/search.
 * @param {string} text Raw request body.
 * @return {boolean} True when every parameter is allowed.
 */
export function allowed( url, text ) {
	let body;
	try {
		body = JSON.parse( text || '' );
	} catch {
		return false;
	}

	if ( MULTI === url ) {
		// No federation, no top-level options: only a list of searches.
		if ( ! isObject( body ) || Object.keys( body ).join() !== 'queries' ) {
			return false;
		}
		return (
			Array.isArray( body.queries ) &&
			body.queries.length > 0 &&
			body.queries.every( ( query ) => queryAllowed( query, true ) )
		);
	}

	return queryAllowed( body, false );
}
