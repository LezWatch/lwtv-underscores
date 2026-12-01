/**
 * Search → MS Logs: the search server's latest tasks for this site's
 * indexes. Failed tasks show their error. Loads on open and on Refresh.
 *
 * Jobs (Search → Settings → Status) are what WordPress started; tasks are
 * what the server did, including command-line runs and syncs on save.
 *
 * Design: docs/superpowers/specs/2026-11-30-meilisearch-tasks-dictionary-design.md
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { REST } from '../settings/config';
import useAnnounce, { LiveRegion } from '../shared/useAnnounce';
import './style.scss';

const STATUS = {
	succeeded: __( 'Succeeded', 'lwtv-underscores' ),
	failed: __( 'Failed', 'lwtv-underscores' ),
	processing: __( 'Processing', 'lwtv-underscores' ),
	enqueued: __( 'Queued', 'lwtv-underscores' ),
	canceled: __( 'Cancelled', 'lwtv-underscores' ),
};

// Which pill colour each status uses.
const PILL = {
	succeeded: 'is-applied',
	failed: 'is-failed',
	canceled: 'is-failed',
	processing: 'is-pending',
	enqueued: 'is-pending',
};

export default function LogsApp() {
	const [ data, setData ] = useState( null );
	const [ failed, setFailed ] = useState( '' );
	const [ loading, setLoading ] = useState( false );
	const [ shown, setShown ] = useState( {} );
	const [ announcement, say ] = useAnnounce();
	// Only the latest request's answer counts.
	const generation = useRef( 0 );

	// Resolves true when the tasks loaded, false when they didn't.
	const load = useCallback( () => {
		const mine = ++generation.current;
		setLoading( true );
		return apiFetch( { path: `/${ REST }/tasks` } )
			.then( ( next ) => {
				if ( mine !== generation.current ) {
					return false;
				}
				setData( next );
				setFailed( '' );
				return ! next?.error;
			} )
			.catch( ( e ) => {
				if ( mine !== generation.current ) {
					return false;
				}
				setFailed(
					e?.message ||
						__( 'Could not load the tasks.', 'lwtv-underscores' )
				);
				return false;
			} )
			.finally( () => {
				if ( mine === generation.current ) {
					setLoading( false );
				}
			} );
	}, [] );

	useEffect( () => {
		load();
	}, [ load ] );

	const refresh = () =>
		load().then( ( ok ) =>
			say(
				ok
					? __( 'Tasks refreshed.', 'lwtv-underscores' )
					: __( 'Could not load the tasks.', 'lwtv-underscores' )
			)
		);

	const error = failed || data?.error || '';
	// On an error, show only the error: older rows would look current.
	const tasks = error ? [] : data?.tasks || [];

	return (
		<div className="lwtv-logs">
			<LiveRegion text={ announcement } />
			<div className="lwtv-logs__head">
				<p className="lwtv-logs__hint">
					{ __(
						'The last 15 things the search server did for this site’s indexes, newest first, including command-line runs and syncs on save. Jobs on Search → Settings → Status are what WordPress started.',
						'lwtv-underscores'
					) }
				</p>
				<Button
					variant="secondary"
					icon="update"
					onClick={ refresh }
					disabled={ loading }
					isBusy={ loading }
					accessibleWhenDisabled
				>
					{ __( 'Refresh', 'lwtv-underscores' ) }
				</Button>
			</div>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: error message. */
						__(
							'Could not load the tasks: %s',
							'lwtv-underscores'
						),
						error
					) }
				</Notice>
			) }
			{ ! data && ! error && <Spinner /> }
			{ data && ! error && 0 === tasks.length && (
				<p>
					{ __(
						'No recent tasks for this site’s indexes.',
						'lwtv-underscores'
					) }
				</p>
			) }
			{ tasks.length > 0 && (
				<table className="lwtv-logs__table">
					<caption className="screen-reader-text">
						{ __(
							'Recent search server tasks, newest first',
							'lwtv-underscores'
						) }
					</caption>
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Task', 'lwtv-underscores' ) }
							</th>
							<th scope="col">
								{ __( 'Index', 'lwtv-underscores' ) }
							</th>
							<th scope="col">
								{ __( 'Type', 'lwtv-underscores' ) }
							</th>
							<th scope="col">
								{ __( 'Status', 'lwtv-underscores' ) }
							</th>
							<th scope="col">
								{ __( 'Duration', 'lwtv-underscores' ) }
							</th>
							<th scope="col">
								{ __( 'Finished', 'lwtv-underscores' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ tasks.map( ( task ) => (
							<TaskRow
								key={ task.uid }
								task={ task }
								showError={ !! shown[ task.uid ] }
								onToggle={ () =>
									setShown( ( was ) => ( {
										...was,
										[ task.uid ]: ! was[ task.uid ],
									} ) )
								}
							/>
						) ) }
					</tbody>
				</table>
			) }
		</div>
	);
}

/**
 * One task, plus its error row when shown.
 *
 * @param {Object}     props           Props.
 * @param {Object}     props.task      A row from GET /tasks.
 * @param {boolean}    props.showError Whether the error is shown.
 * @param {() => void} props.onToggle  Show or hide the error.
 * @return {Element} Rows.
 */
function TaskRow( { task, showError, onToggle } ) {
	const errorId = `lwtv-logs-error-${ task.uid }`;

	return (
		<>
			<tr>
				<td data-label={ __( 'Task', 'lwtv-underscores' ) }>
					{ task.uid }
				</td>
				<td data-label={ __( 'Index', 'lwtv-underscores' ) }>
					{ task.index }
				</td>
				<td data-label={ __( 'Type', 'lwtv-underscores' ) }>
					<code>{ task.type }</code>
				</td>
				<td data-label={ __( 'Status', 'lwtv-underscores' ) }>
					{ /* One grid cell at phone width: the pill and its toggle stay together. */ }
					<span className="lwtv-logs__status">
						<span
							className={ `lwtv-logs__pill ${
								PILL[ task.status ] || ''
							}` }
						>
							{ STATUS[ task.status ] || task.status }
						</span>
						{ task.error && (
							<Button
								variant="link"
								className="lwtv-logs__error-toggle"
								aria-expanded={ showError }
								aria-controls={ errorId }
								onClick={ onToggle }
							>
								{ showError
									? __( 'Hide error', 'lwtv-underscores' )
									: __( 'Show error', 'lwtv-underscores' ) }
							</Button>
						) }
					</span>
				</td>
				<td data-label={ __( 'Duration', 'lwtv-underscores' ) }>
					{ duration( task.duration_ms ) }
				</td>
				<td data-label={ __( 'Finished', 'lwtv-underscores' ) }>
					{ task.finished_at
						? new Date( task.finished_at ).toLocaleString()
						: '—' }
				</td>
			</tr>
			{ task.error && (
				<tr
					id={ errorId }
					className="lwtv-logs__error"
					hidden={ ! showError }
				>
					<td colSpan={ 6 }>
						<code>{ task.error.code }</code>
						{ task.error.message
							? ` — ${ task.error.message }`
							: '' }
					</td>
				</tr>
			) }
		</>
	);
}

/**
 * A duration for people: "8 ms", "62.5 s", or "—" while unknown.
 *
 * @param {number|null} ms Milliseconds.
 * @return {string} Text.
 */
export function duration( ms ) {
	if ( null === ms || undefined === ms ) {
		return '—';
	}
	if ( ms < 1000 ) {
		return sprintf(
			/* translators: %d: milliseconds. */
			__( '%d ms', 'lwtv-underscores' ),
			ms
		);
	}
	return sprintf(
		/* translators: %s: seconds, one decimal. */
		__( '%s s', 'lwtv-underscores' ),
		( ms / 1000 ).toFixed( 1 )
	);
}
