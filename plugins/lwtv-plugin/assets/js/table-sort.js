/**
 * Sortable tables, no jQuery. Replaces TableSorter (issue #805), which calls
 * jQuery.trim, isFunction, bind and unbind: all removed in jQuery 4.
 *
 * Markup contract:
 * - `<table data-lwtv-sort>` turns sorting on.
 * - `<th data-sort-type="number">` sorts that column numerically; any other
 *   column sorts as text (locale-aware, numeric-aware, case-insensitive).
 * - `<td data-sort="…">` gives the cell's sort key; without it, its text.
 * - `<th aria-sort="ascending|descending">` marks the order the server
 *   rendered, so the first click on that column flips it.
 *
 * Each heading's content moves into a <button>, so sorting works from the
 * keyboard, and aria-sort tells screen readers the current order. Ties keep
 * their current relative order (Array.prototype.sort is stable).
 */
( function () {
	'use strict';

	const collator = new Intl.Collator( undefined, {
		numeric: true,
		sensitivity: 'base',
	} );

	function cellKey( row, index, numeric ) {
		const cell = row.cells[ index ];
		if ( ! cell ) {
			return numeric ? -Infinity : '';
		}
		const raw = cell.hasAttribute( 'data-sort' )
			? cell.getAttribute( 'data-sort' )
			: cell.textContent.trim();
		if ( ! numeric ) {
			return raw;
		}
		const num = parseFloat( raw );
		return isNaN( num ) ? -Infinity : num;
	}

	function sortBy( table, headers, index, direction ) {
		const tbody = table.tBodies[ 0 ];
		const numeric = 'number' === headers[ index ].dataset.sortType;
		const sign = 'ascending' === direction ? 1 : -1;

		const rows = Array.prototype.map.call( tbody.rows, function ( row ) {
			return { row, key: cellKey( row, index, numeric ) };
		} );

		rows.sort( function ( a, b ) {
			const diff = numeric
				? a.key - b.key
				: collator.compare( a.key, b.key );
			return sign * diff;
		} );

		const fragment = document.createDocumentFragment();
		rows.forEach( function ( item ) {
			fragment.appendChild( item.row );
		} );
		tbody.appendChild( fragment );

		headers.forEach( function ( th, i ) {
			if ( i === index ) {
				th.setAttribute( 'aria-sort', direction );
			} else {
				th.removeAttribute( 'aria-sort' );
			}
		} );
	}

	function init( table ) {
		if ( ! table.tHead || ! table.tBodies.length ) {
			return;
		}
		const headers = Array.prototype.slice.call(
			table.tHead.rows[ 0 ].cells
		);

		headers.forEach( function ( th, index ) {
			const button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'lwtv-sort-button';
			while ( th.firstChild ) {
				button.appendChild( th.firstChild );
			}
			th.appendChild( button );

			button.addEventListener( 'click', function () {
				const next =
					'ascending' === th.getAttribute( 'aria-sort' )
						? 'descending'
						: 'ascending';
				sortBy( table, headers, index, next );
			} );
		} );
	}

	function ready() {
		document.querySelectorAll( 'table[data-lwtv-sort]' ).forEach( init );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', ready );
	} else {
		ready();
	}
} )();
