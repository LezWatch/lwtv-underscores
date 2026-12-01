/**
 * Ranking & fields: the five settings, how to compare them, and their words.
 */
import { __, sprintf } from '@wordpress/i18n';

import { cleanWord } from './TypoBlock';

// The five settings, in the order the sections (and the change count) read them.
export const KEYS = [
	'searchableAttributes',
	'rankingRules',
	'filterableAttributes',
	'sortableAttributes',
	'stopWords',
];

// Order doesn't matter for these, the way the server compares them.
const SETS = [ 'filterableAttributes', 'sortableAttributes', 'stopWords' ];

// Changing either makes Meilisearch reprocess the whole index.
export const REPROCESS = [ 'filterableAttributes', 'sortableAttributes' ];

/**
 * A draft from saved settings: the five keys, each a copy.
 *
 * @param {Object} settings Saved settings.
 * @return {Object} Draft.
 */
export const toDraft = ( settings ) =>
	Object.fromEntries(
		KEYS.map( ( key ) => [ key, [ ...( settings?.[ key ] || [] ) ] ] )
	);

/**
 * Whether two values of a setting mean the same thing.
 *
 * @param {string}   key Setting key.
 * @param {string[]} a   One value.
 * @param {string[]} b   Another value.
 * @return {boolean} Same.
 */
export function same( key, a = [], b = [] ) {
	const norm = ( list ) =>
		SETS.includes( key ) ? [ ...list ].sort() : list;
	return JSON.stringify( norm( a ) ) === JSON.stringify( norm( b ) );
}

/**
 * The settings that differ between two blocks.
 *
 * @param {Object} a Draft or saved block.
 * @param {Object} b Draft or saved block.
 * @return {string[]} Keys.
 */
export const changedKeys = ( a, b ) =>
	KEYS.filter( ( key ) => ! same( key, a[ key ], b[ key ] ) );

/**
 * Each section's title.
 *
 * @return {Object<string, string>} Titles by key.
 */
export const titles = () => ( {
	searchableAttributes: __( 'Searchable fields', 'lwtv-underscores' ),
	rankingRules: __( 'Ranking rules', 'lwtv-underscores' ),
	filterableAttributes: __( 'Filterable fields', 'lwtv-underscores' ),
	sortableAttributes: __( 'Sortable fields', 'lwtv-underscores' ),
	stopWords: __( 'Stop words', 'lwtv-underscores' ),
} );

/**
 * Whether a ranking rule is a tie-breaker (field:asc or field:desc).
 *
 * @param {string} rule Rule.
 * @return {boolean} Tie-breaker.
 */
export const isTieBreaker = ( rule ) => rule.includes( ':' );

/**
 * A ranking rule in words.
 *
 * @param {string} rule Built-in name, or field:asc / field:desc.
 * @return {string} Label.
 */
export function ruleLabel( rule ) {
	if ( ! isTieBreaker( rule ) ) {
		return (
			{
				words: __( 'Words', 'lwtv-underscores' ),
				typo: __( 'Typo', 'lwtv-underscores' ),
				proximity: __( 'Proximity', 'lwtv-underscores' ),
				attributeRank: __( 'Attribute rank', 'lwtv-underscores' ),
				sort: __( 'Sort', 'lwtv-underscores' ),
				wordPosition: __( 'Word position', 'lwtv-underscores' ),
				exactness: __( 'Exactness', 'lwtv-underscores' ),
			}[ rule ] || rule
		);
	}
	const [ field, direction ] = rule.split( ':' );
	return 'desc' === direction
		? sprintf(
				/* translators: %s: field name. */
				__( '%s (highest first)', 'lwtv-underscores' ),
				field
			)
		: sprintf(
				/* translators: %s: field name. */
				__( '%s (lowest first)', 'lwtv-underscores' ),
				field
			);
}

/**
 * One item of a setting's value, in words, for the "new default" lists.
 *
 * @param {string} key  Setting key.
 * @param {string} item Item.
 * @return {string} Text.
 */
export const itemText = ( key, item ) =>
	'rankingRules' === key ? ruleLabel( item ) : item;

/**
 * Stop words cleaned the server's way, de-duplicated and limited, plus what
 * went wrong in words (or '').
 *
 * @param {string[]} list   Words as typed.
 * @param {string[]} before The words before this edit.
 * @param {Object}   limits words_max and word_max.
 * @return {{kept: string[], added: string[], problem: string}} Result.
 */
export function cleanWords( list, before, limits ) {
	const words = list.map( cleanWord ).filter( Boolean );
	const fits = ( w ) => [ ...w ].length <= limits.word_max;
	const unique = [ ...new Set( words.filter( fits ) ) ];
	const kept = unique.slice( 0, limits.words_max );
	const added = kept.filter( ( w ) => ! before.includes( w ) );

	let problem = '';
	if ( words.some( ( w ) => ! fits( w ) ) ) {
		problem = sprintf(
			/* translators: %d: longest word in characters. */
			__(
				'Not added: each word can be up to %d characters.',
				'lwtv-underscores'
			),
			limits.word_max
		);
	} else if ( unique.length > kept.length ) {
		problem = sprintf(
			/* translators: %d: most words. */
			__( 'Not added: there can be up to %d words.', 'lwtv-underscores' ),
			limits.words_max
		);
	} else if ( ! added.length && kept.length >= before.length ) {
		problem = __( 'Already in the list.', 'lwtv-underscores' );
	}

	return { kept, added, problem };
}

/**
 * The checks the server would make that can be run as you type.
 *
 * @param {Object} draft Draft.
 * @return {Object<string, string>} Errors by key.
 */
export function checkDraft( draft ) {
	const errors = {};
	if ( ! draft.searchableAttributes.length ) {
		errors.searchableAttributes = __(
			'Choose at least one field.',
			'lwtv-underscores'
		);
	}
	if ( ! draft.rankingRules.length ) {
		errors.rankingRules = __(
			'Add at least one ranking rule.',
			'lwtv-underscores'
		);
	}
	return errors;
}
