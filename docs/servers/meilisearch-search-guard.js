/**
 * LezWatch.TV — Meilisearch search guard (nginx njs).
 *
 * Loaded by docs/servers/meilisearch-search-guard.conf on the nginx that
 * fronts search.lezwatchtv.com (the Meilisearch server, not WordPress).
 *
 * The public search key sits in every page's HTML, and Meilisearch can't limit
 * what a search key's searches ask for. Actors' other_names (which hold dead
 * names) are searchable but never displayed, yet a hand-made request could
 * still probe them: `attributesToSearchOn: ["other_names"]` with one-letter
 * queries lists every actor who has one, and `filter: "id = 123"` plus
 * prefix queries and ranking scores rebuilds a name letter by letter.
 *
 * So a search may carry only the parameters LezWatch.TV's own code sends
 * (ALLOWED below). Anything else is refused with 400 before it reaches
 * Meilisearch. An allowlist, not a blocklist, so a parameter added in a
 * later Meilisearch release is refused until someone decides it's safe.
 *
 * If the theme starts sending a new search parameter, add it here first,
 * or those searches will fail (the modal falls back to WordPress search).
 */

/**
 * Parameters one search may carry: the browser modal, Search Compare, the
 * results page, FacetWP and the Rules test, between them.
 */
const ALLOWED = [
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
 * Whether a search request body may reach Meilisearch. Pure, so it can be
 * tested with plain Node.
 *
 * @param {string} uri  Request path: /multi-search or /indexes/{uid}/search.
 * @param {string} text Raw request body.
 * @return {boolean} True when every parameter is allowed.
 */
function allowed( uri, text ) {
	let body;
	try {
		body = JSON.parse( text || '' );
		// A binding, because older njs builds lack optional catch binding.
		// eslint-disable-next-line no-unused-vars
	} catch ( e ) {
		return false;
	}

	if ( '/multi-search' === uri ) {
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

/**
 * js_content handler: check the body, then pass the request to Meilisearch
 * through the internal /_meili/ location and copy the answer back.
 *
 * A CORS preflight (OPTIONS) has no body and passes straight through.
 *
 * @param {Object} r njs request.
 */
async function guard( r ) {
	if ( 'OPTIONS' !== r.method ) {
		if ( 'POST' !== r.method ) {
			r.return( 405 );
			return;
		}
		if ( ! allowed( r.uri, r.requestText ) ) {
			r.headersOut[ 'Content-Type' ] = 'application/json';
			r.return(
				400,
				JSON.stringify( {
					message: 'This search parameter is not allowed here.',
					code: 'lwtv_search_param_not_allowed',
				} )
			);
			return;
		}
	}

	const reply = await r.subrequest( '/_meili' + r.uri, {
		method: r.method,
		body: r.requestText || '',
	} );

	for ( const name in reply.headersOut ) {
		const lower = name.toLowerCase();
		if (
			'content-type' === lower ||
			'vary' === lower ||
			lower.startsWith( 'access-control-' )
		) {
			r.headersOut[ name ] = reply.headersOut[ name ];
		}
	}
	r.return( reply.status, reply.responseText );
}

export default { guard, allowed };
