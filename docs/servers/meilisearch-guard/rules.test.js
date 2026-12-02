import { test } from 'node:test';
import assert from 'node:assert/strict';
import { allowed, classify, isSearch, trustedHashes } from './rules.js';

const ok = ( url, body ) => allowed( url, JSON.stringify( body ) );
const trusted = trustedHashes( ' index-prod , index-stage ,' );

test( 'the site’s own searches pass', () => {
	assert.equal(
		ok( '/multi-search', {
			queries: [
				{
					indexUid: 'production_actors',
					q: 'ell',
					limit: 5,
					matchingStrategy: 'frequency',
					showRankingScore: true,
					attributesToRetrieve: [ 'id', 'name' ],
				},
			],
		} ),
		true
	);
	assert.equal(
		ok( '/multi-search', {
			queries: [
				{
					indexUid: 'x',
					q: 'a',
					matchingStrategy: 'frequency',
					showRankingScore: true,
					attributesToRetrieve: [ 'id' ],
					limit: 10,
					offset: 20,
				},
			],
		} ),
		true
	);
	assert.equal(
		ok( '/indexes/production_actors/search', {
			q: 'a',
			limit: 20,
			attributesToHighlight: [ 'name' ],
			matchingStrategy: 'frequency',
		} ),
		true
	);
} );

test( 'probing parameters are refused', () => {
	assert.equal(
		ok( '/multi-search', {
			queries: [
				{
					indexUid: 'x',
					q: 'a',
					attributesToSearchOn: [ 'other_names' ],
				},
			],
		} ),
		false
	);
	assert.equal(
		ok( '/multi-search', {
			queries: [ { indexUid: 'x', q: 'a', filter: 'id = 1' } ],
		} ),
		false
	);
	assert.equal(
		ok( '/indexes/x/search', { q: 'a', showRankingScoreDetails: true } ),
		false
	);
	assert.equal(
		ok( '/indexes/x/search', { q: 'a', rankingScoreThreshold: 0.9 } ),
		false
	);
	assert.equal(
		allowed(
			'/multi-search',
			'{"queries":[{"indexUid":"x","q":"a","\\u0066ilter":"id = 1"}]}'
		),
		false,
		'escaped key'
	);
	assert.equal(
		ok( '/multi-search', {
			federation: {},
			queries: [ { indexUid: 'x', q: 'a' } ],
		} ),
		false
	);
} );

test( 'malformed bodies are refused', () => {
	assert.equal(
		ok( '/multi-search', { queries: [ { q: 'a' } ] } ),
		false,
		'no indexUid in multi-search'
	);
	assert.equal(
		ok( '/indexes/x/search', { indexUid: 'y', q: 'a' } ),
		false,
		'indexUid in single search'
	);
	assert.equal( ok( '/multi-search', { queries: [] } ), false );
	assert.equal( allowed( '/multi-search', '{nope' ), false );
	assert.equal( allowed( '/multi-search', '' ), false );
	assert.equal( ok( '/indexes/x/search', [] ), false );
} );

test( 'only exact search calls count as searches', () => {
	assert.equal( isSearch( 'POST', '/multi-search' ), true );
	assert.equal(
		isSearch( 'POST', '/indexes/production_actors/search' ),
		true
	);
	assert.equal( isSearch( 'GET', '/indexes/x/search' ), false );
	assert.equal( isSearch( 'POST', '/multi-search/' ), false );
	assert.equal( isSearch( 'POST', '/multi-search?x=1' ), false );
	assert.equal( isSearch( 'POST', '//multi-search' ), false );
	assert.equal( isSearch( 'POST', '/indexes/x/search/' ), false );
	assert.equal( isSearch( 'POST', '/indexes/x/facet-search' ), false );
	assert.equal( isSearch( 'POST', '/indexes/x/similar' ), false );
	assert.equal( isSearch( 'POST', '/indexes/../keys/search' ), false );
	assert.equal( isSearch( 'GET', '/keys' ), false );
} );

test( 'only an exact trusted key passes; everything else is checked', () => {
	assert.equal( classify( undefined, trusted ), 'pass', 'no header' );
	assert.equal( classify( [], trusted ), 'pass', 'no header' );
	assert.equal( classify( [ 'Bearer index-prod' ], trusted ), 'pass' );
	assert.equal( classify( [ 'Bearer index-stage' ], trusted ), 'pass' );
	assert.equal(
		classify( [ 'Bearer public-search-key' ], trusted ),
		'check'
	);
	assert.equal(
		classify( [ 'Bearer eyJhbGciOiJIUzI1NiJ9.e30.sig' ], trusted ),
		'check',
		'tenant token'
	);
	assert.equal(
		classify( [ 'bearer index-prod' ], trusted ),
		'check',
		'odd casing is not trusted'
	);
	assert.equal(
		classify( [ 'Bearer  index-prod' ], trusted ),
		'check',
		'extra space'
	);
	assert.equal(
		classify( [ 'Bearer index-prod', 'Bearer x' ], trusted ),
		'check',
		'two headers'
	);
	assert.equal(
		classify( [ 'Bearer index-prod' ], trustedHashes( '' ) ),
		'check',
		'no trusted keys'
	);
} );
