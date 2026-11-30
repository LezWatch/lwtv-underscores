/**
 * Dictionary: terms Meilisearch keeps whole even though they contain spaces
 * or punctuation. One list for every index, saved after a confirm (every
 * change makes Meilisearch reprocess every index), then applied through each
 * index's Apply job, like Typo tolerance. Loads each time the tab is shown,
 * and polls while a job runs.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, Notice, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { JobIcon } from '../shared/IndexRail';
import { isRunning, jobText } from '../shared/jobText';
import usePoll from '../shared/usePoll';
import WordChips from './WordChips';
import { POLL_MAX_MS, POLL_MS, REST } from './config';

// What saving costs, in the same words as Ranking & fields.
const REPROCESS = __(
	'Saving makes Meilisearch reprocess every index. Search keeps working, but changes take a few minutes to show.',
	'lwtv-underscores'
);

// What the dictionary is for. "9-1-1" is a show title typed with hyphens,
// not a number range, so the en-dash rule doesn't apply.
// eslint-disable-next-line @wordpress/i18n-hyphenated-range
const HELP = __(
	'Terms Meilisearch should keep whole even though they contain spaces or punctuation, like “9-1-1” or “sci-fi”. To make a ship name find its characters, add a synonym group on Search → Synonyms instead.',
	'lwtv-underscores'
);

/**
 * What a save did to each index, as one notice.
 *
 * @param {Object} applied Per type, { applied, reason }.
 * @param {Array}  rows    The index rows, for labels.
 * @return {{status: string, message: string, details: string[]}} Notice.
 */
function savedNotice( applied, rows ) {
	const label = ( type ) =>
		rows.find( ( r ) => r.type === type )?.label || type;
	const entries = Object.entries( applied || {} );
	const started = entries.filter( ( [ , a ] ) => 'started' === a.applied );
	const details = [];

	for ( const [ type, a ] of entries ) {
		if ( 'job_running' === a.applied ) {
			details.push(
				sprintf(
					/* translators: %s: index label. */
					__(
						'%s: not applied yet, a job is running. Use Apply settings on the Status tab when it finishes.',
						'lwtv-underscores'
					),
					label( type )
				)
			);
		} else if ( 'not_set_up' === a.applied ) {
			details.push(
				sprintf(
					/* translators: %s: index label. */
					__(
						'%s: applies when this index is set up.',
						'lwtv-underscores'
					),
					label( type )
				)
			);
		} else if ( 'not_applied' === a.applied ) {
			details.push(
				sprintf(
					/* translators: 1: index label, 2: why it wasn't applied. */
					__(
						'%1$s: not applied: %2$s Use Apply settings on the Status tab.',
						'lwtv-underscores'
					),
					label( type ),
					a.reason
				)
			);
		} else if ( 'started' !== a.applied ) {
			details.push(
				sprintf(
					/* translators: %s: index label. */
					__(
						'%s: not applied, couldn’t reach the search server. Use Apply settings on the Status tab once it’s back.',
						'lwtv-underscores'
					),
					label( type )
				)
			);
		}
	}

	// A small dictionary can finish applying within the save request itself.
	const stillRunning = started.some( ( [ type ] ) =>
		isRunning( rows.find( ( r ) => r.type === type )?.job )
	);
	const message = stillRunning
		? sprintf(
				/* translators: 1: indexes now applying, 2: indexes in all. */
				__(
					'Dictionary saved. Applying to %1$d of %2$d indexes in the background; Meilisearch reprocesses each one.',
					'lwtv-underscores'
				),
				started.length,
				entries.length
			)
		: sprintf(
				/* translators: 1: indexes it was applied to, 2: indexes in all. */
				__(
					'Dictionary saved and applied to %1$d of %2$d indexes.',
					'lwtv-underscores'
				),
				started.length,
				entries.length
			);

	return {
		status: details.length ? 'warning' : 'success',
		message,
		details,
	};
}

export default function DictionaryTab( { active, say } ) {
	const [ data, setData ] = useState( null );
	const [ loadError, setLoadError ] = useState( '' );
	const [ terms, setTerms ] = useState( [] );
	const [ errors, setErrors ] = useState( [] );
	const [ warnings, setWarnings ] = useState( [] );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ confirming, setConfirming ] = useState( false );
	const previous = useRef( {} );
	const savedJson = useRef( null );
	// Bumped by a save, so an older activation load can't land on top of it.
	const generation = useRef( 0 );

	const load = useCallback(
		() => apiFetch( { path: `/${ REST }/dictionary` } ),
		[]
	);

	// Take fresh data. The draft resets only when the saved terms change, so
	// a poll never wipes unsaved edits. Say when the last running job ends.
	const take = useCallback(
		( next ) => {
			const json = JSON.stringify( next.terms || [] );
			if ( json !== savedJson.current ) {
				savedJson.current = json;
				setTerms( next.terms || [] );
				setWarnings( next.warnings || [] );
				setErrors( [] );
			}

			const rows = next.indexes || [];
			const wasRunning = rows.some( ( r ) =>
				isRunning( previous.current[ r.type ] )
			);
			const nowRunning = rows.some( ( r ) => isRunning( r.job ) );
			if ( wasRunning && ! nowRunning ) {
				const failed = rows.filter(
					( r ) =>
						isRunning( previous.current[ r.type ] ) &&
						'failed' === r.job?.state
				);
				say(
					failed.length
						? sprintf(
								/* translators: %s: index labels. */
								__(
									'The dictionary failed to apply to %s.',
									'lwtv-underscores'
								),
								failed.map( ( r ) => r.label ).join( ', ' )
							)
						: __(
								'Dictionary applied to every index.',
								'lwtv-underscores'
							)
				);
				// The "Applying…" notice is done; a warning stays.
				setNotice( ( current ) =>
					'success' === current?.status ? null : current
				);
			}
			for ( const r of rows ) {
				previous.current[ r.type ] = r.job;
			}
			setData( next );
		},
		[ say ]
	);

	useEffect( () => {
		if ( ! active ) {
			return;
		}
		const asked = generation.current;
		load()
			.then( ( next ) => {
				if ( asked === generation.current ) {
					take( next );
				}
			} )
			.catch( ( e ) =>
				setLoadError(
					e?.message ||
						__(
							'Could not load the dictionary.',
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

	const dirty =
		null !== savedJson.current &&
		JSON.stringify( terms ) !== savedJson.current;

	useEffect( () => {
		if ( ! dirty ) {
			return;
		}
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	const maxTerms = data?.limits?.max_terms || 100;
	const maxLength = data?.limits?.max_length || 64;

	// Clean what WordChips reports the server's way, and say what was turned away.
	const change = ( next ) => {
		const kept = [];
		const seen = new Set();
		for ( const raw of next ) {
			const term = raw.replace( /\s+/g, ' ' ).trim();
			const key = term.toLowerCase();
			if ( ! term ) {
				continue;
			}
			// The list has no duplicates, so a repeat is the new entry.
			if ( seen.has( key ) ) {
				say(
					sprintf(
						/* translators: %s: a term. */
						__(
							'“%s” is already in the dictionary.',
							'lwtv-underscores'
						),
						term
					)
				);
				continue;
			}
			if ( term.length > maxLength ) {
				say(
					sprintf(
						/* translators: %d: most characters in a term. */
						__(
							'Not added: terms can be %d characters at most.',
							'lwtv-underscores'
						),
						maxLength
					)
				);
				continue;
			}
			if ( kept.length >= maxTerms ) {
				say(
					sprintf(
						/* translators: %d: most terms. */
						__(
							'Not added: the dictionary holds %d terms.',
							'lwtv-underscores'
						),
						maxTerms
					)
				);
				break;
			}
			seen.add( key );
			kept.push( term );
		}
		setTerms( kept );
		// Messages name rows of the saved list; edits shift them.
		setErrors( [] );
		setWarnings( [] );
	};

	const save = () => {
		setConfirming( false );
		poll.invalidate();
		generation.current++;
		setBusy( true );
		setNotice( null );
		apiFetch( {
			path: `/${ REST }/dictionary`,
			method: 'POST',
			data: { dictionary: terms },
		} )
			.then( ( next ) => {
				// Start the draft again from what was saved (the server
				// cleans it); take() also remembers the started jobs, so
				// their end is announced.
				savedJson.current = null;
				take( next );
				const n = savedNotice( next.applied, next.indexes || [] );
				setNotice( n );
				say( [ n.message, ...n.details ].join( ' ' ) );
				poll.restart();
			} )
			.catch( ( e ) => {
				if ( e?.code === 'lwtv_meili_dictionary_invalid' ) {
					const found = e.data?.errors || [];
					setErrors( found );
					setWarnings( e.data?.warnings || [] );
					const message = sprintf(
						/* translators: %d: number of errors. */
						_n(
							'Not saved: %d error to fix.',
							'Not saved: %d errors to fix.',
							found.length,
							'lwtv-underscores'
						),
						found.length
					);
					setNotice( { status: 'error', message, details: [] } );
					say( message );
					return;
				}
				const message =
					e?.message ||
					__( 'Could not save the dictionary.', 'lwtv-underscores' );
				setNotice( { status: 'error', message, details: [] } );
				say( message );
			} )
			.finally( () => setBusy( false ) );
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

	// Server messages name a row in the list; show them by term.
	const named = ( list ) =>
		list.map( ( m ) =>
			m.row >= 0 && terms[ m.row ]
				? sprintf(
						/* translators: 1: a term, 2: what's wrong with it. */
						__( '“%1$s”: %2$s', 'lwtv-underscores' ),
						terms[ m.row ],
						m.message
					)
				: m.message
		);
	const errorText = named( errors );
	const warningText = named( warnings );
	const hasMessages = errorText.length > 0 || warningText.length > 0;

	return (
		<div className="lwtv-settings__dictionary">
			<p className="lwtv-settings__intro" id="lwtv-dictionary-help">
				{ HELP }
			</p>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
					{ notice.details.length > 0 && (
						<ul>
							{ notice.details.map( ( d ) => (
								<li key={ d }>{ d }</li>
							) ) }
						</ul>
					) }
				</Notice>
			) }
			<div className="lwtv-settings__cols">
				<section
					className="lwtv-settings__card lwtv-settings__dictionary-main"
					aria-labelledby="lwtv-dictionary-title"
				>
					<div className="lwtv-settings__card-head">
						<h2 id="lwtv-dictionary-title">
							{ __( 'Dictionary', 'lwtv-underscores' ) }
						</h2>
						<p className="lwtv-settings__total">
							{ sprintf(
								/* translators: 1: terms in the list, 2: most terms. */
								__( '%1$d of %2$d terms', 'lwtv-underscores' ),
								terms.length,
								maxTerms
							) }
						</p>
					</div>
					<div className="lwtv-settings__card-body">
						<WordChips
							id="lwtv-dictionary-terms"
							label={ __(
								'Dictionary terms',
								'lwtv-underscores'
							) }
							placeholder={ __(
								'Type a term, then press Enter',
								'lwtv-underscores'
							) }
							words={ terms }
							onChange={ change }
							onRemoved={ ( term ) =>
								say(
									sprintf(
										/* translators: %s: a term. */
										__(
											'Removed “%s”.',
											'lwtv-underscores'
										),
										term
									)
								)
							}
							disabled={ busy }
							full={ terms.length >= maxTerms }
							describedBy={ `lwtv-dictionary-help${
								hasMessages ? ' lwtv-dictionary-messages' : ''
							}` }
						/>
						<p className="lwtv-settings__hint">
							{ __(
								'A comma also ends a term, so you can paste a comma-separated list.',
								'lwtv-underscores'
							) }
						</p>
						{ hasMessages && (
							<ul
								id="lwtv-dictionary-messages"
								className="lwtv-settings__messages"
							>
								{ errorText.map( ( m, i ) => (
									<li key={ `e${ i }` } className="is-error">
										<strong>
											{ __(
												'Error:',
												'lwtv-underscores'
											) }
										</strong>{ ' ' }
										{ m }
									</li>
								) ) }
								{ warningText.map( ( m, i ) => (
									<li
										key={ `w${ i }` }
										className="is-warning"
									>
										<strong>
											{ __(
												'Warning:',
												'lwtv-underscores'
											) }
										</strong>{ ' ' }
										{ m }
									</li>
								) ) }
							</ul>
						) }
					</div>
					<div className="lwtv-settings__card-foot lwtv-settings__dictionary-foot">
						<Button
							variant="primary"
							onClick={ () => setConfirming( true ) }
							disabled={ busy || ! dirty }
							isBusy={ busy }
							accessibleWhenDisabled
						>
							{ __( 'Save and apply', 'lwtv-underscores' ) }
						</Button>
						{ dirty && (
							<span className="lwtv-settings__dirty">
								{ __( 'Unsaved changes', 'lwtv-underscores' ) }
							</span>
						) }
					</div>
				</section>
				<section
					className="lwtv-settings__card lwtv-settings__rail"
					aria-labelledby="lwtv-dictionary-jobs-title"
				>
					<div className="lwtv-settings__card-head">
						<h2 id="lwtv-dictionary-jobs-title">
							{ __( 'Indexes', 'lwtv-underscores' ) }
						</h2>
					</div>
					<ul className="lwtv-settings__dictionary-jobs">
						{ data.indexes.map( ( row ) => (
							<li key={ row.type }>
								<span className="lwtv-settings__rail-name">
									{ row.label }
								</span>
								<span className="lwtv-settings__job">
									<JobIcon job={ row.job } />
									{ row.job
										? jobText( row.job )
										: __(
												'No job yet',
												'lwtv-underscores'
											) }
								</span>
							</li>
						) ) }
					</ul>
					<p className="lwtv-settings__note">
						{ __(
							'The last job on each index: a save applies through it. Search → MS Logs shows the reprocessing tasks.',
							'lwtv-underscores'
						) }
					</p>
				</section>
			</div>
			{ confirming && (
				<Modal
					title={ __( 'Save the dictionary?', 'lwtv-underscores' ) }
					onRequestClose={ () => setConfirming( false ) }
				>
					<p>{ REPROCESS }</p>
					<div className="lwtv-settings__modal-buttons">
						<Button
							variant="tertiary"
							onClick={ () => setConfirming( false ) }
						>
							{ __( 'Cancel', 'lwtv-underscores' ) }
						</Button>
						<Button variant="primary" onClick={ save }>
							{ __( 'Save and apply', 'lwtv-underscores' ) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
