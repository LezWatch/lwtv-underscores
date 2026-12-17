/**
 * Add as alias… (#880): a worklist row's inline form that adds the search
 * to a term's Other Names. One GET brings every taxonomy and term (posts or
 * not) with the warnings; the server checks everything again on save.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, SelectControl, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { ALIAS } from './config';

/**
 * Why the search can't be an alias, in words.
 *
 * @param {string} problem Problem code from the server.
 * @return {string} Text.
 */
function problemText( problem ) {
	switch ( problem ) {
		case 'hidden':
			return __(
				'This search is a hidden name, so it can never be an alias.',
				'lwtv-underscores'
			);
		case 'separator':
			return __(
				'An alias can’t contain a comma or a line break: Other Names would split it in two.',
				'lwtv-underscores'
			);
		case 'short':
			return __(
				'This search is too short to be an alias.',
				'lwtv-underscores'
			);
		case 'unchecked':
			return __(
				'Could not check this search against hidden names. Try again later.',
				'lwtv-underscores'
			);
		default:
			return __( 'There is no search to add.', 'lwtv-underscores' );
	}
}

/**
 * A match the search already has, in words.
 *
 * @param {Object} conflict {taxonomy, term_id, name, kind}.
 * @param {Object} labels   Taxonomy => label.
 * @return {string} Text.
 */
function conflictText( conflict, labels ) {
	const where = sprintf(
		/* translators: 1: term name, 2: taxonomy, e.g. "Lesbian (Sexuality (characters))". */
		__( '%1$s (%2$s)', 'lwtv-underscores' ),
		conflict.name,
		labels[ conflict.taxonomy ] || conflict.taxonomy
	);
	switch ( conflict.kind ) {
		case 'name':
			return sprintf(
				/* translators: %s: term and taxonomy. */
				__( 'Already the name of %s.', 'lwtv-underscores' ),
				where
			);
		case 'slug':
			return sprintf(
				/* translators: %s: term and taxonomy. */
				__( 'Already the slug of %s.', 'lwtv-underscores' ),
				where
			);
		default:
			return sprintf(
				/* translators: %s: term and taxonomy. */
				__( 'Already an alias on %s.', 'lwtv-underscores' ),
				where
			);
	}
}

/**
 * The quoted, comma-joined list of some phrases.
 *
 * @param {string[]} phrases Phrases.
 * @return {string} Text.
 */
function quoted( phrases ) {
	return phrases
		.map( ( p ) =>
			/* translators: %s: a search phrase. */
			sprintf( __( '“%s”', 'lwtv-underscores' ), p )
		)
		.join( ', ' );
}

/**
 * @param {Object}                  props          Props.
 * @param {string}                  props.term     The search.
 * @param {(added: Object) => void} props.onSaved  Called with the POST answer.
 * @param {() => void}              props.onCancel Close the form.
 * @return {Element} Form.
 */
export default function AliasForm( { term, onSaved, onCancel } ) {
	const [ form, setForm ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ taxonomy, setTaxonomy ] = useState( '' );
	const [ termId, setTermId ] = useState( '' );
	const [ saving, setSaving ] = useState( false );

	useEffect( () => {
		apiFetch( {
			path: `/${ ALIAS }?term=${ encodeURIComponent( term ) }`,
		} )
			.then( setForm )
			.catch( ( e ) =>
				setError(
					e?.message ||
						__( 'Could not load the terms.', 'lwtv-underscores' )
				)
			);
	}, [ term ] );

	const titleId = `lwtv-alias-${ term.replace( /[^a-z0-9]+/gi, '-' ) }`;

	if ( ! form ) {
		return (
			<div className="lwtv-analytics__alias">
				{ error ? (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) : (
					<Spinner />
				) }
				<Button variant="tertiary" onClick={ onCancel }>
					{ __( 'Cancel', 'lwtv-underscores' ) }
				</Button>
			</div>
		);
	}

	if ( form.problem ) {
		return (
			<div className="lwtv-analytics__alias">
				<p>{ problemText( form.problem ) }</p>
				<Button variant="tertiary" onClick={ onCancel }>
					{ __( 'Close', 'lwtv-underscores' ) }
				</Button>
			</div>
		);
	}

	const groups = form.groups || [];
	const labels = Object.fromEntries(
		groups.map( ( g ) => [ g.taxonomy, g.label ] )
	);
	const group = groups.find( ( g ) => g.taxonomy === taxonomy );
	const chosen = group?.terms.find( ( t ) => String( t.id ) === termId );
	const conflicts = form.conflicts || [];
	const onThis = conflicts.find(
		( c ) => c.taxonomy === taxonomy && String( c.term_id ) === termId
	);
	const elsewhere = conflicts.filter( ( c ) => c !== onThis );
	const already = 'alias' === onThis?.kind;

	const warnings = elsewhere.map( ( c ) => conflictText( c, labels ) );
	if ( onThis && ! already ) {
		warnings.push(
			'name' === onThis.kind
				? __(
						'Search already finds this term by its name.',
						'lwtv-underscores'
					)
				: __(
						'Search already finds this term by its slug.',
						'lwtv-underscores'
					)
		);
	}
	if ( group?.leading?.length ) {
		warnings.push(
			sprintf(
				/* translators: %s: leading words of the search, quoted. */
				__(
					'On its own, %s will find this term too, because search matches the leading words of a phrase.',
					'lwtv-underscores'
				),
				quoted( group.leading )
			)
		);
	}
	if ( group?.phrased?.length ) {
		warnings.push(
			sprintf(
				/* translators: %s: example phrases, quoted. */
				__(
					'This taxonomy matches only in phrases: the alias works as %s, not on its own.',
					'lwtv-underscores'
				),
				quoted( group.phrased.slice( 0, 2 ) )
			)
		);
	}
	if ( chosen && ! chosen.count ) {
		warnings.push(
			__(
				'This term has no posts yet, so search won’t show it until it does.',
				'lwtv-underscores'
			)
		);
	}

	const save = () => {
		setSaving( true );
		setError( '' );
		apiFetch( {
			path: `/${ ALIAS }`,
			method: 'POST',
			data: { term, taxonomy, term_id: Number( termId ) },
		} )
			.then( ( added ) => onSaved( added ) )
			.catch( ( e ) => {
				setError(
					e?.message ||
						__( 'Could not add the alias.', 'lwtv-underscores' )
				);
				setSaving( false );
			} );
	};

	return (
		<div
			className="lwtv-analytics__alias"
			role="group"
			aria-labelledby={ titleId }
		>
			<p id={ titleId } className="lwtv-analytics__alias-title">
				{ sprintf(
					/* translators: %s: search term. */
					__( 'Add “%s” as an alias', 'lwtv-underscores' ),
					form.term
				) }
			</p>
			<p className="lwtv-analytics__alias-rule">
				{ __(
					'Aliases are public: anyone can read them in the site’s search-terms API. Outdated words and other languages are welcome; slurs never are.',
					'lwtv-underscores'
				) }
			</p>
			<div className="lwtv-analytics__alias-fields">
				<SelectControl
					label={ __( 'Taxonomy', 'lwtv-underscores' ) }
					value={ taxonomy }
					options={ [
						{
							value: '',
							label: __( 'Choose…', 'lwtv-underscores' ),
						},
						...groups.map( ( g ) => ( {
							value: g.taxonomy,
							label: g.label,
						} ) ),
					] }
					onChange={ ( value ) => {
						setTaxonomy( value );
						setTermId( '' );
					} }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
				<SelectControl
					label={ __( 'Term', 'lwtv-underscores' ) }
					value={ termId }
					disabled={ ! group }
					options={ [
						{
							value: '',
							label: __( 'Choose…', 'lwtv-underscores' ),
						},
						...( group?.terms || [] ).map( ( t ) => ( {
							value: String( t.id ),
							label: t.count
								? t.name
								: sprintf(
										/* translators: %s: term name. */
										__(
											'%s (no posts yet)',
											'lwtv-underscores'
										),
										t.name
									),
						} ) ),
					] }
					onChange={ setTermId }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</div>

			{ already && (
				<p className="lwtv-analytics__alias-block">
					{ __(
						'This term already has this alias.',
						'lwtv-underscores'
					) }
				</p>
			) }
			{ warnings.length > 0 && (
				<ul className="lwtv-analytics__alias-warnings">
					{ warnings.map( ( w ) => (
						<li key={ w }>{ w }</li>
					) ) }
				</ul>
			) }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			<div className="lwtv-analytics__alias-buttons">
				<Button
					variant="primary"
					onClick={ save }
					isBusy={ saving }
					disabled={ ! chosen || already || saving }
					accessibleWhenDisabled
					__next40pxDefaultSize
				>
					{ __( 'Save', 'lwtv-underscores' ) }
				</Button>
				<Button
					variant="tertiary"
					onClick={ onCancel }
					__next40pxDefaultSize
				>
					{ __( 'Cancel', 'lwtv-underscores' ) }
				</Button>
			</div>
		</div>
	);
}
