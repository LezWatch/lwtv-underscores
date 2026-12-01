/**
 * Ranking & fields: one setting's section (heading, notices, its own Reset to
 * default, its error), and the checkbox list the filterable and sortable
 * sections share.
 */
import { Button, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { itemText, same } from './ranking';

/**
 * @param {Object}                 props            Props.
 * @param {string}                 props.id         Id prefix for this setting.
 * @param {string}                 props.settingKey Setting key.
 * @param {string}                 props.title      Heading.
 * @param {Object}                 props.row        The index row.
 * @param {string[]}               props.value      The draft's value.
 * @param {string}                 props.error      Error to show, or ''.
 * @param {boolean}                props.locked     A save or job is running.
 * @param {(key: string) => void}  props.onReset    Draft back to the default.
 * @param {(key: string) => void}  props.onKeep     Keep mine (stale).
 * @param {(key: string) => void}  props.onClear    Clear an invalid saved value.
 * @param {(el: ?Element) => void} props.headingRef Ref for the heading.
 * @param {Element}                props.children   The controls.
 * @return {Element} Section.
 */
export default function RankingSection( {
	id,
	settingKey,
	title,
	row,
	value,
	error,
	locked,
	onReset,
	onKeep,
	onClear,
	headingRef,
	children,
} ) {
	const [ showDiff, setShowDiff ] = useState( false );
	const defaults = row.defaults[ settingKey ] || [];
	const isStale = row.stale.includes( settingKey );
	const isInvalid = row.invalid.includes( settingKey );
	const atDefault = same( settingKey, value, defaults );
	const ordered = [ 'searchableAttributes', 'rankingRules' ].includes(
		settingKey
	);
	const List = ordered ? 'ol' : 'ul';

	const list = ( items ) =>
		items.length ? (
			<List>
				{ items.map( ( item ) => (
					<li key={ item }>{ itemText( settingKey, item ) }</li>
				) ) }
			</List>
		) : (
			<p>{ __( '(none)', 'lwtv-underscores' ) }</p>
		);

	return (
		<div
			className={ `lwtv-settings__typo-section${
				error ? ' has-error' : ''
			}` }
		>
			<div className="lwtv-settings__ranking-head">
				<h3 ref={ headingRef } tabIndex={ -1 } id={ `${ id }-heading` }>
					{ title }
				</h3>
				{ ! atDefault && (
					<Button
						variant="link"
						onClick={ () => onReset( settingKey ) }
						disabled={ locked }
						accessibleWhenDisabled
						aria-label={ sprintf(
							/* translators: %s: section title. */
							__( 'Reset to default: %s', 'lwtv-underscores' ),
							title
						) }
					>
						{ __( 'Reset to default', 'lwtv-underscores' ) }
					</Button>
				) }
			</div>
			<div className="lwtv-settings__typo-content">
				{ isInvalid && (
					<Notice
						status="warning"
						isDismissible={ false }
						actions={ [
							{
								label: __(
									'Clear the saved value',
									'lwtv-underscores'
								),
								onClick: () => onClear( settingKey ),
								variant: 'secondary',
								disabled: locked,
							},
						] }
					>
						{ __(
							'Your saved value no longer fits this index and isn’t being used; it’s back to the default.',
							'lwtv-underscores'
						) }
					</Notice>
				) }
				{ isStale && ! isInvalid && (
					<Notice
						status="info"
						isDismissible={ false }
						actions={ [
							{
								label: showDiff
									? __(
											'Hide the new default',
											'lwtv-underscores'
										)
									: __(
											'Show the new default',
											'lwtv-underscores'
										),
								onClick: () => setShowDiff( ( s ) => ! s ),
								variant: 'secondary',
							},
							{
								label: __(
									'Reset to default',
									'lwtv-underscores'
								),
								onClick: () => onReset( settingKey ),
								variant: 'secondary',
								disabled: locked,
							},
							{
								label: __( 'Keep mine', 'lwtv-underscores' ),
								onClick: () => onKeep( settingKey ),
								variant: 'secondary',
								disabled: locked,
							},
						] }
					>
						{ __(
							'The default changed since this was customised. Your value is still the one in use.',
							'lwtv-underscores'
						) }
					</Notice>
				) }
				{ isStale && ! isInvalid && showDiff && (
					<div
						className="lwtv-settings__diff"
						id={ `${ id }-diff` }
						role="group"
						aria-label={ sprintf(
							/* translators: %s: section title. */
							__(
								'%s: yours and the new default',
								'lwtv-underscores'
							),
							title
						) }
					>
						<div>
							<h4>{ __( 'Yours', 'lwtv-underscores' ) }</h4>
							{ list( row.settings[ settingKey ] || [] ) }
						</div>
						<div>
							<h4>{ __( 'New default', 'lwtv-underscores' ) }</h4>
							{ list( defaults ) }
						</div>
					</div>
				) }
				{ children }
				{ error && (
					<p className="lwtv-settings__error" id={ `${ id }-error` }>
						{ error }
					</p>
				) }
			</div>
		</div>
	);
}

/**
 * Checkboxes for a set of fields (filterable or sortable).
 *
 * @param {Object}                                   props              Props.
 * @param {string}                                   props.id           Id prefix.
 * @param {string}                                   props.legend       Legend.
 * @param {string[]}                                 props.fields       Fields to offer, in order.
 * @param {string[]}                                 props.value        Ticked fields.
 * @param {string[]}                                 props.required     Always ticked, can't be changed.
 * @param {string}                                   props.requiredNote Note beside a required field.
 * @param {boolean}                                  props.disabled     Disabled.
 * @param {string}                                   props.describedBy  Ids of help and errors.
 * @param {(name: string, checked: boolean) => void} props.onChange     Tick or untick.
 * @return {Element} Fieldset.
 */
export function FieldChecks( {
	id,
	legend,
	fields,
	value,
	required = [],
	requiredNote,
	disabled,
	describedBy,
	onChange,
} ) {
	return (
		<fieldset aria-describedby={ describedBy || undefined }>
			<legend>{ legend }</legend>
			<div className="lwtv-settings__typo-fields">
				{ fields.map( ( name ) => {
					const isRequired = required.includes( name );
					const noteId = `${ id }-${ name }-note`;
					return (
						<label key={ name } htmlFor={ `${ id }-${ name }` }>
							<input
								id={ `${ id }-${ name }` }
								type="checkbox"
								checked={ isRequired || value.includes( name ) }
								disabled={ disabled || isRequired }
								aria-describedby={
									isRequired ? noteId : undefined
								}
								onChange={ ( e ) =>
									onChange( name, e.target.checked )
								}
							/>
							<span>
								<code>{ name }</code>
								{ isRequired && (
									<span
										className="lwtv-settings__field-note"
										id={ noteId }
									>
										{ requiredNote }
									</span>
								) }
							</span>
						</label>
					);
				} ) }
			</div>
		</fieldset>
	);
}
