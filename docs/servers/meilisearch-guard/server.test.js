/**
 * End to end: server.js in front of a fake Meilisearch that records what
 * reaches it.
 */
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { fileURLToPath } from 'node:url';
import { networkInterfaces } from 'node:os';

const seen = [];
let fake;
let guard;
let base;
let guardPort;
let startup = '';

before( async () => {
	fake = http.createServer( ( req, res ) => {
		let size = 0;
		req.on( 'data', ( chunk ) => ( size += chunk.length ) );
		req.on( 'end', () => {
			seen.push( {
				method: req.method,
				url: req.url,
				size,
				auth: req.headers.authorization || '',
			} );
			res.writeHead( 200, {
				'Content-Type': 'application/json',
				'Access-Control-Allow-Origin': '*',
			} );
			res.end( JSON.stringify( { ok: true, url: req.url } ) );
		} );
	} );
	fake.listen( 0 );
	await once( fake, 'listening' );

	const port = 30000 + Math.floor( Math.random() * 20000 );
	guard = spawn(
		process.execPath,
		[ fileURLToPath( new URL( './server.js', import.meta.url ) ) ],
		{
			env: {
				...process.env,
				UPSTREAM: `http://127.0.0.1:${ fake.address().port }`,
				TRUSTED_KEYS: 'index-key',
				PORT: String( port ),
				HOST: '127.0.0.1',
			},
			stdio: [ 'ignore', 'pipe', 'inherit' ],
		}
	);
	startup = String( await once( guard.stdout, 'data' ) );
	guardPort = port;
	base = `http://127.0.0.1:${ port }`;
} );

after( () => {
	guard.kill();
	fake.close();
} );

const send = async ( method, path, { key, body } = {} ) => {
	const headers = { 'Content-Type': 'application/json' };
	if ( key ) {
		headers.Authorization = `Bearer ${ key }`;
	}
	const count = seen.length;
	const res = await fetch( base + path, { method, headers, body } );
	await res.text();
	return { status: res.status, reached: seen.length > count };
};

const search = JSON.stringify( {
	queries: [
		{
			indexUid: 'production_actors',
			q: 'ell',
			limit: 5,
			matchingStrategy: 'frequency',
			showRankingScore: true,
			attributesToRetrieve: [ 'id' ],
		},
	],
} );
const probe = JSON.stringify( {
	queries: [
		{
			indexUid: 'production_actors',
			q: 'a',
			attributesToSearchOn: [ 'other_names' ],
		},
	],
} );

test( 'a normal search with the public key reaches Meilisearch', async () => {
	assert.deepEqual(
		await send( 'POST', '/multi-search', {
			key: 'search-key',
			body: search,
		} ),
		{ status: 200, reached: true }
	);
} );

test( 'a probing search with the public key is refused before Meilisearch', async () => {
	assert.deepEqual(
		await send( 'POST', '/multi-search', {
			key: 'search-key',
			body: probe,
		} ),
		{ status: 400, reached: false }
	);
} );

test( 'the public key can do nothing but search', async () => {
	for ( const [ method, path ] of [
		[ 'GET', '/keys' ],
		[ 'GET', '/indexes/production_actors/documents' ],
		[ 'POST', '/multi-search/' ],
		[ 'POST', '/indexes/production_actors/facet-search' ],
		[ 'GET', '/indexes/production_actors/search?q=a' ],
	] ) {
		assert.deepEqual(
			await send( method, path, {
				key: 'search-key',
				body: 'GET' === method ? undefined : search,
			} ),
			{ status: 403, reached: false },
			`${ method } ${ path }`
		);
	}
} );

test( 'a tenant token is checked like the public key', async () => {
	assert.deepEqual(
		await send( 'POST', '/multi-search', {
			key: 'fake.tenant.token',
			body: probe,
		} ),
		{ status: 400, reached: false }
	);
} );

test( 'the indexing key passes untouched, large bodies included', async () => {
	const docs = JSON.stringify(
		Array.from( { length: 3000 }, ( _, i ) => ( {
			id: i,
			name: 'Character ' + i,
			bio: 'x'.repeat( 100 ),
		} ) )
	);
	assert.ok( docs.length > 64 * 1024 );
	assert.deepEqual(
		await send( 'POST', '/indexes/production_actors/documents', {
			key: 'index-key',
			body: docs,
		} ),
		{ status: 200, reached: true }
	);
	assert.equal(
		seen.at( -1 ).size,
		Buffer.byteLength( docs ),
		'whole body arrived'
	);
	assert.deepEqual(
		await send( 'POST', '/multi-search', {
			key: 'index-key',
			body: probe,
		} ),
		{ status: 200, reached: true },
		'server-side searches with the indexing key are not limited'
	);
} );

test( 'no key passes (health, preflight), and a huge search is refused', async () => {
	assert.deepEqual( await send( 'GET', '/health' ), {
		status: 200,
		reached: true,
	} );
	assert.deepEqual( await send( 'OPTIONS', '/multi-search' ), {
		status: 200,
		reached: true,
	} );
	const huge = JSON.stringify( {
		queries: [ { indexUid: 'x', q: 'a'.repeat( 70 * 1024 ) } ],
	} );
	assert.deepEqual(
		await send( 'POST', '/multi-search', {
			key: 'search-key',
			body: huge,
		} ),
		{ status: 413, reached: false }
	);
} );

const outside = Object.values( networkInterfaces() )
	.flat()
	.find( ( net ) => 'IPv4' === net.family && ! net.internal );

test(
	'with HOST=127.0.0.1 it only answers on loopback',
	{ skip: ! outside && 'no non-loopback IPv4 address here' },
	async () => {
		assert.match( startup, /listening on 127\.0\.0\.1:/ );
		await assert.rejects(
			fetch( `http://${ outside.address }:${ guardPort }/health` ),
			'a non-loopback address must not reach the guard'
		);
	}
);
