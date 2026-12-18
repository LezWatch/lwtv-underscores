/**
 * The Search Analytics screen, for a weekly review: a 7 / 30 / 90 day range
 * (kept in the URL as &range=), a one-line summary with changes since the
 * previous period, searches and zero-result rate per day, and the worklist of
 * failed searches to act on or dismiss. Top searches and speed sit beside it;
 * the full top and slow tables, the CSV and Clear are below.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import useAnnounce, { LiveRegion } from '../shared/useAnnounce';
import DailyCharts from './DailyCharts';
import DismissedList from './DismissedList';
import { DASH, ms } from './numbers';
import { num } from './format';
import RangePicker from './RangePicker';
import ReportTable from './ReportTable';
import SummaryLine from './SummaryLine';
import Worklist from './Worklist';
import NewTabLink from '../shared/NewTabLink';
import {
	CAN_MANAGE,
	COMPARE_URL,
	CSV_URL,
	DISMISSALS,
	RANGES,
	REST,
} from './config';
import './style.scss';

/**
 * The range named in the URL, or the first (7).
 *
 * @return {number} Days.
 */
function rangeFromUrl() {
	try {
		const days = Number(
			new URL( window.location.href ).searchParams.get( 'range' )
		);
		return RANGES.includes( days ) ? days : RANGES[ 0 ];
	} catch {
		return RANGES[ 0 ];
	}
}

/**
 * Put the range in the URL without a reload.
 *
 * @param {number} days Days.
 */
function rangeToUrl( days ) {
	try {
		const url = new URL( window.location.href );
		url.searchParams.set( 'range', String( days ) );
		window.history.replaceState( window.history.state, '', url );
	} catch {}
}

/**
 * "Showing the last N days." for the live region.
 *
 * @param {number} days Days.
 * @return {string} Text.
 */
function showing( days ) {
	return sprintf(
		/* translators: %d: number of days. */
		_n(
			'Showing the last %d day.',
			'Showing the last %d days.',
			days,
			'lwtv-underscores'
		),
		days
	);
}

/**
 * Search → Compare for a row's term, on the row's index when it has one.
 *
 * @param {Object} row Table row.
 * @return {string} URL.
 */
function testUrl( row ) {
	let url = `${ COMPARE_URL }&q=${ encodeURIComponent( row.term ) }`;
	if ( row.scope && 'all' !== row.scope ) {
		url += `&type=${ encodeURIComponent( row.scope ) }`;
	}
	return url;
}

export default function AnalyticsApp() {
	const [ days, setDays ] = useState( rangeFromUrl );
	const [ data, setData ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ loadError, setLoadError ] = useState( '' );
	const [ clearing, setClearing ] = useState( false );
	const [ clearError, setClearError ] = useState( '' );
	const [ cleared, setCleared ] = useState( '' );
	const [ dismissing, setDismissing ] = useState( false );
	const [ dismissError, setDismissError ] = useState( '' );
	const [ showDismissed, setShowDismissed ] = useState( false );
	const [ announcement, say ] = useAnnounce();
	// Only the newest request may fill the screen.
	const latest = useRef( 0 );
	// Announce a range only after the user changed it, not on first load.
	const changed = useRef( false );

	const load = useCallback(
		( range ) => {
			const run = ++latest.current;
			setLoading( true );
			return apiFetch( { path: `/${ REST }?range=${ range }` } )
				.then( ( response ) => {
					if ( run !== latest.current ) {
						return;
					}
					setData( response );
					setLoadError( '' );
					if ( changed.current ) {
						changed.current = false;
						say( showing( range ) );
					}
				} )
				.catch( ( e ) => {
					if ( run !== latest.current ) {
						return;
					}
					setLoadError(
						e?.message ||
							__(
								'Could not load the search analytics.',
								'lwtv-underscores'
							)
					);
				} )
				.finally( () => {
					if ( run === latest.current ) {
						setLoading( false );
					}
				} );
		},
		[ say ]
	);

	useEffect( () => {
		load( days );
	}, [ days, load ] );

	const choose = ( range ) => {
		changed.current = true;
		setCleared( '' );
		setDays( range );
		rangeToUrl( range );
	};

	const clearAll = () => {
		// eslint-disable-next-line no-alert -- A plain confirmation is enough for an admins-only tool.
		const sure = window.confirm(
			__(
				'Delete every logged search? This can’t be undone.',
				'lwtv-underscores'
			)
		);
		if ( ! sure ) {
			return;
		}

		setClearing( true );
		setClearError( '' );
		setCleared( '' );
		apiFetch( { path: `/${ REST }`, method: 'DELETE' } )
			.then( ( response ) => {
				const deleted = Number( response?.deleted ) || 0;
				const message = sprintf(
					/* translators: %s: number of searches deleted. */
					_n(
						'Deleted %s logged search.',
						'Deleted %s logged searches.',
						deleted,
						'lwtv-underscores'
					),
					deleted.toLocaleString()
				);
				// Shown, and spoken once by the live region (not by a Notice too).
				setCleared( message );
				say( message );
				return load( days );
			} )
			.catch( ( e ) =>
				setClearError(
					e?.message ||
						__(
							'Could not delete the logged searches.',
							'lwtv-underscores'
						)
				)
			)
			.finally( () => setClearing( false ) );
	};

	// Dismiss a term in some scopes, then reload so counts and charts agree.
	const dismiss = ( term, scopes ) => {
		setDismissing( true );
		setDismissError( '' );
		return apiFetch( {
			path: `/${ DISMISSALS }`,
			method: 'POST',
			data: { term, scopes },
		} )
			.then( () => {
				say(
					sprintf(
						/* translators: %s: search term. */
						__( 'Dismissed “%s”.', 'lwtv-underscores' ),
						term
					)
				);
				return load( days );
			} )
			.catch( ( e ) =>
				setDismissError(
					e?.message ||
						__(
							'Could not dismiss that search.',
							'lwtv-underscores'
						)
				)
			)
			.finally( () => setDismissing( false ) );
	};

	const undo = ( term, scope ) =>
		apiFetch( {
			path: `/${ DISMISSALS }`,
			method: 'DELETE',
			data: { term, scope },
		} )
			.then( () => {
				say(
					sprintf(
						/* translators: %s: search term. */
						__( '“%s” is back on the list.', 'lwtv-underscores' ),
						term
					)
				);
				return load( days );
			} )
			.catch( ( e ) =>
				setDismissError(
					e?.message ||
						__(
							'Could not undo that dismissal.',
							'lwtv-underscores'
						)
				)
			);

	if ( ! data ) {
		return loadError ? (
			<Notice status="error" isDismissible={ false }>
				{ loadError }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const empty = ! data.summary || ! data.summary.total;
	// Searches slower than the threshold or served by the fallback (the table's top groups).
	const slowCount = ( data.slow || [] ).reduce(
		( n, row ) => n + Number( row.searches || 0 ),
		0
	);

	return (
		<div className="lwtv-analytics" aria-busy={ loading }>
			<LiveRegion text={ announcement } />

			<div className="lwtv-analytics__toolbar">
				<RangePicker days={ days } onChange={ choose } />
				{ loading && <Spinner /> }
				<div className="lwtv-analytics__actions">
					{ CSV_URL && (
						<a
							className="button"
							href={ `${ CSV_URL }&range=${ days }` }
						>
							{ __( 'Download CSV', 'lwtv-underscores' ) }
						</a>
					) }
				</div>
			</div>

			{ loadError && (
				<Notice status="error" isDismissible={ false }>
					{ loadError }
				</Notice>
			) }
			{ clearError && (
				<Notice status="error" onRemove={ () => setClearError( '' ) }>
					{ clearError }
				</Notice>
			) }
			{ cleared && (
				<p className="lwtv-analytics__cleared">{ cleared }</p>
			) }

			{ empty ? (
				<p className="lwtv-analytics__empty">
					{ __(
						'No searches logged in this range.',
						'lwtv-underscores'
					) }
				</p>
			) : (
				<>
					<SummaryLine
						summary={ data.summary }
						change={ data.change }
						days={ days }
					/>
					<DailyCharts daily={ data.daily } />

					{ dismissError && (
						<Notice
							status="error"
							onRemove={ () => setDismissError( '' ) }
						>
							{ dismissError }
						</Notice>
					) }

					<div className="lwtv-analytics__columns">
						<div className="lwtv-analytics__main">
							{ showDismissed ? (
								<DismissedList
									onUndo={ undo }
									onClose={ () => setShowDismissed( false ) }
								/>
							) : (
								<Worklist
									worklist={ data.worklist || {} }
									busy={ dismissing }
									onDismiss={ dismiss }
									onUndo={ undo }
									onDismissed={ () =>
										setShowDismissed( true )
									}
								/>
							) }
						</div>

						<aside className="lwtv-analytics__side">
							<section className="card lwtv-analytics__panel">
								<h2>
									{ __( 'Top searches', 'lwtv-underscores' ) }
								</h2>
								<ol className="lwtv-analytics__top">
									{ ( data.top || [] )
										.slice( 0, 10 )
										.map( ( row ) => (
											<li
												key={ `${ row.term }\u0000${ row.scope }` }
											>
												{ row.masked ||
												! COMPARE_URL ? (
													<span>
														{ row.masked
															? __(
																	'(hidden name)',
																	'lwtv-underscores'
																)
															: row.term }
													</span>
												) : (
													<NewTabLink
														href={ testUrl( row ) }
													>
														{ row.term }
													</NewTabLink>
												) }
												<span>
													{ num( row.searches ) }
												</span>
											</li>
										) ) }
								</ol>
								<a href="#lwtv-analytics-top">
									{ __(
										'All top searches',
										'lwtv-underscores'
									) }
								</a>
							</section>

							<section className="card lwtv-analytics__panel">
								<h2>{ __( 'Speed', 'lwtv-underscores' ) }</h2>
								<p>
									{ sprintf(
										/* translators: %s: number of slow or fallback searches. */
										_n(
											'%s search was slow or fell back to WordPress search.',
											'%s searches were slow or fell back to WordPress search.',
											slowCount,
											'lwtv-underscores'
										),
										num( slowCount )
									) }
								</p>
								<a href="#lwtv-analytics-slow">
									{ __(
										'See slow and fallback searches',
										'lwtv-underscores'
									) }
								</a>
							</section>
						</aside>
					</div>

					<h2 className="lwtv-analytics__reports-title">
						{ __( 'Full reports', 'lwtv-underscores' ) }
					</h2>

					<ReportTable
						id="lwtv-analytics-top"
						caption={ __( 'Top searches', 'lwtv-underscores' ) }
						rows={ data.top || [] }
						columns={ [
							{
								key: 'avg_hits',
								label: __( 'Average hits', 'lwtv-underscores' ),
								// Null when every search in the group fell back.
								value: ( row ) =>
									null === row.avg_hits ||
									undefined === row.avg_hits
										? DASH
										: Number(
												row.avg_hits
											).toLocaleString(),
							},
						] }
						action={ ( row ) =>
							COMPARE_URL ? (
								<NewTabLink href={ testUrl( row ) }>
									{ __( 'Test', 'lwtv-underscores' ) }
								</NewTabLink>
							) : null
						}
					/>

					<ReportTable
						id="lwtv-analytics-slow"
						caption={ __(
							'Slow and fallback searches',
							'lwtv-underscores'
						) }
						rows={ data.slow || [] }
						columns={ [
							{
								key: 'avg_ms',
								label: __( 'Average time', 'lwtv-underscores' ),
								value: ( row ) => ms( row.avg_ms ),
							},
							{
								key: 'fallbacks',
								label: __( 'Fallbacks', 'lwtv-underscores' ),
								value: ( row ) =>
									Number(
										row.fallbacks || 0
									).toLocaleString(),
							},
						] }
					/>
				</>
			) }

			{ CAN_MANAGE && (
				<details className="lwtv-analytics__manage">
					<summary>
						{ __( 'Manage logs', 'lwtv-underscores' ) }
					</summary>
					<p>
						{ __(
							'Logged searches older than 90 days are deleted every night. Clearing deletes every logged search now and can’t be undone. Dismissed searches are kept.',
							'lwtv-underscores'
						) }
					</p>
					<Button
						variant="secondary"
						isDestructive
						onClick={ clearAll }
						isBusy={ clearing }
						disabled={ clearing }
						// Keep focus on the button while it works.
						accessibleWhenDisabled
						__next40pxDefaultSize
					>
						{ __( 'Clear all logs…', 'lwtv-underscores' ) }
					</Button>
				</details>
			) }
		</div>
	);
}
