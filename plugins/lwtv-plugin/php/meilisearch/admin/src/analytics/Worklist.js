/**
 * The failed searches to review, from Build\Search_Log_Worklist: one row per
 * term (every spelling of it, leading article or not) with the scopes it failed
 * in, a filter by group, the fitting actions per row (fix it here, then look it
 * up on Google, worded for the scope it failed in), and dismissal of the whole
 * row or of one scope, and Add as alias… (#880), which adds the search to a
 * term's Other Names, dismisses the row, and offers an undo.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import NewTabLink from '../shared/NewTabLink';
import AliasForm from './AliasForm';
import { ALIAS, CAN_MANAGE, RULES_URL, SHOWS_URL } from './config';
import { num, scopeLabel } from './format';

const PAGE = 10;

// Build\Search_Log_Mask::PLACEHOLDER: a masked (dead) name, never an alias.
const HIDDEN = '(hidden name)';

const GROUPS = [
	{
		id: 'all',
		label: __( 'All', 'lwtv-underscores' ),
		help: __(
			'Every failed search that has not been dismissed, most searched first. Likely noise is listed on its own.',
			'lwtv-underscores'
		),
	},
	{
		id: 'elsewhere',
		label: __( 'Found elsewhere', 'lwtv-underscores' ),
		help: __(
			'Found nothing in the scope people picked, but another scope finds it. Often a show that is missing, or a network or genre searched as a show.',
			'lwtv-underscores'
		),
	},
	{
		id: 'never',
		label: __( 'Never found', 'lwtv-underscores' ),
		help: __(
			'Found nothing in any scope it was searched in. It could be a typo, another language, or something not in the database yet.',
			'lwtv-underscores'
		),
	},
	{
		id: 'noise',
		label: __( 'Likely noise', 'lwtv-underscores' ),
		help: __(
			'Fewer than 3 letters: digits, symbols or stray keys. Safe to dismiss together.',
			'lwtv-underscores'
		),
	},
];

/**
 * Search → Rules with the term ready in a new one-way entry.
 *
 * @param {string} term Term.
 * @return {string} URL.
 */
function rulesUrl( term ) {
	return `${ RULES_URL }&q=${ encodeURIComponent( term ) }`;
}

/**
 * The TV Shows list searched for the term, every status.
 *
 * @param {string} term Term.
 * @return {string} URL.
 */
function showsUrl( term ) {
	return `${ SHOWS_URL }&s=${ encodeURIComponent( term ) }`;
}

/**
 * Why a row failed, in words.
 *
 * @param {Object} item Worklist item.
 * @return {string} Text.
 */
function why( item ) {
	const failed = item.scopes
		.map( ( s ) =>
			sprintf(
				/* translators: 1: scope, 2: number of searches. */
				__( '%1$s (%2$s)', 'lwtv-underscores' ),
				scopeLabel( s.scope ),
				num( s.searches )
			)
		)
		.join( ', ' );
	const nothing = sprintf(
		/* translators: %s: scopes with their search counts, e.g. "Shows (8), All (2)". */
		__( 'Nothing in %s.', 'lwtv-underscores' ),
		failed
	);

	if ( 'elsewhere' !== item.group || ! item.found_in.length ) {
		return nothing;
	}

	const found = item.found_in
		.map( ( s ) =>
			sprintf(
				/* translators: 1: scope, 2: average number of results. */
				__( '%1$s, %2$s results on average', 'lwtv-underscores' ),
				scopeLabel( s.scope ),
				num( s.avg_hits )
			)
		)
		.join( '; ' );

	return sprintf(
		/* translators: 1: "Nothing in Shows (8).", 2: where it was found, e.g. "All, 42 results on average". */
		__( '%1$s Found in %2$s.', 'lwtv-underscores' ),
		nothing,
		found
	);
}

/**
 * @param {Object}                                            props             Props.
 * @param {Object}                                            props.worklist    {items, counts, dismissed, total}.
 * @param {boolean}                                           props.busy        A dismissal is in flight.
 * @param {(term: string, scopes: string[]) => Promise<void>} props.onDismiss   Dismiss a term in some scopes.
 * @param {(term: string, scope: string) => Promise<void>}    props.onUndo      Undo one scope's dismissal.
 * @param {() => void}                                        props.onDismissed Open the dismissed list.
 * @return {Element} Section.
 */
export default function Worklist( {
	worklist,
	busy,
	onDismiss,
	onUndo,
	onDismissed,
} ) {
	const [ group, setGroup ] = useState( 'all' );
	const [ shown, setShown ] = useState( PAGE );
	// The row whose Add as alias form is open, by key.
	const [ aliasFor, setAliasFor ] = useState( null );
	// The last alias added: {term, scopes, result}, for its notice and undo.
	const [ added, setAdded ] = useState( null );
	const [ undoing, setUndoing ] = useState( false );
	const [ aliasError, setAliasError ] = useState( '' );
	const [ removed, setRemoved ] = useState( '' );

	const counts = worklist.counts || {};
	const all = worklist.items || [];
	const items =
		'all' === group
			? all.filter( ( item ) => 'noise' !== item.group )
			: all.filter( ( item ) => group === item.group );
	const visible = items.slice( 0, shown );
	const help = GROUPS.find( ( g ) => g.id === group )?.help;

	const dismissAll = () =>
		items.reduce(
			( chain, item ) =>
				chain.then( () =>
					onDismiss(
						item.term,
						item.scopes.map( ( s ) => s.scope )
					)
				),
			Promise.resolve()
		);

	// Saved: the row is handled, so dismiss it in every scope it failed in.
	const aliasSaved = ( item, result ) => {
		const scopes = item.scopes.map( ( s ) => s.scope );
		setAliasFor( null );
		setRemoved( '' );
		setAliasError( '' );
		setAdded( { term: item.term, scopes, result } );
		return onDismiss( item.term, scopes );
	};

	// The undo: take the alias off the term, then bring the row back.
	const removeAlias = () => {
		const { term, scopes, result } = added;
		setUndoing( true );
		setAliasError( '' );
		return apiFetch( {
			path: `/${ ALIAS }`,
			method: 'DELETE',
			data: {
				term,
				taxonomy: result.taxonomy,
				term_id: result.term_id,
			},
		} )
			.then( () =>
				scopes.reduce(
					( chain, scope ) =>
						chain.then( () => onUndo( term, scope ) ),
					Promise.resolve()
				)
			)
			.then( () => {
				setAdded( null );
				setRemoved(
					sprintf(
						/* translators: 1: search term, 2: term name. */
						__(
							'Removed “%1$s” from %2$s. It is back on the list.',
							'lwtv-underscores'
						),
						term,
						result.name
					)
				);
			} )
			.catch( ( e ) =>
				setAliasError(
					e?.message ||
						__( 'Could not remove the alias.', 'lwtv-underscores' )
				)
			)
			.finally( () => setUndoing( false ) );
	};

	return (
		<section
			className="lwtv-analytics__worklist card"
			aria-labelledby="lwtv-analytics-worklist-title"
		>
			<div className="lwtv-analytics__worklist-head">
				<h2 id="lwtv-analytics-worklist-title">
					{ sprintf(
						/* translators: %s: number of failed searches. */
						_n(
							'To review: %s failed search',
							'To review: %s failed searches',
							counts.all || 0,
							'lwtv-underscores'
						),
						num( counts.all )
					) }
				</h2>
				{ worklist.dismissed > 0 && (
					<Button variant="link" onClick={ onDismissed }>
						{ sprintf(
							/* translators: %s: number of dismissed searches. */
							_n(
								'%s dismissed',
								'%s dismissed',
								worklist.dismissed,
								'lwtv-underscores'
							),
							num( worklist.dismissed )
						) }
					</Button>
				) }
			</div>

			<div
				className="lwtv-analytics__groups"
				role="group"
				aria-label={ __( 'Show', 'lwtv-underscores' ) }
			>
				{ GROUPS.map( ( g ) => (
					<Button
						key={ g.id }
						variant={ group === g.id ? 'primary' : 'secondary' }
						aria-pressed={ group === g.id }
						onClick={ () => {
							setGroup( g.id );
							setShown( PAGE );
						} }
						__next40pxDefaultSize
					>
						{ sprintf(
							/* translators: 1: group name, 2: how many searches are in it. */
							__( '%1$s · %2$s', 'lwtv-underscores' ),
							g.label,
							num( counts[ g.id ] )
						) }
					</Button>
				) ) }
			</div>
			<p className="lwtv-analytics__group-help">{ help }</p>

			{ added && (
				<Notice
					status="success"
					onRemove={ () => setAdded( null ) }
					className="lwtv-analytics__alias-notice"
				>
					<p>
						{ sprintf(
							/* translators: 1: search term, 2: term name. */
							__(
								'Added “%1$s” to the Other Names of %2$s and dismissed it. Search finds it now.',
								'lwtv-underscores'
							),
							added.result.alias,
							added.result.name
						) }
					</p>
					<p className="lwtv-analytics__alias-notice-actions">
						<Button
							variant="secondary"
							onClick={ removeAlias }
							isBusy={ undoing }
							disabled={ undoing }
							accessibleWhenDisabled
						>
							{ __( 'Remove alias', 'lwtv-underscores' ) }
						</Button>
						{ added.result.edit_url && (
							<NewTabLink
								className="button"
								href={ added.result.edit_url }
							>
								{ __( 'Edit term', 'lwtv-underscores' ) }
							</NewTabLink>
						) }
						{ RULES_URL && (
							<NewTabLink
								className="button"
								href={ rulesUrl( added.term ) }
							>
								{ __(
									'Also add a one-way synonym',
									'lwtv-underscores'
								) }
							</NewTabLink>
						) }
					</p>
				</Notice>
			) }
			{ removed && (
				<Notice status="info" onRemove={ () => setRemoved( '' ) }>
					{ removed }
				</Notice>
			) }
			{ aliasError && (
				<Notice status="error" onRemove={ () => setAliasError( '' ) }>
					{ aliasError }
				</Notice>
			) }

			{ CAN_MANAGE && 'noise' === group && items.length > 0 && (
				<p>
					<Button
						variant="secondary"
						onClick={ dismissAll }
						isBusy={ busy }
						disabled={ busy }
						accessibleWhenDisabled
						__next40pxDefaultSize
					>
						{ __( 'Dismiss all noise', 'lwtv-underscores' ) }
					</Button>
				</p>
			) }

			{ visible.length ? (
				<ul className="lwtv-analytics__items">
					{ visible.map( ( item ) => (
						<li key={ item.key } className="lwtv-analytics__item">
							<div className="lwtv-analytics__item-text">
								<span className="lwtv-analytics__item-term">
									{ item.term }
								</span>
								{ item.new && (
									<span className="lwtv-analytics__badge">
										{ __( 'New', 'lwtv-underscores' ) }
									</span>
								) }
								<span className="lwtv-analytics__item-why">
									{ why( item ) }
								</span>
								{ item.variants?.length > 0 && (
									<span className="lwtv-analytics__item-variants">
										{ sprintf(
											/* translators: %s: other spellings of the search term, e.g. "Hunting wives". */
											__(
												'Also searched as %s.',
												'lwtv-underscores'
											),
											item.variants
												.map( ( v ) =>
													sprintf(
														/* translators: %s: a spelling of the search term. */
														__(
															'“%s”',
															'lwtv-underscores'
														),
														v
													)
												)
												.join( ', ' )
										) }
									</span>
								) }
								{ CAN_MANAGE && item.scopes.length > 1 && (
									<span className="lwtv-analytics__item-scopes">
										{ item.scopes.map( ( s ) => (
											<Button
												key={ s.scope }
												variant="tertiary"
												size="small"
												icon="no-alt"
												iconPosition="right"
												disabled={ busy }
												accessibleWhenDisabled
												onClick={ () =>
													onDismiss( item.term, [
														s.scope,
													] )
												}
												label={ sprintf(
													/* translators: 1: search term, 2: scope. */
													__(
														'Dismiss “%1$s” in %2$s',
														'lwtv-underscores'
													),
													item.term,
													scopeLabel( s.scope )
												) }
												showTooltip={ false }
											>
												{ scopeLabel( s.scope ) }
											</Button>
										) ) }
									</span>
								) }
							</div>
							<span className="lwtv-analytics__item-count">
								{ sprintf(
									/* translators: %s: number of searches. */
									_n(
										'%s search',
										'%s searches',
										item.searches,
										'lwtv-underscores'
									),
									num( item.searches )
								) }
							</span>
							<div className="lwtv-analytics__item-actions">
								{ 'elsewhere' === item.group && SHOWS_URL && (
									<NewTabLink
										className="button button-primary"
										href={ showsUrl( item.term ) }
									>
										{ __(
											'Search shows',
											'lwtv-underscores'
										) }
									</NewTabLink>
								) }
								{ 'never' === item.group && RULES_URL && (
									<NewTabLink
										className="button button-primary"
										href={ rulesUrl( item.term ) }
									>
										{ __(
											'Add synonym',
											'lwtv-underscores'
										) }
									</NewTabLink>
								) }
								{ 'never' === item.group && SHOWS_URL && (
									<NewTabLink
										className="button"
										href={ showsUrl( item.term ) }
									>
										{ __(
											'Search shows',
											'lwtv-underscores'
										) }
									</NewTabLink>
								) }
								{ item.google_url && (
									<NewTabLink
										className="button"
										href={ item.google_url }
									>
										{ __(
											'Search Google',
											'lwtv-underscores'
										) }
									</NewTabLink>
								) }
								{ CAN_MANAGE && HIDDEN !== item.term && (
									<Button
										variant="secondary"
										aria-expanded={ aliasFor === item.key }
										onClick={ () =>
											setAliasFor(
												aliasFor === item.key
													? null
													: item.key
											)
										}
										aria-label={ sprintf(
											/* translators: %s: search term. */
											__(
												'Add “%s” as an alias',
												'lwtv-underscores'
											),
											item.term
										) }
										__next40pxDefaultSize
									>
										{ __(
											'Add as alias…',
											'lwtv-underscores'
										) }
									</Button>
								) }
								{ CAN_MANAGE && (
									<Button
										variant="secondary"
										disabled={ busy }
										accessibleWhenDisabled
										onClick={ () =>
											onDismiss(
												item.term,
												item.scopes.map(
													( s ) => s.scope
												)
											)
										}
										aria-label={ sprintf(
											/* translators: %s: search term. */
											__(
												'Dismiss “%s”',
												'lwtv-underscores'
											),
											item.term
										) }
										__next40pxDefaultSize
									>
										{ __( 'Dismiss', 'lwtv-underscores' ) }
									</Button>
								) }
							</div>
							{ CAN_MANAGE && aliasFor === item.key && (
								<AliasForm
									term={ item.term }
									onSaved={ ( result ) =>
										aliasSaved( item, result )
									}
									onCancel={ () => setAliasFor( null ) }
								/>
							) }
						</li>
					) ) }
				</ul>
			) : (
				<p className="lwtv-analytics__group-empty">
					{ __( 'Nothing to review here.', 'lwtv-underscores' ) }
				</p>
			) }

			<div className="lwtv-analytics__worklist-foot">
				<span>
					{ __(
						'A dismissed search comes back if it fails again more than 30 days later.',
						'lwtv-underscores'
					) }
				</span>
				{ items.length > shown && (
					<Button
						variant="secondary"
						onClick={ () => setShown( shown + PAGE ) }
						__next40pxDefaultSize
					>
						{ __( 'Show more', 'lwtv-underscores' ) }
					</Button>
				) }
			</div>
		</section>
	);
}
