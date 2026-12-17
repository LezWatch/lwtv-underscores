/**
 * Meilisearch header search modal (issue #749).
 *
 * Script module (see functions.php): runs after the DOM is parsed. It only
 * starts when #lwtv-meili-config is on the page, so importing it elsewhere
 * (for example to check the pure helpers in the console) has no side effects.
 *
 * Index text only ever reaches the page through textContent or setAttribute.
 * If Meilisearch fails or is slow, the modal links to the results page,
 * which falls back to WordPress's own search.
 */

const SEP = ' · ';

/**
 * Letters WordPress remove_accents() folds that don't decompose under NFD,
 * lowercase only (fold() lowercases first). From remove_accents()'s table.
 */
const FOLD_MAP = {
	æ: 'ae',
	ð: 'd',
	ø: 'o',
	þ: 'th',
	ß: 's',
	đ: 'd',
	ħ: 'h',
	ı: 'i',
	ĳ: 'ij',
	ĸ: 'k',
	ŀ: 'l',
	ł: 'l',
	ŉ: 'n',
	ŋ: 'n',
	œ: 'oe',
	ŧ: 't',
	ſ: 's',
};
const FOLD_LETTERS = new RegExp(
	'[' + Object.keys( FOLD_MAP ).join( '' ) + ']',
	'g'
);

/**
 * Lowercase and strip accents the way remove_accents() does, for comparing
 * names with a search term: combining marks go (é → e), letters that don't
 * decompose are mapped (ø → o, ł → l, æ → ae), and spacing marks such as
 * the Japanese long-vowel mark stay.
 *
 * @param {string} s Text.
 * @return {string} Folded text.
 */
export function fold( s ) {
	return String( s )
		.toLowerCase()
		.normalize( 'NFD' )
		.replace( /[\u0300-\u036f]/g, '' )
		.replace( FOLD_LETTERS, ( c ) => FOLD_MAP[ c ] );
}

/**
 * Alternate names that contain every word of the term.
 *
 * Port of LWTV\Meilisearch\Build\Alt_Names::matching() with an accent
 * fold: case-, accent- and word-order-insensitive substring matches. Blank
 * names are skipped and names are listed once, in their original order and
 * spelling.
 *
 * @param {string[]} names Alternate names.
 * @param {string}   term  Search term.
 * @return {string[]} Matching names.
 */
export function altNamesMatching( names, term ) {
	const words = [
		...new Set( fold( term ).trim().split( /\s+/u ).filter( Boolean ) ),
	];
	if ( ! words.length || ! Array.isArray( names ) ) {
		return [];
	}

	const found = new Map();
	names.forEach( ( raw ) => {
		const name = String( raw ?? '' ).trim();
		if ( '' === name ) {
			return;
		}
		const haystack = fold( name ).trim();
		if ( found.has( haystack ) ) {
			return;
		}
		if ( words.every( ( word ) => haystack.includes( word ) ) ) {
			found.set( haystack, name );
		}
	} );

	return [ ...found.values() ];
}

/**
 * The tab whose top hit ranks highest.
 *
 * Tabs with no hits are never picked. Ties go to the earlier tab in order.
 *
 * @param {Array<{type: string, hits: Array, total: number}>} results Per-tab results.
 * @param {string[]}                                          order   Tab order.
 * @return {string|null} Tab type, or null when nothing matched.
 */
export function strongestTab( results, order ) {
	let best = null;
	let bestScore = -Infinity;

	order.forEach( ( type ) => {
		const result = results.find( ( r ) => r.type === type );
		if ( ! result || ! ( result.total > 0 ) || ! result.hits?.length ) {
			return;
		}
		const score = Number( result.hits[ 0 ]._rankingScore ?? 0 );
		if ( score > bestScore ) {
			best = type;
			bestScore = score;
		}
	} );

	return best;
}

/**
 * A random 32-character hex token for this page load's search log entries.
 *
 * Lives in memory only (never a cookie or storage); the endpoint uses it
 * to merge a visitor's refinements of one search into one row.
 *
 * @return {string} 32 lowercase hex characters, or '' without crypto.
 */
export function logToken() {
	try {
		const c = globalThis.crypto;
		if ( 'function' === typeof c?.randomUUID ) {
			return c.randomUUID().replace( /-/g, '' );
		}
		const bytes = new Uint8Array( 16 );
		c.getRandomValues( bytes );
		return [ ...bytes ]
			.map( ( b ) => b.toString( 16 ).padStart( 2, '0' ) )
			.join( '' );
	} catch {
		return '';
	}
}

/**
 * The sum of every result's total.
 *
 * @param {Array<{total: number}>} results Per-tab results.
 * @return {number} Total hits.
 */
export function sumTotals( results ) {
	if ( ! Array.isArray( results ) ) {
		return 0;
	}
	return results.reduce( ( sum, r ) => sum + ( Number( r?.total ) || 0 ), 0 );
}

/**
 * The compact key a search term is looked up by in the term lookup.
 *
 * Port of LWTV\Meilisearch\Build\Term_Match::key(): accents folded as
 * remove_accents() does, lowercase, '&' read as "and", and everything that
 * isn't a letter or digit dropped. "BBC One", "bbc-one" and "BBCOne" are
 * all "bbcone".
 *
 * @param {string} q Search term.
 * @return {string} Key.
 */
export function termKey( q ) {
	return fold( String( q ?? '' ).replace( /&/g, ' and ' ) ).replace(
		/[^\p{L}\p{N}]+/gu,
		''
	);
}

/**
 * A compact key with four digits at the start or end: [ year, rest ] ('' for
 * a year alone), or null. Port of Term_Match::year_split().
 *
 * @param {string} key Compact key.
 * @return {Array|null} [ year, rest ].
 */
function yearSplit( key ) {
	let m = key.match( /^(\d{4})(\D.*)?$/ );
	if ( m ) {
		return [ Number( m[ 1 ] ), m[ 2 ] || '' ];
	}
	m = key.match( /^(.*\D)(\d{4})$/ );
	return m ? [ Number( m[ 2 ] ), m[ 1 ] ] : null;
}

/**
 * The terms a search names (stations, identities), best first, from the
 * lookup the search-terms route returns (Term_Match::lookup()). Port of
 * Term_Match::find(): the matching rules live in PHP; this only reads the
 * term's key, keeps one tab's rows if asked (every tab's when that one has
 * none), and stops at the lookup's limit. A search with no rows of its own
 * may name a year ("new shows 2025", "2025"): only rows whose group has
 * `years` take it, inside its range, with their year_name and that year's
 * page (#863).
 *
 * @param {Object|null} lookup Lookup: terms[], keys{ key: index[] }, groups{ taxonomy: { tab, icon, label } }, limit.
 * @param {string}      q      Search term.
 * @param {string}      [tab]  Rows for this results tab first; '' for all.
 * @return {Array<Object>} Rows: taxonomy, tab, icon, label, name, slug, count, url, stats.
 */
export function termsFor( lookup, q, tab = '' ) {
	const key = termKey( q );
	if (
		! key ||
		! lookup?.keys ||
		! Array.isArray( lookup.terms ) ||
		! lookup.groups ||
		'object' !== typeof lookup.groups
	) {
		return [];
	}
	let year = null;
	let list = lookup.keys[ key ];
	if ( ! Array.isArray( list ) ) {
		const split = yearSplit( key );
		if ( ! split ) {
			return [];
		}
		year = split[ 0 ];
		list =
			'' === split[ 1 ]
				? lookup.terms.flatMap( ( t, i ) =>
						'overview' === t?.slug &&
						lookup.groups[ t.taxonomy ]?.years
							? [ i ]
							: []
					)
				: lookup.keys[ split[ 1 ] ];
		if ( ! Array.isArray( list ) ) {
			return [];
		}
	}
	const limit = Math.max( 1, Number( lookup.limit ) || 1 );
	const out = [];
	for ( const i of list ) {
		const t = lookup.terms[ i ];
		const group =
			t && 'object' === typeof t ? lookup.groups[ t.taxonomy ] : null;
		if ( ! group || ! t.name || ( tab && tab !== group.tab ) ) {
			continue;
		}
		const row = {
			...t,
			tab: group.tab,
			icon: group.icon || group.tab,
			label: fmt( group.label || '%s', t.name ),
		};
		if ( null !== year ) {
			const years = group.years;
			if (
				! years ||
				year < Number( years.min ) ||
				year > Number( years.max )
			) {
				continue;
			}
			row.label = String( t.year_name || '' ).replace(
				'%d',
				String( year )
			);
			row.url =
				String( years.url ).replace( '%d', String( year ) ) +
				( 'overview' === t.slug ? '' : t.slug + '/' );
		}
		out.push( row );
		if ( out.length >= limit ) {
			break;
		}
	}
	// Nothing on the tab asked for: the other tabs' rows rather than none.
	return tab && ! out.length ? termsFor( lookup, q ) : out;
}

/**
 * A time in milliseconds as the log endpoint takes it: a whole number
 * from 0 to 60000.
 *
 * @param {number} n Milliseconds.
 * @return {number} Clamped milliseconds.
 */
function logMs( n ) {
	const ms = Math.round( Number( n ) );
	return Number.isFinite( ms ) ? Math.min( 60000, Math.max( 0, ms ) ) : 0;
}

/**
 * Send one entry to the log endpoint. Never awaited; every error is
 * swallowed, so logging can't touch the search.
 *
 * A JSON Blob, because the endpoint drops a text/plain body.
 *
 * @param {string} url   Endpoint URL.
 * @param {Object} entry Entry: q, scope, hits, ms, fallback, token.
 */
function sendLog( url, entry ) {
	try {
		const body = JSON.stringify( entry );
		let sent = false;
		try {
			sent =
				'function' === typeof globalThis.navigator?.sendBeacon &&
				globalThis.navigator.sendBeacon(
					url,
					new Blob( [ body ], { type: 'application/json' } )
				);
		} catch {
			sent = false;
		}
		if ( ! sent && 'function' === typeof globalThis.fetch ) {
			globalThis
				.fetch( url, {
					method: 'POST',
					keepalive: true,
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json' },
					body,
				} )
				.catch( () => {} );
		}
	} catch {
		// Logging never breaks search.
	}
}

/**
 * @typedef {Object} SearchLogger
 * @property {function(Object): void} hold  Replace the pending entry; restart the timer.
 * @property {function(): void}       pause Stop the timer, keep the entry.
 * @property {function(): void}       flush Send the pending entry once and clear it.
 * @property {function(): void}       drop  Clear the entry and the timer.
 * @property {function(): void}       stop  Drop, and ignore every later hold() and flush().
 */

/**
 * One pending search log entry, sent once a search is finished.
 *
 * `hold()` replaces the pending entry and restarts the timer; after
 * `delay` ms without another `hold()` or `pause()` it is flushed.
 * `pause()` stops the timer but keeps the entry (a keystroke: the next
 * completed search replaces it). `flush()` sends the pending entry once
 * and clears it. `drop()` clears it and the timer without sending.
 * `stop()` drops it and turns the logger off for good: a search still
 * debouncing or in flight when the visitor pressed Enter (or followed
 * "See all results") can't hold a new entry for `pagehide` to send, since
 * the results page logs that search itself. With
 * an empty `url` (editors, logging off) nothing is ever sent.
 *
 * @param {string} url     Endpoint URL, or '' for none.
 * @param {string} token   This page load's token.
 * @param {number} [delay] Milliseconds without typing before sending.
 * @return {SearchLogger} Logger.
 */
export function createLogger( url, token, delay = 750 ) {
	let pending = null;
	let timer = null;
	let stopped = false;

	const pause = () => {
		if ( null !== timer ) {
			clearTimeout( timer );
			timer = null;
		}
	};

	const flush = () => {
		pause();
		if ( stopped || ! pending ) {
			return;
		}
		const entry = pending;
		pending = null;
		sendLog( url, { ...entry, token } );
	};

	return {
		hold( entry ) {
			if ( ! url || stopped ) {
				return;
			}
			pending = entry;
			pause();
			timer = setTimeout( flush, delay );
		},
		pause,
		flush,
		drop() {
			pause();
			pending = null;
		},
		stop() {
			stopped = true;
			pause();
			pending = null;
		},
	};
}

/**
 * This page load's log token. One per page, never stored.
 */
const PAGE_TOKEN = logToken();

/**
 * Fill every %d, %s, %1$d or %1$s in a translated pattern with one value.
 *
 * Every placeholder, so a translation may repeat or number it. A replacer
 * function, so a "$&" or "$1" in a search term is not read as a pattern.
 *
 * @param {string}        pattern Pattern from the config.
 * @param {string|number} value   Value.
 * @return {string} Text.
 */
function fmt( pattern, value ) {
	return String( pattern ).replace( /%(?:1\$)?[ds]/g, () => String( value ) );
}

/**
 * A hit's link, only when it is http(s); '#' for anything else.
 *
 * The index is ours, but a bad URL in it should never become a
 * javascript: link on the page.
 *
 * @param {string|undefined} url URL from the index.
 * @return {string} Safe href.
 */
function safeHref( url ) {
	try {
		const parsed = new URL( String( url ?? '' ), window.location.href );
		return 'http:' === parsed.protocol || 'https:' === parsed.protocol
			? parsed.href
			: '#';
	} catch {
		return '#';
	}
}

/**
 * Singular or plural pattern for a count, filled in.
 *
 * @param {number} n    Count.
 * @param {string} one  Singular pattern.
 * @param {string} many Plural pattern.
 * @return {string} Text.
 */
function plural( n, one, many ) {
	return fmt( 1 === n ? one : many, n );
}

/**
 * The status message for one completed search.
 *
 * "1 show, 14 characters, 9 actors, 23 posts. Showing Characters." or
 * "No results for supergirl".
 *
 * @param {Array<{type: string, total: number, label: string, one: string, many: string}>} results      Per-tab results, in tab order.
 * @param {string|null}                                                                    selectedType Selected tab.
 * @param {Object}                                                                         strings      Flat strings from the config.
 * @param {string}                                                                         query        Search term.
 * @return {string} Message.
 */
export function statusText( results, selectedType, strings, query ) {
	if ( ! results.some( ( r ) => r.total > 0 ) ) {
		return fmt( strings.noResults, query );
	}

	const counts = results
		.map( ( r ) => plural( r.total, r.one, r.many ) )
		.join( ', ' );
	const selected = results.find( ( r ) => r.type === selectedType );

	return selected
		? counts + '. ' + fmt( strings.showing, selected.label )
		: counts + '.';
}

/**
 * Start the modal.
 *
 * @param {Object} cfg Config from #lwtv-meili-config.
 */
function start( cfg ) {
	const dialog = document.getElementById( 'lwtv-meili-dialog' );
	const input = document.getElementById( 'lwtv-meili-input' );
	const tablist = document.getElementById( 'lwtv-meili-tablist' );
	const status = document.getElementById( 'lwtv-meili-status' );
	if (
		! dialog ||
		! input ||
		! tablist ||
		! status ||
		'function' !== typeof dialog.showModal
	) {
		return false;
	}

	const strings = cfg.strings || {};
	const tabs = new Map();
	cfg.tabs.forEach( ( t ) => {
		const tab = document.getElementById( 'lwtv-meili-tab-' + t.type );
		const panel = document.getElementById( 'lwtv-meili-panel-' + t.type );
		if ( tab && panel ) {
			tabs.set( t.type, {
				...t,
				tab,
				panel,
				count: tab.querySelector( '.lwtv-meili-count' ),
			} );
		}
	} );
	if ( ! tabs.size ) {
		return false;
	}

	// Only tabs whose markup exists; the query list is built from the same map.
	const order = [ ...tabs.keys() ];
	let selected = order[ 0 ];
	let userPicked = false;
	let fellBack = false;
	let opener = null;
	let timer = null;
	let seq = 0;
	let controller = null;

	// Search log endpoint; '' for editors, so nothing is sent.
	const logUrl = 'string' === typeof cfg.log ? cfg.log : '';
	const logger = createLogger( logUrl, PAGE_TOKEN );

	// Term results, stations and identities (#847, #862): the lookup is
	// fetched once, the first time a search box is used, and never blocks a
	// search. Without it (or when the fetch fails) there are just no term
	// results.
	const termBox = document.getElementById( 'lwtv-meili-terms' );
	let termLookup = null;
	let termLoad = null;

	/**
	 * Start fetching the term lookup, once.
	 *
	 * @return {Promise<Object|null>} The lookup, or null.
	 */
	function loadTerms() {
		if ( ! termLoad ) {
			const url = 'string' === typeof cfg.terms ? cfg.terms : '';
			termLoad = ! url
				? Promise.resolve( null )
				: fetch( url )
						.then( ( res ) => ( res.ok ? res.json() : null ) )
						.then( ( data ) => {
							termLookup =
								data && 'object' === typeof data ? data : null;
							return termLookup;
						} )
						.catch( () => null );
		}
		return termLoad;
	}

	/**
	 * Term rows: "Shows on BBC One" or "Non-Binary characters", the count
	 * and a statistics link. Same markup as
	 * template-parts/search/meili-terms.php.
	 *
	 * @param {Array} list Rows, from termsFor().
	 * @return {Element} List.
	 */
	function termList( list ) {
		const ul = document.createElement( 'ul' );
		list.forEach( ( s ) => {
			const counts = tabs.get( s.tab ) || {};
			const li = document.createElement( 'li' );
			li.className = 'lwtv-meili-term';

			const a = document.createElement( 'a' );
			a.className = 'lwtv-meili-term-link';
			a.setAttribute( 'href', safeHref( s.url ) );
			const template = document.getElementById(
				'lwtv-meili-icon-' + s.icon
			);
			if ( template ) {
				const wrap = document.createElement( 'span' );
				wrap.className = 'lwtv-meili-icon';
				wrap.setAttribute( 'aria-hidden', 'true' );
				wrap.append( template.content.cloneNode( true ) );
				a.append( wrap );
			}
			a.append( document.createTextNode( s.label ) );

			// A fixed link (#863) has no count and no statistics link: no detail.
			const count = Number( s.count ) || 0;
			if ( ! count && ! s.stats ) {
				li.append( a );
				ul.append( li );
				return;
			}
			const info = document.createElement( 'span' );
			info.className = 'lwtv-meili-term-detail';
			info.append(
				document.createTextNode(
					plural( count, counts.one || '%d', counts.many || '%d' )
				)
			);
			if ( s.stats ) {
				const sep = document.createElement( 'span' );
				sep.setAttribute( 'aria-hidden', 'true' );
				sep.textContent = SEP;
				const stats = document.createElement( 'a' );
				stats.setAttribute( 'href', safeHref( s.stats ) );
				stats.setAttribute(
					'aria-label',
					fmt( strings.termStatsFor, s.label )
				);
				stats.textContent = strings.termStats;
				info.append( sep, stats );
			}

			li.append( a, info );
			ul.append( li );
		} );
		return ul;
	}

	/**
	 * Show the modal's term results for a search, or hide them.
	 *
	 * @param {Array} list Rows, from termsFor().
	 */
	function drawTerms( list ) {
		if ( ! termBox ) {
			return;
		}
		if ( ! list.length ) {
			termBox.hidden = true;
			termBox.replaceChildren();
			return;
		}
		termBox.replaceChildren( termList( list ) );
		termBox.hidden = false;
	}

	/**
	 * Where "See all results" goes: the results page, on the given tab.
	 *
	 * @param {string} q      Search term.
	 * @param {string} [type] Tab type; the page picks the strongest match without one.
	 * @return {string} URL.
	 */
	const searchUrl = ( q, type ) =>
		cfg.searchPage +
		'?s=' +
		encodeURIComponent( q ) +
		( type ? '&type=' + encodeURIComponent( type ) : '' );

	/**
	 * Select a tab. Moves focus only when asked to (a user action).
	 *
	 * @param {string}  type  Tab type.
	 * @param {boolean} focus Move focus to the tab.
	 */
	function select( type, focus ) {
		if ( ! tabs.has( type ) ) {
			return;
		}
		selected = type;
		tabs.forEach( ( t, key ) => {
			const on = key === type;
			t.tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			t.tab.tabIndex = on ? 0 : -1;
			t.panel.hidden = ! on;
		} );
		if ( focus ) {
			tabs.get( type ).tab.focus();
		}
	}

	/**
	 * Set a tab's count and accessible name.
	 *
	 * @param {Object} t     Tab entry.
	 * @param {number} total Hit count.
	 */
	function setCount( t, total ) {
		if ( t.count ) {
			t.count.textContent = String( total );
		}
		t.tab.setAttribute(
			'aria-label',
			t.label +
				', ' +
				plural( total, strings.resultOne, strings.resultMany )
		);
	}

	/**
	 * Fill a panel with a message (and optionally a link).
	 *
	 * @param {Object} t        Tab entry.
	 * @param {string} message  Text.
	 * @param {string} linkText Link text, or '' for none.
	 * @param {string} href     Link URL.
	 */
	function panelMessage( t, message, linkText, href ) {
		const p = document.createElement( 'p' );
		p.className = 'lwtv-meili-message';
		p.textContent = message;
		if ( linkText ) {
			const a = document.createElement( 'a' );
			a.href = href;
			a.textContent = linkText;
			p.append( ' ', a );
		}
		t.panel.replaceChildren( p );
		t.panel.tabIndex = 0;
	}

	/**
	 * Empty every panel and zero every count.
	 */
	function clear() {
		tabs.forEach( ( t ) => {
			t.panel.replaceChildren();
			t.panel.tabIndex = 0;
			setCount( t, 0 );
		} );
		status.textContent = '';
	}

	/**
	 * The detail line for a hit.
	 *
	 * @param {string} type Tab type.
	 * @param {Object} hit  Document.
	 * @return {string} Text.
	 */
	function detail( type, hit ) {
		const list = ( v ) => ( Array.isArray( v ) ? v.filter( Boolean ) : [] );
		const parts = [];

		if ( 'shows' === type ) {
			if ( hit.years ) {
				// The index stores "2017 2020"; show "2017–2020".
				parts.push( String( hit.years ).trim().replace( /\s+/g, '–' ) );
			}
			// character_count counts characters who share a name; the
			// list length is the fallback until the shows index is rebuilt.
			const chars = Number.isFinite( Number( hit.character_count ) )
				? Number( hit.character_count )
				: list( hit.characters ).length;
			parts.push(
				plural(
					chars,
					tabs.get( 'characters' )?.one || '%d',
					tabs.get( 'characters' )?.many || '%d'
				)
			);
		} else if ( 'characters' === type ) {
			const shows = list( hit.shows ).slice( 0, 2 );
			if ( shows.length ) {
				parts.push( shows.join( ', ' ) );
			}
			const actor = list( hit.actors )[ 0 ];
			if ( actor ) {
				parts.push( String( actor ) );
			}
		} else if ( 'actors' === type ) {
			const chars = list( hit.characters ).slice( 0, 2 );
			if ( chars.length ) {
				parts.push( chars.join( ', ' ) );
			}
			const n = Number( hit.character_count ) || 0;
			parts.push(
				plural(
					n,
					tabs.get( 'characters' )?.one || '%d',
					tabs.get( 'characters' )?.many || '%d'
				)
			);
		} else if ( 'content' === type ) {
			parts.push( 'page' === hit.type ? strings.page : strings.news );
			const date = Number( hit.date );
			if ( date > 0 ) {
				parts.push(
					new Date( date * 1000 ).toLocaleDateString(
						document.documentElement.lang || undefined,
						{ month: 'short', year: 'numeric' }
					)
				);
			}
		}

		return parts.join( SEP );
	}

	/**
	 * The icon for a hit, cloned from its <template>.
	 *
	 * @param {string} type Tab type.
	 * @param {Object} hit  Document.
	 * @return {Node|null} Icon fragment.
	 */
	function icon( type, hit ) {
		const id = 'content' === type && 'page' === hit.type ? 'page' : type;
		const template = document.getElementById( 'lwtv-meili-icon-' + id );
		return template ? template.content.cloneNode( true ) : null;
	}

	/**
	 * One result row.
	 *
	 * @param {string} type Tab type.
	 * @param {Object} hit  Document.
	 * @param {string} q    Search term.
	 * @return {Element} List item.
	 */
	function row( type, hit, q ) {
		const li = document.createElement( 'li' );
		const a = document.createElement( 'a' );
		a.className = 'lwtv-meili-row';
		a.setAttribute( 'href', safeHref( hit.url ) );

		// Same http(s)-only rule as the link; anything else draws the blank.
		const thumb = hit.thumb ? safeHref( hit.thumb ) : '#';
		if ( '#' !== thumb ) {
			const img = document.createElement( 'img' );
			img.className = 'lwtv-meili-thumb';
			img.setAttribute( 'src', thumb );
			img.setAttribute( 'alt', '' );
			img.setAttribute( 'loading', 'lazy' );
			a.append( img );
		} else {
			const blank = document.createElement( 'span' );
			blank.className = 'lwtv-meili-thumb lwtv-meili-thumb--none';
			blank.setAttribute( 'aria-hidden', 'true' );
			a.append( blank );
		}

		const text = document.createElement( 'span' );
		text.className = 'lwtv-meili-text';

		const title = document.createElement( 'span' );
		title.className = 'lwtv-meili-title';
		const glyph = icon( type, hit );
		if ( glyph ) {
			const wrap = document.createElement( 'span' );
			wrap.className = 'lwtv-meili-icon';
			wrap.append( glyph );
			title.append( wrap );
		}
		let name = String(
			( 'content' === type ? hit.title : hit.name ) || ''
		);
		if ( 'shows' === type && hit.qualifier ) {
			name += ' (' + hit.qualifier + ')';
		}
		title.append( document.createTextNode( name ) );
		text.append( title );

		const line = detail( type, hit );
		if ( line ) {
			const d = document.createElement( 'span' );
			d.className = 'lwtv-meili-detail';
			d.textContent = line;
			text.append( d );
		}

		if ( 'shows' === type ) {
			const aka = altNamesMatching( hit.alt_names, q );
			if ( aka.length ) {
				const p = document.createElement( 'span' );
				p.className = 'lwtv-meili-aka';
				p.textContent = fmt( strings.aka, aka.join( ', ' ) );
				text.append( p );
			}
		}

		a.append( text );
		li.append( a );
		return li;
	}

	/**
	 * Draw one tab's hits.
	 *
	 * @param {Object} t      Tab entry.
	 * @param {Object} result Meilisearch result.
	 * @param {string} q      Search term.
	 */
	function drawPanel( t, result, q ) {
		if ( ! result.total ) {
			panelMessage( t, fmt( strings.noResults, q ), '', '' );
			return;
		}

		const ul = document.createElement( 'ul' );
		ul.className = 'lwtv-meili-results';
		result.hits.forEach( ( hit ) => ul.append( row( t.type, hit, q ) ) );

		const more = document.createElement( 'p' );
		more.className = 'lwtv-meili-seeall';
		const link = document.createElement( 'a' );
		link.href = searchUrl( q, t.type );
		link.textContent = strings.seeAll;
		more.append( link );

		t.panel.replaceChildren( ul, more );
		// The links are focusable, so the panel needn't be a tab stop.
		t.panel.removeAttribute( 'tabindex' );
	}

	/**
	 * Draw a completed search.
	 *
	 * @param {Array}  raw Meilisearch results, in tab order.
	 * @param {string} q   Search term.
	 * @return {Array<{type: string, total: number}>} Per-tab results, as drawn.
	 */
	function draw( raw, q ) {
		// Focus in the tabs or results means the visitor is driving: don't
		// auto-select, and put focus back on the same row after redrawing.
		const active = dialog.ownerDocument.activeElement;
		const driving =
			!! active && active !== input && dialog.contains( active );
		let rowType = null;
		let rowIndex = -1;
		tabs.forEach( ( t ) => {
			const at = [
				...t.panel.querySelectorAll( '.lwtv-meili-row' ),
			].indexOf( active );
			if ( -1 !== at ) {
				rowType = t.type;
				rowIndex = at;
			}
		} );

		const results = [ ...tabs.values() ].map( ( t, i ) => {
			const r = raw[ i ] || {};
			const hits = Array.isArray( r.hits ) ? r.hits : [];
			return {
				type: t.type,
				label: t.label,
				one: t.one,
				many: t.many,
				hits,
				total:
					Number(
						r.estimatedTotalHits ?? r.totalHits ?? hits.length
					) || 0,
			};
		} );

		results.forEach( ( r ) => {
			const t = tabs.get( r.type );
			setCount( t, r.total );
			drawPanel( t, r, q );
		} );

		if ( ! userPicked && ! driving ) {
			const best = strongestTab( results, order );
			if ( best ) {
				select( best, false );
			}
		}

		if ( rowType ) {
			const rows = tabs
				.get( rowType )
				.panel.querySelectorAll( '.lwtv-meili-row' );
			( rows[ Math.min( rowIndex, rows.length - 1 ) ] || input ).focus();
		}

		status.textContent = statusText( results, selected, strings, q );
		return results;
	}

	/**
	 * Say search is unavailable, with a link to the results page, which
	 * falls back to WordPress's own search.
	 *
	 * @param {string} q Search term.
	 */
	function openFallback( q ) {
		tabs.forEach( ( t ) =>
			panelMessage(
				t,
				strings.unavailable,
				strings.searchPage,
				searchUrl( q )
			)
		);
		status.textContent = strings.unavailable;
		if ( ! dialog.open ) {
			dialog.showModal();
			input.focus();
		}
	}

	/**
	 * Meilisearch failed: log (never the key) and point to the results page.
	 *
	 * The search log entry goes at once, with no hit count.
	 *
	 * @param {string|number} reason HTTP status or error name.
	 * @param {string}        q      Search term.
	 * @param {number}        began  performance.now() when the search started.
	 */
	function fail( reason, q, began ) {
		// eslint-disable-next-line no-console
		console.warn( 'LWTV search: Meilisearch unavailable', reason );
		fellBack = true;
		drawTerms( [] );
		logger.hold( {
			q,
			scope: 'all',
			hits: 0,
			ms: logMs( performance.now() - began ),
			fallback: true,
		} );
		logger.flush();
		openFallback( q );
	}

	/**
	 * Run a search for the input's current value.
	 */
	async function search() {
		const q = input.value.trim();
		const mine = ++seq;
		if ( controller ) {
			controller.abort();
			controller = null;
		}

		if ( '' === q ) {
			// An emptied box: the term before it was never finished.
			logger.drop();
			clear();
			drawTerms( [] );
			return;
		}

		loadTerms();
		const ctrl = new AbortController();
		controller = ctrl;
		let timedOut = false;
		let timeout = 0;
		let began = 0;

		try {
			began = performance.now();
			timeout = window.setTimeout( () => {
				timedOut = true;
				ctrl.abort();
			}, cfg.timeout );
			const res = await fetch( cfg.url + '/multi-search', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					Authorization: 'Bearer ' + cfg.key,
				},
				body: JSON.stringify( {
					queries: [ ...tabs.values() ].map( ( t ) => ( {
						indexUid: t.uid,
						q,
						limit: cfg.limit,
						matchingStrategy: 'frequency',
						showRankingScore: true,
						attributesToRetrieve: t.fields,
					} ) ),
				} ),
				signal: ctrl.signal,
			} );
			if ( mine !== seq ) {
				return;
			}
			if ( ! res.ok ) {
				fail( res.status, q, began );
				return;
			}
			const data = await res.json();
			if ( mine !== seq ) {
				return;
			}
			const results = draw(
				Array.isArray( data.results ) ? data.results : [],
				q
			);
			const ms = logMs( performance.now() - began );
			// A term result is a hit too (#847, #862): log it with the row
			// count, once the lookup is in. It never holds up the results.
			const finish = ( lookup ) => {
				if ( mine !== seq ) {
					return;
				}
				const terms = termsFor( lookup, q );
				drawTerms( terms );
				logger.hold( {
					q,
					scope: 'all',
					hits: sumTotals( results ) + terms.length,
					ms,
					fallback: false,
				} );
			};
			finish( termLookup );
			if ( ! termLookup ) {
				loadTerms().then( ( lookup ) => lookup && finish( lookup ) );
			}
		} catch ( err ) {
			// A newer search (or closing the modal) aborted this one.
			if ( mine !== seq ) {
				return;
			}
			fail( timedOut ? 'timeout' : err?.name || 'error', q, began );
		} finally {
			window.clearTimeout( timeout );
			if ( controller === ctrl ) {
				controller = null;
			}
		}
	}

	/**
	 * Open the modal from a trigger.
	 *
	 * @param {Element} trigger The button that was used.
	 */
	function open( trigger ) {
		// Set before the fallback check, so focus returns to this trigger
		// (not the first one used) when the dialog closes.
		opener = trigger;
		if ( fellBack ) {
			openFallback( input.value.trim() );
			return;
		}
		userPicked = false;
		dialog.showModal();
		input.focus();
		if ( input.value.trim() ) {
			input.select();
			search();
		}
	}

	document.addEventListener( 'click', ( event ) => {
		const trigger = event.target.closest?.( '[data-lwtv-meili-open]' );
		if ( trigger ) {
			event.preventDefault();
			open( trigger );
		}
	} );

	dialog.addEventListener( 'close', () => {
		logger.flush();
		window.clearTimeout( timer );
		seq++;
		if ( controller ) {
			controller.abort();
			controller = null;
		}
		if ( opener && opener.isConnected ) {
			opener.focus();
		}
	} );

	// A click on the backdrop (the dialog itself, outside its box) closes it.
	// Only when the press also started there: dragging a text selection out
	// of the input ends on the backdrop, and that's not a click to close.
	let pressedBackdrop = false;
	dialog.addEventListener( 'pointerdown', ( event ) => {
		pressedBackdrop = event.target === dialog;
	} );
	dialog.addEventListener( 'click', ( event ) => {
		// A result is a finished search. "See all results" goes to the
		// results page, which logs the search itself.
		const link = event.target.closest?.( 'a' );
		if ( link?.closest( '.lwtv-meili-seeall' ) ) {
			logger.stop();
		} else if ( link?.classList.contains( 'lwtv-meili-row' ) ) {
			logger.flush();
		}
		if ( pressedBackdrop && event.target === dialog ) {
			dialog.close();
		}
		pressedBackdrop = false;
	} );

	dialog
		.querySelectorAll( '[data-lwtv-meili-close]' )
		.forEach( ( btn ) =>
			btn.addEventListener( 'click', () => dialog.close() )
		);

	// Enter: the results page logs this search, so the modal stops logging.
	input.form?.addEventListener( 'submit', () => logger.stop() );
	window.addEventListener( 'pagehide', () => logger.flush() );

	input.addEventListener( 'input', () => {
		// Still typing: never send a partial term.
		logger.pause();
		window.clearTimeout( timer );
		if ( fellBack ) {
			// Keep the "Try the search page" links on the current query.
			const href = searchUrl( input.value.trim() );
			tabs.forEach( ( t ) =>
				t.panel
					.querySelectorAll( '.lwtv-meili-message a' )
					.forEach( ( a ) => a.setAttribute( 'href', href ) )
			);
			return;
		}
		timer = window.setTimeout( search, cfg.debounce );
	} );

	input.addEventListener( 'keydown', ( event ) => {
		// Keys during IME composition belong to the IME (Japanese, Korean
		// and Chinese titles): Escape cancels the conversion, Down picks a
		// candidate.
		if ( event.isComposing || 229 === event.keyCode ) {
			return;
		}
		// A filled search field spends the first Escape clearing itself;
		// Escape here closes the modal, as everywhere else in it.
		if ( 'Escape' === event.key ) {
			event.preventDefault();
			dialog.close();
			return;
		}
		if ( 'ArrowDown' !== event.key ) {
			return;
		}
		const first = tabs.get( selected )?.panel.querySelector( 'a' );
		if ( first ) {
			event.preventDefault();
			first.focus();
		}
	} );

	tabs.forEach( ( t ) => {
		t.tab.addEventListener( 'click', () => {
			logger.flush();
			userPicked = true;
			select( t.type, true );
		} );

		t.panel.addEventListener( 'keydown', ( event ) => {
			if ( 'ArrowDown' !== event.key && 'ArrowUp' !== event.key ) {
				return;
			}
			const links = [ ...t.panel.querySelectorAll( '.lwtv-meili-row' ) ];
			const at = links.indexOf( t.panel.ownerDocument.activeElement );
			if ( -1 === at ) {
				return;
			}
			event.preventDefault();
			if ( 'ArrowUp' === event.key ) {
				( 0 === at ? input : links[ at - 1 ] ).focus();
			} else if ( at < links.length - 1 ) {
				links[ at + 1 ].focus();
			}
		} );
	} );

	tablist.addEventListener( 'keydown', ( event ) => {
		const at = order.indexOf( selected );
		let next = null;
		if ( 'ArrowRight' === event.key ) {
			next = order[ ( at + 1 ) % order.length ];
		} else if ( 'ArrowLeft' === event.key ) {
			next = order[ ( at - 1 + order.length ) % order.length ];
		} else if ( 'Home' === event.key ) {
			next = order[ 0 ];
		} else if ( 'End' === event.key ) {
			next = order[ order.length - 1 ];
		}
		if ( next ) {
			event.preventDefault();
			logger.flush();
			userPicked = true;
			select( next, true );
		}
	} );

	/**
	 * As-you-type results under a sidebar search box.
	 *
	 * The box keeps focus while typing; Down moves into the list, Up from the
	 * first result returns to the box, Escape closes the list. One polite
	 * status message per completed search. The scope pills (radios named
	 * `type`) narrow it to one index; with none picked, the strongest match
	 * wins, as in the modal. Any failure just hides the list: the form still
	 * submits to the results page, which falls back to WordPress search.
	 *
	 * @param {HTMLInputElement} field The sidebar search input.
	 */
	function startInline( field ) {
		const box = document.getElementById(
			field.getAttribute( 'aria-controls' ) || ''
		);
		const form = field.form;
		if ( ! box || ! form ) {
			return;
		}
		const say = document.getElementById(
			field.getAttribute( 'aria-describedby' ) || ''
		);

		const LIMIT = 5;
		let own = 0;
		let ctl = null;
		let wait = null;
		// Its own pending entry, with the page's token.
		const log = createLogger( logUrl, PAGE_TOKEN );

		const picked = () =>
			form.querySelector( 'input[name="type"]:checked' )?.value || '';
		const links = () => [ ...box.querySelectorAll( 'a' ) ];
		const hide = () => {
			box.hidden = true;
			box.replaceChildren();
		};

		/**
		 * Draw one index's hits under the box.
		 *
		 * @param {Object} r       Result: type, hits, total.
		 * @param {string} q       Search term.
		 * @param {Array}  [terms] Terms the search names, from termsFor().
		 */
		function show( r, q, terms = [] ) {
			// Terms the search names go first (#847, #862), even with no hits.
			const first = [];
			if ( terms.length ) {
				const section = document.createElement( 'section' );
				section.className = 'lwtv-meili-terms';
				section.setAttribute( 'aria-label', strings.terms );
				section.append( termList( terms ) );
				first.push( section );
			}

			if ( ! r || ! r.total ) {
				const p = document.createElement( 'p' );
				p.className = 'lwtv-meili-message';
				p.textContent = fmt( strings.noResults, q );
				box.replaceChildren( ...first, p );
				box.hidden = false;
				return;
			}

			const ul = document.createElement( 'ul' );
			ul.className = 'lwtv-meili-results';
			r.hits
				.slice( 0, LIMIT )
				.forEach( ( hit ) => ul.append( row( r.type, hit, q ) ) );

			const more = document.createElement( 'p' );
			more.className = 'lwtv-meili-seeall';
			const link = document.createElement( 'a' );
			link.href = searchUrl( q, r.type );
			link.textContent = strings.seeAll;
			more.append( link );

			box.replaceChildren( ...first, ul, more );
			box.hidden = false;
		}

		async function run() {
			const q = field.value.trim();
			const mine = ++own;
			if ( ctl ) {
				ctl.abort();
				ctl = null;
			}
			if ( '' === q ) {
				log.drop();
				hide();
				if ( say ) {
					say.textContent = '';
				}
				return;
			}

			const want = picked();
			loadTerms();
			const list = [ ...tabs.values() ].filter(
				( t ) => ! want || t.type === want
			);
			if ( ! list.length ) {
				hide();
				return;
			}

			const c = new AbortController();
			ctl = c;
			let timeout = 0;
			let began = 0;

			try {
				began = performance.now();
				timeout = window.setTimeout( () => c.abort(), cfg.timeout );
				const res = await fetch( cfg.url + '/multi-search', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						Authorization: 'Bearer ' + cfg.key,
					},
					body: JSON.stringify( {
						queries: list.map( ( t ) => ( {
							indexUid: t.uid,
							q,
							limit: LIMIT,
							matchingStrategy: 'frequency',
							showRankingScore: true,
							attributesToRetrieve: t.fields,
						} ) ),
					} ),
					signal: c.signal,
				} );
				if ( mine !== own ) {
					return;
				}
				if ( ! res.ok ) {
					throw new Error( String( res.status ) );
				}
				const data = await res.json();
				if ( mine !== own ) {
					return;
				}

				const raw = Array.isArray( data.results ) ? data.results : [];
				const results = list.map( ( t, i ) => {
					const r = raw[ i ] || {};
					const hits = Array.isArray( r.hits ) ? r.hits : [];
					return {
						type: t.type,
						label: t.label,
						one: t.one,
						many: t.many,
						hits,
						total:
							Number( r.estimatedTotalHits ?? hits.length ) || 0,
					};
				} );
				const type =
					want ||
					strongestTab(
						results,
						list.map( ( t ) => t.type )
					) ||
					list[ 0 ].type;

				const ms = logMs( performance.now() - began );
				const hits = want
					? results.find( ( r ) => r.type === want )?.total || 0
					: sumTotals( results );
				// Terms: the scope's own, else the other tabs'; a term is a hit (#847, #862).
				const finish = ( lookup ) => {
					if ( mine !== own ) {
						return;
					}
					const terms = termsFor( lookup, q, want );
					show(
						results.find( ( r ) => r.type === type ),
						q,
						terms
					);
					log.hold( {
						q,
						scope: want || 'all',
						hits: hits + terms.length,
						ms,
						fallback: false,
					} );
				};
				finish( termLookup );
				if ( say ) {
					say.textContent = statusText( results, type, strings, q );
				}
				if ( ! termLookup ) {
					loadTerms().then(
						( lookup ) =>
							lookup && box.hidden === false && finish( lookup )
					);
				}
			} catch ( err ) {
				if ( mine !== own ) {
					return;
				}
				// eslint-disable-next-line no-console
				console.warn(
					'LWTV search: sidebar results unavailable',
					err?.name || 'error'
				);
				// Held, not flushed: while Meilisearch is down a flush here
				// would POST on every debounced keystroke. The pause and the
				// usual triggers send it, as for a success.
				log.hold( {
					q,
					scope: want || 'all',
					hits: 0,
					ms: logMs( performance.now() - began ),
					fallback: true,
				} );
				hide();
			} finally {
				window.clearTimeout( timeout );
				if ( ctl === c ) {
					ctl = null;
				}
			}
		}

		const later = () => {
			window.clearTimeout( wait );
			wait = window.setTimeout( run, cfg.debounce );
		};

		field.addEventListener( 'input', () => {
			// Still typing: never send a partial term.
			log.pause();
			later();
		} );
		// Enter: the results page logs this search, so the box stops logging.
		form.addEventListener( 'submit', () => log.stop() );
		window.addEventListener( 'pagehide', () => log.flush() );
		box.addEventListener( 'click', ( event ) => {
			const link = event.target.closest?.( 'a' );
			if ( link?.closest( '.lwtv-meili-seeall' ) ) {
				log.stop();
			} else if ( link?.classList.contains( 'lwtv-meili-row' ) ) {
				log.flush();
			}
		} );
		field.addEventListener( 'focus', () => {
			if ( field.value.trim() && box.hidden ) {
				run();
			}
		} );
		form.querySelectorAll( 'input[name="type"]' ).forEach( ( pill ) =>
			pill.addEventListener( 'change', () => {
				// The pending entry was for the old scope.
				log.flush();
				if ( field.value.trim() ) {
					run();
				}
			} )
		);

		field.addEventListener( 'keydown', ( event ) => {
			if ( event.isComposing ) {
				return;
			}
			if ( 'ArrowDown' === event.key && ! box.hidden ) {
				const first = links()[ 0 ];
				if ( first ) {
					event.preventDefault();
					first.focus();
				}
			} else if ( 'Escape' === event.key && ! box.hidden ) {
				event.preventDefault();
				log.flush();
				hide();
			}
		} );

		box.addEventListener( 'keydown', ( event ) => {
			const all = links();
			const at = all.indexOf( event.target );
			if ( -1 === at ) {
				return;
			}
			if ( 'ArrowDown' === event.key ) {
				event.preventDefault();
				( all[ at + 1 ] || all[ at ] ).focus();
			} else if ( 'ArrowUp' === event.key ) {
				event.preventDefault();
				( 0 === at ? field : all[ at - 1 ] ).focus();
			} else if ( 'Escape' === event.key ) {
				event.preventDefault();
				log.flush();
				hide();
				field.focus();
			}
		} );

		// Close when focus leaves both the box and the list.
		const away = ( event ) => {
			const next = event.relatedTarget;
			if ( next && ( next === field || box.contains( next ) ) ) {
				return;
			}
			if ( next && form.contains( next ) ) {
				return;
			}
			log.flush();
			hide();
		};
		field.addEventListener( 'focusout', away );
		box.addEventListener( 'focusout', away );

		// Safari, and Firefox on macOS, don't focus a link on click, so the
		// box's focusout has no relatedTarget and away() hid the list on
		// mousedown, before the click could land. Keeping focus in the box
		// while the mouse is down lets the click through in every browser.
		box.addEventListener( 'mousedown', ( event ) => {
			if ( 0 === event.button ) {
				event.preventDefault();
			}
		} );
	}

	document
		.querySelectorAll( 'input[data-lwtv-meili-inline]' )
		.forEach( startInline );

	select( selected, false );
	clear();
	return true;
}

/**
 * Log the results page's search, once, from the entry search.php printed.
 *
 * Sent from the browser because search pages are page-cached for visitors:
 * PHP only runs on a cache miss. #lwtv-search-log is only there on page 1,
 * and never for editors. The time is the visitor's wait for the page.
 *
 * @param {Object|null} cfg Config from #lwtv-meili-config.
 */
function logResultsPage( cfg ) {
	const url = 'string' === typeof cfg?.log ? cfg.log : '';
	const el = document.getElementById( 'lwtv-search-log' );
	if ( ! url || ! el ) {
		return;
	}
	const entry = JSON.parse( el.textContent );
	if ( ! entry || 'object' !== typeof entry ) {
		return;
	}
	const nav = performance.getEntriesByType?.( 'navigation' )?.[ 0 ];
	// Its own token, so it never merges with this page's modal or sidebar rows.
	const logger = createLogger( url, logToken() );
	logger.hold( {
		q: entry.q,
		scope: entry.scope,
		hits: entry.hits,
		ms: logMs( nav?.responseStart ?? 0 ),
		fallback: !! entry.fallback,
	} );
	logger.flush();
}

const configEl = document.getElementById( 'lwtv-meili-config' );
if ( configEl ) {
	let cfg = null;
	try {
		cfg = JSON.parse( configEl.textContent );
	} catch ( err ) {
		// eslint-disable-next-line no-console
		console.warn( 'LWTV search: bad config', err?.name );
	}
	try {
		logResultsPage( cfg );
	} catch {
		// Logging never breaks search.
	}
	try {
		if ( cfg && Array.isArray( cfg.tabs ) && start( cfg ) ) {
			// Tells the inline guard in searchbox-meili.php to stand down.
			document.documentElement.dataset.lwtvMeiliReady = '1';
		}
	} catch ( err ) {
		// eslint-disable-next-line no-console
		console.warn( 'LWTV search: could not start', err?.name );
	}
}
