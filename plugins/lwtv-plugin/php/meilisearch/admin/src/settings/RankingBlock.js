/**
 * One index's ranking and field settings: five sections (searchable fields,
 * ranking rules, filterable fields, sortable fields, stop words), each with
 * its own Reset to default, then Save and apply and Reset all.
 *
 * Save always sends all five settings; the server keeps a setting's "default
 * changed since" mark when its value hasn't changed.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Modal, Notice } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { isRunning, jobText } from '../shared/jobText';
import { RulesList, SearchableList, StopWordsField } from './RankingLists';
import RankingSection, { FieldChecks } from './RankingSection';
import { appliedNotice, pill } from './TypoBlock';
import { REST } from './config';
import {
	KEYS,
	REPROCESS,
	changedKeys,
	checkDraft,
	titles,
	toDraft,
} from './ranking';

export default function RankingBlock( {
	row,
	hidden,
	limits,
	builtIn,
	say,
	onSaved,
	onDirty,
} ) {
	const saved = JSON.stringify( row.settings );
	const [ draft, setDraft ] = useState( () => toDraft( row.settings ) );
	const [ errors, setErrors ] = useState( {} );
	const [ wordError, setWordError ] = useState( '' );
	const [ notice, setNotice ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ confirm, setConfirm ] = useState( null );
	const heading = useRef( null );
	const sectionHeads = useRef( {} );
	const id = `lwtv-ranking-${ row.type }`;
	const title = titles();

	// New saved values (a save here, or one made elsewhere and picked up by a
	// reload or poll): follow them, unless that would throw away edits.
	const [ outside, setOutside ] = useState( false );
	const latestDraft = useRef( draft );
	latestDraft.current = draft;
	const lastSaved = useRef( saved );
	useEffect( () => {
		const before = JSON.parse( lastSaved.current );
		const next = JSON.parse( saved );
		lastSaved.current = saved;
		const now = latestDraft.current;
		if ( ! changedKeys( now, next ).length ) {
			setOutside( false );
		} else if ( ! changedKeys( now, before ).length ) {
			setDraft( toDraft( next ) );
			setOutside( false );
		} else {
			setOutside( true );
			say(
				sprintf(
					/* translators: %s: index label. */
					__(
						'The %s index settings were saved somewhere else. Your unsaved changes are kept.',
						'lwtv-underscores'
					),
					row.label
				)
			);
		}
	}, [ saved, say, row.label ] );

	const changed = changedKeys( draft, row.settings );
	const isDirty = changed.length > 0;
	useEffect( () => {
		onDirty( row.type, isDirty );
	}, [ row.type, isDirty, onDirty ] );

	const running = isRunning( row.job );
	const locked = running || busy;
	const checks = checkDraft( draft );
	const valid = 0 === Object.keys( checks ).length;
	// Server errors last until their setting is edited; the checks run live.
	const shown = { ...errors, ...checks };
	const badge = pill( row.job );

	const publicFields = row.fields.filter(
		( name ) => ! row.private.includes( name )
	);
	const checkable = [
		...row.required_filterable,
		...publicFields.filter(
			( name ) => ! row.required_filterable.includes( name )
		),
	];

	// The "Saved. Applying…" notice goes once that apply has finished.
	const wasRunning = useRef( running );
	useEffect( () => {
		if ( wasRunning.current && ! running ) {
			setNotice( ( current ) =>
				'success' === current?.status ? null : current
			);
		}
		wasRunning.current = running;
	}, [ running ] );

	const clearError = ( key ) =>
		setErrors( ( current ) => {
			if ( ! current[ key ] ) {
				return current;
			}
			const next = { ...current };
			delete next[ key ];
			return next;
		} );

	const set = ( key, value ) => {
		setDraft( ( current ) => ( { ...current, [ key ]: value } ) );
		clearError( key );
	};

	// Keep and clearing an invalid value don't change what's in use, so
	// they leave unsaved edits in other sections alone and focus that section.
	const send = ( path, body, { apply = true, only = '' } = {} ) => {
		setBusy( true );
		setErrors( {} );
		setNotice( null );
		apiFetch( { path, method: 'POST', data: body } )
			.then( ( next ) => {
				onSaved( next.index );
				if ( ! only ) {
					setDraft( toDraft( next.index.settings ) );
					setOutside( false );
				}
				if ( apply ) {
					const n = appliedNotice(
						next.applied,
						row.label,
						next.reason
					);
					setNotice( n );
					say( n.message );
				} else {
					say( __( 'Kept your value.', 'lwtv-underscores' ) );
				}
				( only
					? sectionHeads.current[ only ]
					: heading.current
				)?.focus();
			} )
			.catch( ( e ) => {
				const found = e?.data?.errors || {};
				setErrors( found );
				const message =
					e?.message ||
					__(
						'Could not save the index settings.',
						'lwtv-underscores'
					);
				setNotice( { status: 'error', message } );
				say( message );
				// Take focus to the first section with a problem.
				const first = KEYS.find( ( key ) => found[ key ] );
				( first
					? sectionHeads.current[ first ]
					: heading.current
				)?.focus();
			} )
			.finally( () => setBusy( false ) );
	};

	const doSave = () => {
		setConfirm( null );
		send( `/${ REST }/index-settings`, {
			type: row.type,
			settings: Object.fromEntries(
				KEYS.map( ( key ) => [ key, draft[ key ] ] )
			),
		} );
	};

	const save = () => {
		if ( locked || ! isDirty || ! valid ) {
			return;
		}
		const reprocess = REPROCESS.some( ( key ) => changed.includes( key ) );
		if ( reprocess ) {
			setConfirm( 'save' );
			return;
		}
		doSave();
	};

	// Customised: the server saves and applies the defaults. Defaults with
	// only unsaved edits: just put the form back.
	const resetAll = () => {
		setConfirm( null );
		if ( row.is_default ) {
			setDraft( toDraft( row.settings ) );
			setOutside( false );
			setErrors( {} );
			setWordError( '' );
			say(
				sprintf(
					/* translators: %s: index label. */
					__(
						'Unsaved changes to %s discarded.',
						'lwtv-underscores'
					),
					row.label
				)
			);
			heading.current?.focus();
			return;
		}
		send( `/${ REST }/index-settings/reset`, { type: row.type } );
	};

	// One section back to the default, in the draft only; Save then drops the stored value.
	const resetKey = ( key ) => {
		if ( locked ) {
			return;
		}
		set( key, [ ...( row.defaults[ key ] || [] ) ] );
		if ( 'stopWords' === key ) {
			setWordError( '' );
		}
		say(
			sprintf(
				/* translators: %s: section title. */
				__(
					'%s set to the default. Save and apply to use it.',
					'lwtv-underscores'
				),
				title[ key ]
			)
		);
		sectionHeads.current[ key ]?.focus();
	};

	const keep = ( key ) => {
		if ( ! locked ) {
			send(
				`/${ REST }/index-settings/keep`,
				{ type: row.type, key },
				{ apply: false, only: key }
			);
		}
	};

	// An invalid saved value isn't used; clearing it removes it from storage.
	const clearKey = ( key ) => {
		if ( ! locked ) {
			send(
				`/${ REST }/index-settings/reset`,
				{ type: row.type, key },
				{
					only: key,
				}
			);
		}
	};

	const toggleIn = ( key ) => ( name, checked ) =>
		set(
			key,
			checked
				? [ ...draft[ key ], name ]
				: draft[ key ].filter( ( n ) => n !== name )
		);

	const errorId = ( key ) => `${ id }-${ key }-error`;
	const described = ( key, ...more ) =>
		[ ...more, shown[ key ] ? errorId( key ) : '' ]
			.filter( Boolean )
			.join( ' ' );

	const listProps = ( key ) => ( {
		id: `${ id }-${ key }`,
		value: draft[ key ],
		disabled: locked,
		say,
		describedBy: described( key ),
		onChange: ( list ) => set( key, list ),
	} );

	const sectionProps = ( key ) => ( {
		id: `${ id }-${ key }`,
		settingKey: key,
		title: title[ key ],
		row,
		value: draft[ key ],
		error: shown[ key ] || '',
		locked,
		onReset: resetKey,
		onKeep: keep,
		onClear: clearKey,
		headingRef: ( el ) => ( sectionHeads.current[ key ] = el ),
	} );

	let barText = __( 'No changes to save', 'lwtv-underscores' );
	if ( running ) {
		barText = sprintf(
			/* translators: %s: index label. */
			__( 'Applying settings to %s…', 'lwtv-underscores' ),
			row.label
		);
	} else if ( isDirty ) {
		barText = sprintf(
			/* translators: %d: number of changed settings. */
			_n(
				'%d unsaved change',
				'%d unsaved changes',
				changed.length,
				'lwtv-underscores'
			),
			changed.length
		);
	}

	return (
		<div className="lwtv-settings__typo-block" hidden={ hidden }>
			{ outside && isDirty && (
				<Notice
					status="warning"
					isDismissible={ false }
					actions={ [
						{
							label: __(
								'Load the saved settings',
								'lwtv-underscores'
							),
							onClick: () => {
								setDraft( toDraft( row.settings ) );
								setErrors( {} );
								setWordError( '' );
								setOutside( false );
								heading.current?.focus();
							},
							variant: 'secondary',
						},
					] }
				>
					{ sprintf(
						/* translators: %s: index label. */
						__(
							'The %s index settings were saved somewhere else (another tab, or another admin) while you were editing. Your unsaved changes are kept; Save and apply would replace what was saved.',
							'lwtv-underscores'
						),
						row.label
					) }
				</Notice>
			) }
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			<section
				className="lwtv-settings__card lwtv-settings__typo-card"
				aria-labelledby={ `${ id }-heading` }
				aria-busy={ running ? true : undefined }
			>
				<div className="lwtv-settings__card-head">
					<h2
						ref={ heading }
						tabIndex={ -1 }
						id={ `${ id }-heading` }
					>
						{ row.label }
						{ badge && (
							<span
								className={ `lwtv-settings__pill ${ badge.className }` }
							>
								{ badge.text }
							</span>
						) }
					</h2>
					<p className="lwtv-settings__total">
						{ row.is_default
							? __( 'Using the defaults', 'lwtv-underscores' )
							: __( 'Customised', 'lwtv-underscores' ) }
					</p>
				</div>

				{ 'failed' === row.job?.state && (
					<p className="lwtv-settings__job-failed">
						{ jobText( row.job ) }
					</p>
				) }

				{ shown.settings && (
					<div className="lwtv-settings__typo-section is-single">
						<p className="lwtv-settings__error">
							{ shown.settings }
						</p>
					</div>
				) }

				<div
					className={ `lwtv-settings__typo-form${
						running ? ' is-locked' : ''
					}` }
				>
					<RankingSection
						{ ...sectionProps( 'searchableAttributes' ) }
					>
						<SearchableList
							{ ...listProps( 'searchableAttributes' ) }
							fields={ row.fields }
							privateFields={ row.private }
						/>
					</RankingSection>

					<RankingSection { ...sectionProps( 'rankingRules' ) }>
						<RulesList
							{ ...listProps( 'rankingRules' ) }
							publicFields={ publicFields }
							builtIn={ builtIn }
						/>
					</RankingSection>

					<RankingSection
						{ ...sectionProps( 'filterableAttributes' ) }
					>
						<FieldChecks
							id={ `${ id }-filter` }
							legend={ __(
								'Fields searches can filter on',
								'lwtv-underscores'
							) }
							fields={ checkable }
							value={ draft.filterableAttributes }
							required={ row.required_filterable }
							requiredNote={ __(
								'Needed to remove deleted posts',
								'lwtv-underscores'
							) }
							disabled={ locked }
							describedBy={ described( 'filterableAttributes' ) }
							onChange={ toggleIn( 'filterableAttributes' ) }
						/>
					</RankingSection>

					<RankingSection { ...sectionProps( 'sortableAttributes' ) }>
						<FieldChecks
							id={ `${ id }-sort` }
							legend={ __(
								'Fields searches can sort by',
								'lwtv-underscores'
							) }
							fields={ publicFields }
							value={ draft.sortableAttributes }
							disabled={ locked }
							describedBy={ described( 'sortableAttributes' ) }
							onChange={ toggleIn( 'sortableAttributes' ) }
						/>
					</RankingSection>

					<RankingSection { ...sectionProps( 'stopWords' ) }>
						<StopWordsField
							{ ...listProps( 'stopWords' ) }
							limits={ limits }
							problem={ wordError }
							onProblem={ setWordError }
						/>
					</RankingSection>
				</div>

				<div className="lwtv-settings__actionbar">
					<p
						className={ `lwtv-settings__actionbar-text${
							isDirty && ! running ? ' is-dirty' : ''
						}` }
						// While a job runs, say() already reports it.
						aria-live={ running ? 'off' : 'polite' }
					>
						{ barText }
					</p>
					<div className="lwtv-settings__actionbar-buttons">
						{ ( ! row.is_default || isDirty ) && (
							<Button
								variant="secondary"
								onClick={ () => setConfirm( 'reset' ) }
								disabled={ locked }
								accessibleWhenDisabled
							>
								{ __( 'Reset all', 'lwtv-underscores' ) }
							</Button>
						) }
						<Button
							variant="primary"
							onClick={ save }
							isBusy={ busy }
							disabled={ locked || ! isDirty || ! valid }
							accessibleWhenDisabled
						>
							{ __( 'Save and apply', 'lwtv-underscores' ) }
						</Button>
					</div>
				</div>
			</section>

			{ 'save' === confirm && (
				<Modal
					title={ sprintf(
						/* translators: %s: index label. */
						__( 'Save the %s settings?', 'lwtv-underscores' ),
						row.label
					) }
					onRequestClose={ () => setConfirm( null ) }
					size="small"
				>
					<p>
						{ __(
							'Meilisearch will reprocess the whole index. Search keeps working, but changes take a few minutes to show.',
							'lwtv-underscores'
						) }
					</p>
					<div className="lwtv-settings__modal-buttons">
						<Button
							variant="tertiary"
							onClick={ () => setConfirm( null ) }
						>
							{ __( 'Cancel', 'lwtv-underscores' ) }
						</Button>
						<Button variant="primary" onClick={ doSave }>
							{ __( 'Save', 'lwtv-underscores' ) }
						</Button>
					</div>
				</Modal>
			) }

			{ 'reset' === confirm && (
				<Modal
					title={ sprintf(
						/* translators: %s: index label. */
						__( 'Reset %s to the defaults?', 'lwtv-underscores' ),
						row.label
					) }
					onRequestClose={ () => setConfirm( null ) }
					size="small"
				>
					<p>
						{ row.is_default
							? __(
									'This discards your unsaved changes. The saved settings are already the defaults.',
									'lwtv-underscores'
								)
							: __(
									'This saves the default ranking and field settings and applies them now. Your customised settings, and any unsaved changes, are lost. If the filterable or sortable fields change, Meilisearch reprocesses the whole index.',
									'lwtv-underscores'
								) }
					</p>
					<div className="lwtv-settings__modal-buttons">
						<Button
							variant="tertiary"
							onClick={ () => setConfirm( null ) }
						>
							{ __( 'Cancel', 'lwtv-underscores' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive
							onClick={ resetAll }
						>
							{ row.is_default
								? __( 'Discard changes', 'lwtv-underscores' )
								: __( 'Reset and apply', 'lwtv-underscores' ) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
