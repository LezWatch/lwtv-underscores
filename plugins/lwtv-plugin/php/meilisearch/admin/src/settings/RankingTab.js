/**
 * Ranking & fields: an Indexes rail beside one block of ranking and field
 * settings per index, saved then applied in the background. Loads each time
 * the tab is shown, and polls while a job runs. Built like Typo tolerance,
 * and shares its look (the lwtv-settings__typo classes).
 */
import apiFetch from '@wordpress/api-fetch';
import { Notice, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { isRunning } from '../shared/jobText';
import { RailItem } from '../shared/IndexRail';
import usePoll from '../shared/usePoll';
import RankingBlock from './RankingBlock';
import { POLL_MAX_MS, POLL_MS, REST } from './config';

// The rail's choice, kept in the URL so a reload comes back to it.
const PARAM = 'ranking_index';

/**
 * The index named in the URL, if any.
 *
 * @return {string} Type, or ''.
 */
function fromUrl() {
	try {
		return new URL( window.location.href ).searchParams.get( PARAM ) || '';
	} catch {
		return '';
	}
}

/**
 * Put the chosen index in the URL without a reload.
 *
 * @param {string} type Index type.
 */
function toUrl( type ) {
	try {
		const url = new URL( window.location.href );
		url.searchParams.set( PARAM, type );
		window.history.replaceState( window.history.state, '', url );
	} catch {}
}

export default function RankingTab( { active, say } ) {
	const [ data, setData ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ selected, setSelected ] = useState( '' );
	const [ dirty, setDirty ] = useState( {} );
	const previous = useRef( {} );
	// Bumped by a save, so an older activation load can't land on top of it.
	const generation = useRef( 0 );

	const load = useCallback(
		() => apiFetch( { path: `/${ REST }/index-settings` } ),
		[]
	);

	// Say when a job we saw running has finished.
	const take = useCallback(
		( next ) => {
			for ( const row of next?.indexes || [] ) {
				const before = previous.current[ row.type ];
				if ( isRunning( before ) && ! isRunning( row.job ) ) {
					say(
						'failed' === row.job?.state
							? sprintf(
									/* translators: %s: index label. */
									__(
										'Index settings failed to apply to %s.',
										'lwtv-underscores'
									),
									row.label
								)
							: sprintf(
									/* translators: %s: index label. */
									__(
										'Index settings applied to %s.',
										'lwtv-underscores'
									),
									row.label
								)
					);
				}
				previous.current[ row.type ] = row.job;
			}
			setData( next );
		},
		[ say ]
	);

	// Load whenever the tab is shown, so a job run from the Status tab shows
	// here too. Unsaved drafts survive: a block resets its draft only when
	// its saved values change.
	useEffect( () => {
		if ( ! active ) {
			return;
		}
		const asked = generation.current;
		load()
			.then( ( next ) => {
				if ( asked !== generation.current ) {
					return;
				}
				take( next );
				setSelected( ( current ) => {
					if ( current ) {
						return current;
					}
					const wanted = fromUrl();
					return next.indexes.some( ( r ) => r.type === wanted )
						? wanted
						: next.indexes[ 0 ]?.type;
				} );
			} )
			.catch( ( e ) =>
				setLoadError(
					e?.message ||
						__(
							'Could not load the index settings.',
							'lwtv-underscores'
						)
				)
			);
	}, [ active, load, take ] );

	const running = !! data?.indexes?.some( ( row ) => isRunning( row.job ) );
	const poll = usePoll( {
		active: active && running,
		request: load,
		onResult: take,
		onTimeout: () =>
			say(
				__( 'Still running; check again later.', 'lwtv-underscores' )
			),
		intervalMs: POLL_MS,
		maxMs: POLL_MAX_MS,
	} );

	// Warn before leaving with unsaved edits in any index.
	const anyDirty = Object.values( dirty ).some( Boolean );
	useEffect( () => {
		if ( ! anyDirty ) {
			return;
		}
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ anyDirty ] );

	const onDirty = useCallback( ( type, value ) => {
		setDirty( ( current ) =>
			current[ type ] === value
				? current
				: { ...current, [ type ]: value }
		);
	}, [] );

	const onSaved = ( row ) => {
		poll.invalidate();
		generation.current++;
		// Remember a started job, so its end is announced.
		previous.current[ row.type ] = row.job;
		setData( ( current ) => ( {
			...current,
			indexes: current.indexes.map( ( r ) =>
				r.type === row.type ? row : r
			),
		} ) );
		poll.restart();
	};

	const choose = ( type ) => {
		setSelected( type );
		toUrl( type );
	};

	if ( loadError ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ loadError }
			</Notice>
		);
	}

	if ( ! data ) {
		return active ? <Spinner /> : null;
	}

	return (
		<div className="lwtv-settings__typo lwtv-settings__ranking">
			<p className="lwtv-settings__intro">
				{ __(
					'Which fields each index searches, filters and sorts on, and how it ranks results. Changes are saved, then applied to that index in the background.',
					'lwtv-underscores'
				) }
			</p>
			<div className="lwtv-settings__cols">
				<nav
					className="lwtv-settings__card lwtv-settings__typo-rail"
					aria-labelledby="lwtv-ranking-rail-title"
				>
					<div className="lwtv-settings__card-head">
						<h2 id="lwtv-ranking-rail-title">
							{ __( 'Indexes', 'lwtv-underscores' ) }
						</h2>
					</div>
					<ul>
						{ data.indexes.map( ( row ) => (
							<li key={ row.type }>
								<RailItem
									row={ row }
									current={ row.type === selected }
									dirty={ !! dirty[ row.type ] }
									onChoose={ () => choose( row.type ) }
								/>
							</li>
						) ) }
					</ul>
				</nav>
				<div className="lwtv-settings__typo-main">
					{ data.indexes.map( ( row ) => (
						<RankingBlock
							key={ row.type }
							row={ row }
							hidden={ row.type !== selected }
							limits={ data.limits }
							builtIn={ data.built_in }
							say={ say }
							onSaved={ onSaved }
							onDirty={ onDirty }
						/>
					) ) }
				</div>
			</div>
		</div>
	);
}
