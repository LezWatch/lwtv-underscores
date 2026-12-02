/**
 * LezWatch.TV — Meilisearch guard: a small proxy between nginx and Meilisearch.
 *
 * Every request to the search server comes through here. The rules are in
 * rules.js; this file only reads, decides and forwards. No dependencies.
 *
 * Environment:
 * - UPSTREAM      Meilisearch, e.g. http://127.0.0.1:7701 with host networking
 *                 (see README.md), or http://meilisearch:7700 on a compose network.
 * - TRUSTED_KEYS  Comma-separated indexing keys (every environment's), passed
 *                 through untouched. Never the search keys.
 * - PORT          Port to listen on (default 8080).
 * - HOST          Address to listen on (default: all). With host networking,
 *                 set 127.0.0.1 so only nginx on the same server can reach it.
 *
 * Nothing is logged about a request but its method, path and outcome when
 * something goes wrong: bodies hold search terms, headers hold keys.
 */

import http from 'node:http';
import {
	MAX_SEARCH_BODY,
	allowed,
	classify,
	isSearch,
	trustedHashes,
} from './rules.js';

const upstream = new URL( process.env.UPSTREAM || 'http://meilisearch:7700' );
const trusted = trustedHashes( process.env.TRUSTED_KEYS );
const port = Number( process.env.PORT || 8080 );
const host = process.env.HOST || undefined;

if ( 0 === trusted.length ) {
	// Still safe (every keyed request is checked), but indexing would fail.
	console.error(
		'meili-guard: TRUSTED_KEYS is empty; indexing requests will be refused.'
	);
}

const HOP = [
	'connection',
	'keep-alive',
	'proxy-connection',
	'transfer-encoding',
	'upgrade',
	'te',
	'trailer',
];

/**
 * Request headers to forward: all but hop-by-hop ones.
 *
 * @param {http.IncomingHttpHeaders} headers Incoming headers.
 * @return {Object} Headers for the upstream request.
 */
function forwardHeaders( headers ) {
	const out = { ...headers };
	for ( const name of HOP ) {
		delete out[ name ];
	}
	out.host = upstream.host;
	return out;
}

/**
 * Answer with a small JSON error, in Meilisearch's shape.
 *
 * @param {http.ServerResponse} res     Response.
 * @param {number}              status  HTTP status.
 * @param {string}              code    Error code.
 * @param {string}              message Message.
 */
function refuse( res, status, code, message ) {
	if ( res.headersSent ) {
		res.destroy();
		return;
	}
	res.writeHead( status, { 'Content-Type': 'application/json' } );
	res.end( JSON.stringify( { message, code, type: 'invalid_request' } ) );
}

/**
 * Send a request on to Meilisearch and stream the answer back.
 *
 * @param {http.IncomingMessage} req  Incoming request.
 * @param {http.ServerResponse}  res  Response.
 * @param {Buffer|null}          body A buffered body, or null to stream req.
 */
function forward( req, res, body ) {
	const headers = forwardHeaders( req.headers );
	if ( body ) {
		headers[ 'content-length' ] = String( body.length );
	}

	const out = http.request(
		{
			protocol: upstream.protocol,
			hostname: upstream.hostname,
			port: upstream.port,
			method: req.method,
			path: req.url,
			headers,
			timeout: 120000,
		},
		( answer ) => {
			const back = { ...answer.headers };
			for ( const name of HOP ) {
				delete back[ name ];
			}
			res.writeHead( answer.statusCode || 502, back );
			answer.pipe( res );
		}
	);

	out.on( 'timeout', () => out.destroy( new Error( 'timeout' ) ) );
	out.on( 'error', ( error ) => {
		console.error(
			`meili-guard: ${ req.method } ${ req.url.split( '?' )[ 0 ] } upstream ${ error.message }`
		);
		refuse(
			res,
			502,
			'lwtv_guard_upstream',
			'The search server did not answer.'
		);
	} );
	req.on( 'aborted', () => out.destroy() );

	if ( body ) {
		out.end( body );
	} else {
		req.pipe( out );
	}
}

const server = http.createServer( ( req, res ) => {
	// CORS preflights carry no key and run nothing; let Meilisearch answer them.
	if ( 'OPTIONS' === req.method ) {
		forward( req, res, null );
		return;
	}

	if ( 'pass' === classify( req.headersDistinct.authorization, trusted ) ) {
		forward( req, res, null );
		return;
	}

	if ( ! isSearch( req.method, req.url ) ) {
		refuse( res, 403, 'lwtv_guard_forbidden', 'This key may only search.' );
		req.resume();
		return;
	}

	const chunks = [];
	let size = 0;
	let tooBig = false;
	req.on( 'data', ( chunk ) => {
		size += chunk.length;
		if ( size > MAX_SEARCH_BODY ) {
			tooBig = true;
			return;
		}
		chunks.push( chunk );
	} );
	req.on( 'end', () => {
		if ( tooBig ) {
			refuse(
				res,
				413,
				'lwtv_guard_too_large',
				'This search is too large.'
			);
			return;
		}
		const body = Buffer.concat( chunks );
		if ( ! allowed( req.url, body.toString( 'utf8' ) ) ) {
			refuse(
				res,
				400,
				'lwtv_search_param_not_allowed',
				'This search parameter is not allowed here.'
			);
			return;
		}
		forward( req, res, body );
	} );
} );

server.listen( port, host, () => {
	console.log(
		`meili-guard: listening on ${ host || '*' }:${ port }, forwarding to ${ upstream.origin }, ${ trusted.length } trusted key(s)`
	);
} );

for ( const signal of [ 'SIGTERM', 'SIGINT' ] ) {
	process.on( signal, () => server.close( () => process.exit( 0 ) ) );
}
