/**
 * A list put in order with real buttons: Move up and Move down on each row,
 * plus, optionally, Remove or an on/off switch. No drag-and-drop.
 *
 * Rows that are switched off sit after the rows that are on, greyed, with no
 * move buttons; the caller keeps them there. Focus follows the row a button
 * acted on (to its new place, or to a neighbour when it's removed), and every
 * move is announced with the new position.
 *
 * The move buttons use aria-disabled rather than disabled at the ends of the
 * list, so focus stays on a button that has just moved its row to the top or
 * bottom.
 */
import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * @typedef {Object} OrderedItem
 * @property {string}  key   Unique key (a field name or a rule).
 * @property {string}  name  The row's name in words, for button labels.
 * @property {Element} label What the row shows (defaults to name).
 * @property {string}  note  Optional note under the name.
 * @property {boolean} on    With a switch: whether it's on.
 */

/**
 * @param {Object}                                                      props             Props.
 * @param {string}                                                      props.id          Id prefix.
 * @param {string}                                                      props.labelledBy  Id of the list's heading.
 * @param {string}                                                      props.describedBy Ids of help and errors.
 * @param {OrderedItem[]}                                               props.items       Rows, in order.
 * @param {boolean}                                                     props.disabled    Disabled.
 * @param {(from: number, to: number) => void}                          props.onMove      Move a row.
 * @param {(index: number) => void}                                     props.onRemove    Optional: remove a row.
 * @param {(index: number, on: boolean) => void}                        props.onToggle    Optional: switch a row on or off.
 * @param {(item: OrderedItem) => string}                               props.toggleLabel With onToggle: the switch's label.
 * @param {(message: string) => void}                                   props.say         Announce.
 * @param {{current: ?HTMLElement}}                                     props.emptyFocus  Where focus goes when the last row is removed.
 * @param {{current: ?{focus: (key: string, control: string) => void}}} props.api         Gets focus( key, control ), for the caller.
 * @return {Element} List.
 */
export default function OrderedList( {
	id,
	labelledBy,
	describedBy,
	items,
	disabled,
	onMove,
	onRemove,
	onToggle,
	toggleLabel,
	say,
	emptyFocus,
	api,
} ) {
	const refs = useRef( {} );
	// Which control to focus once the list has re-rendered.
	const pending = useRef( null );

	useEffect( () => {
		if ( ! pending.current ) {
			return;
		}
		const { key, control } = pending.current;
		const el = refs.current[ `${ key }|${ control }` ];
		if ( el ) {
			pending.current = null;
			el.focus();
		}
	} );

	if ( api ) {
		api.current = {
			focus: ( key, control ) => {
				pending.current = { key, control };
			},
		};
	}

	const ref = ( key, control ) => ( el ) => {
		refs.current[ `${ key }|${ control }` ] = el;
	};

	// Switched-off rows can't be moved, so positions count the rows that are on.
	const movable = items.filter( ( item ) => false !== item.on ).length;

	const move = ( index, by, control ) => {
		const to = index + by;
		if ( disabled || to < 0 || to >= movable ) {
			return;
		}
		pending.current = { key: items[ index ].key, control };
		onMove( index, to );
		say(
			sprintf(
				/* translators: 1: item name, 2: new position, 3: number of positions. */
				__(
					'%1$s moved to position %2$d of %3$d.',
					'lwtv-underscores'
				),
				items[ index ].name,
				to + 1,
				movable
			)
		);
	};

	const remove = ( index ) => {
		if ( disabled ) {
			return;
		}
		const next = items[ index + 1 ] || items[ index - 1 ];
		pending.current = next ? { key: next.key, control: 'remove' } : null;
		onRemove( index );
		say(
			sprintf(
				/* translators: %s: item name. */
				__( 'Removed %s.', 'lwtv-underscores' ),
				items[ index ].name
			)
		);
		if ( ! next ) {
			emptyFocus?.current?.focus();
		}
	};

	const toggle = ( index, on ) => {
		pending.current = { key: items[ index ].key, control: 'toggle' };
		onToggle( index, on );
		say(
			on
				? sprintf(
						/* translators: 1: item name, 2: its position. */
						__(
							'%1$s switched on, at position %2$d.',
							'lwtv-underscores'
						),
						items[ index ].name,
						movable + 1
					)
				: sprintf(
						/* translators: %s: item name. */
						__( '%s switched off.', 'lwtv-underscores' ),
						items[ index ].name
					)
		);
	};

	return (
		<ol
			className="lwtv-settings__ordered"
			aria-labelledby={ labelledBy }
			aria-describedby={ describedBy || undefined }
		>
			{ items.map( ( item, index ) => {
				const off = false === item.on;
				const first = 0 === index;
				const last = index === movable - 1;
				return (
					<li
						key={ item.key }
						className={ `lwtv-settings__ordered-row${
							off ? ' is-off' : ''
						}` }
					>
						{ onToggle && (
							<input
								ref={ ref( item.key, 'toggle' ) }
								id={ `${ id }-toggle-${ item.key }` }
								type="checkbox"
								role="switch"
								className="lwtv-settings__ordered-switch"
								checked={ ! off }
								disabled={ disabled }
								onChange={ ( e ) =>
									toggle( index, e.target.checked )
								}
								aria-label={ toggleLabel( item ) }
							/>
						) }
						<span className="lwtv-settings__ordered-text">
							{ ! off && (
								<span
									className="lwtv-settings__ordered-pos"
									aria-hidden="true"
								>
									{ index + 1 }
								</span>
							) }
							<span>
								<span className="lwtv-settings__ordered-name">
									{ item.label || item.name }
								</span>
								{ item.note && (
									<span className="lwtv-settings__ordered-note">
										{ item.note }
									</span>
								) }
							</span>
						</span>
						<span className="lwtv-settings__ordered-buttons">
							{ ! off && (
								<>
									<MoveButton
										buttonRef={ ref( item.key, 'up' ) }
										label={ sprintf(
											/* translators: %s: item name. */
											__(
												'Move %s up',
												'lwtv-underscores'
											),
											item.name
										) }
										unavailable={ first }
										disabled={ disabled }
										onClick={ () =>
											move( index, -1, 'up' )
										}
										path="M4 10l4-4 4 4"
									/>
									<MoveButton
										buttonRef={ ref( item.key, 'down' ) }
										label={ sprintf(
											/* translators: %s: item name. */
											__(
												'Move %s down',
												'lwtv-underscores'
											),
											item.name
										) }
										unavailable={ last }
										disabled={ disabled }
										onClick={ () =>
											move( index, 1, 'down' )
										}
										path="M4 6l4 4 4-4"
									/>
								</>
							) }
							{ onRemove && (
								<MoveButton
									buttonRef={ ref( item.key, 'remove' ) }
									label={ sprintf(
										/* translators: %s: item name. */
										__( 'Remove %s', 'lwtv-underscores' ),
										item.name
									) }
									disabled={ disabled }
									onClick={ () => remove( index ) }
									path="M4.5 4.5l7 7M11.5 4.5l-7 7"
									className="is-remove"
								/>
							) }
						</span>
					</li>
				);
			} ) }
		</ol>
	);
}

/**
 * An icon button. "Unavailable" (the top row's Up, the bottom row's Down)
 * stays focusable but does nothing.
 *
 * @param {Object}                     props             Props.
 * @param {(el: ?HTMLElement) => void} props.buttonRef   Ref callback.
 * @param {string}                     props.label       Accessible name.
 * @param {boolean}                    props.unavailable Can't act here.
 * @param {boolean}                    props.disabled    The whole list is disabled.
 * @param {() => void}                 props.onClick     Act.
 * @param {string}                     props.path        Icon path.
 * @param {string}                     props.className   Extra class.
 * @return {Element} Button.
 */
function MoveButton( {
	buttonRef,
	label,
	unavailable,
	disabled,
	onClick,
	path,
	className = '',
} ) {
	return (
		<button
			ref={ buttonRef }
			type="button"
			className={ `lwtv-settings__ordered-button ${ className }` }
			aria-label={ label }
			title={ label }
			aria-disabled={ unavailable ? true : undefined }
			disabled={ disabled }
			onClick={ unavailable ? undefined : onClick }
		>
			<svg
				width="16"
				height="16"
				viewBox="0 0 16 16"
				aria-hidden="true"
				focusable="false"
			>
				<path
					d={ path }
					fill="none"
					stroke="currentColor"
					strokeWidth="1.75"
					strokeLinecap="round"
					strokeLinejoin="round"
				/>
			</svg>
		</button>
	);
}
