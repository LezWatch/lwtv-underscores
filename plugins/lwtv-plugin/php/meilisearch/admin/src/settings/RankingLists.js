/**
 * Ranking & fields: the two ordered settings.
 *
 * - SearchableList: every field, the searched ones first in their order, each
 *   with an on/off switch. A field switched off stays listed, greyed, so it
 *   can be switched back on.
 * - RulesList: the ranking rules with move and remove, then a row to add a
 *   tie-breaker (a public field, highest or lowest first) and, when any are
 *   missing, a row to put back a built-in rule.
 * - StopWordsField: the stop words as chips, cleaned and limited as typed.
 */
import { Button } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import OrderedList from './OrderedList';
import WordChips from './WordChips';
import { cleanWords, isTieBreaker, ruleLabel } from './ranking';

/**
 * A list with one item moved.
 *
 * @param {string[]} list List.
 * @param {number}   from Old position.
 * @param {number}   to   New position.
 * @return {string[]} New list.
 */
const moved = ( list, from, to ) => {
	const next = [ ...list ];
	const [ item ] = next.splice( from, 1 );
	next.splice( to, 0, item );
	return next;
};

/**
 * Ids joined for aria-describedby.
 *
 * @param {...string} list Ids, some empty.
 * @return {string} Joined.
 */
const ids = ( ...list ) => list.filter( Boolean ).join( ' ' );

/**
 * @param {Object}                    props               Props.
 * @param {string}                    props.id            Id prefix (also the heading's: `${ id }-heading`).
 * @param {string[]}                  props.value         Searched fields, in order.
 * @param {string[]}                  props.fields        Every field of the index.
 * @param {string[]}                  props.privateFields Fields searched but never shown.
 * @param {boolean}                   props.disabled      Disabled.
 * @param {string}                    props.describedBy   Ids of errors.
 * @param {(message: string) => void} props.say           Announce.
 * @param {(list: string[]) => void}  props.onChange      Gets the new list.
 * @return {Element} List.
 */
export function SearchableList( {
	id,
	value,
	fields,
	privateFields,
	disabled,
	describedBy,
	say,
	onChange,
} ) {
	const items = [
		...value,
		...fields.filter( ( name ) => ! value.includes( name ) ),
	].map( ( name ) => ( {
		key: name,
		name,
		label: <code>{ name }</code>,
		note: privateFields.includes( name )
			? __( 'Searched, never shown', 'lwtv-underscores' )
			: '',
		on: value.includes( name ),
	} ) );

	return (
		<>
			<p className="lwtv-settings__help" id={ `${ id }-help` }>
				{ __(
					'Fields higher up count for more when a search matches. Switch a field off to stop searching it.',
					'lwtv-underscores'
				) }
			</p>
			<OrderedList
				id={ id }
				labelledBy={ `${ id }-heading` }
				describedBy={ ids( `${ id }-help`, describedBy ) }
				items={ items }
				disabled={ disabled }
				onMove={ ( from, to ) => onChange( moved( value, from, to ) ) }
				onToggle={ ( index, on ) => {
					const name = items[ index ].key;
					onChange(
						on
							? [ ...value, name ]
							: value.filter( ( n ) => n !== name )
					);
				} }
				toggleLabel={ ( item ) =>
					sprintf(
						/* translators: %s: field name. */
						__( 'Search %s', 'lwtv-underscores' ),
						item.name
					)
				}
				say={ say }
			/>
		</>
	);
}

/**
 * @param {Object}                    props              Props.
 * @param {string}                    props.id           Id prefix (also the heading's: `${ id }-heading`).
 * @param {string[]}                  props.value        Rules, in order.
 * @param {string[]}                  props.publicFields Fields a tie-breaker can use.
 * @param {string[]}                  props.builtIn      Meilisearch's own rules.
 * @param {boolean}                   props.disabled     Disabled.
 * @param {string}                    props.describedBy  Ids of errors.
 * @param {(message: string) => void} props.say          Announce.
 * @param {(list: string[]) => void}  props.onChange     Gets the new list.
 * @return {Element} List and add rows.
 */
export function RulesList( {
	id,
	value,
	publicFields,
	builtIn,
	disabled,
	describedBy,
	say,
	onChange,
} ) {
	const [ tieField, setTieField ] = useState( '' );
	const [ tieDir, setTieDir ] = useState( 'desc' );
	const [ ruleToAdd, setRuleToAdd ] = useState( '' );
	const api = useRef( null );
	const tieButton = useRef( null );

	const items = value.map( ( rule ) => ( {
		key: rule,
		name: ruleLabel( rule ),
		note: isTieBreaker( rule )
			? __( 'Tie-breaker', 'lwtv-underscores' )
			: '',
	} ) );

	// One tie-breaker per field.
	const tied = value
		.filter( isTieBreaker )
		.map( ( rule ) => rule.split( ':' )[ 0 ] );
	const tieChoices = publicFields.filter(
		( name ) => ! tied.includes( name )
	);
	const tieChosen = tieChoices.includes( tieField )
		? tieField
		: tieChoices[ 0 ] || '';
	const noTies = disabled || ! tieChoices.length;

	const missing = builtIn.filter( ( rule ) => ! value.includes( rule ) );
	const ruleChosen = missing.includes( ruleToAdd )
		? ruleToAdd
		: missing[ 0 ] || '';

	// Added at the end; focus goes to its Move up, ready to move it.
	const add = ( rule ) => {
		if ( disabled || ! rule || value.includes( rule ) ) {
			return;
		}
		onChange( [ ...value, rule ] );
		api.current?.focus( rule, 'up' );
		say(
			sprintf(
				/* translators: 1: rule name, 2: its position, 3: number of rules. */
				__(
					'Added %1$s at position %2$d of %3$d.',
					'lwtv-underscores'
				),
				ruleLabel( rule ),
				value.length + 1,
				value.length + 1
			)
		);
	};

	return (
		<>
			<p className="lwtv-settings__help" id={ `${ id }-help` }>
				{ __(
					'Results are sorted by each rule in turn; a later rule only breaks ties left by the ones above it.',
					'lwtv-underscores'
				) }
			</p>
			<OrderedList
				id={ id }
				labelledBy={ `${ id }-heading` }
				describedBy={ ids( `${ id }-help`, describedBy ) }
				items={ items }
				disabled={ disabled }
				onMove={ ( from, to ) => onChange( moved( value, from, to ) ) }
				onRemove={ ( index ) =>
					onChange( value.filter( ( _r, i ) => i !== index ) )
				}
				say={ say }
				emptyFocus={ tieButton }
				api={ api }
			/>
			<div className="lwtv-settings__ranking-add">
				<label htmlFor={ `${ id }-tie-field` }>
					{ __( 'Add a tie-breaker', 'lwtv-underscores' ) }
				</label>
				<select
					id={ `${ id }-tie-field` }
					value={ tieChosen }
					onChange={ ( e ) => setTieField( e.target.value ) }
					disabled={ noTies }
				>
					{ tieChoices.map( ( name ) => (
						<option key={ name } value={ name }>
							{ name }
						</option>
					) ) }
				</select>
				<select
					value={ tieDir }
					onChange={ ( e ) => setTieDir( e.target.value ) }
					disabled={ noTies }
					aria-label={ __( 'Tie-breaker order', 'lwtv-underscores' ) }
				>
					<option value="desc">
						{ __( 'Highest first', 'lwtv-underscores' ) }
					</option>
					<option value="asc">
						{ __( 'Lowest first', 'lwtv-underscores' ) }
					</option>
				</select>
				<Button
					ref={ tieButton }
					variant="secondary"
					onClick={ () =>
						add( tieChosen ? `${ tieChosen }:${ tieDir }` : '' )
					}
					disabled={ noTies }
					accessibleWhenDisabled
				>
					{ __( 'Add tie-breaker', 'lwtv-underscores' ) }
				</Button>
			</div>
			{ missing.length > 0 && (
				<div className="lwtv-settings__ranking-add">
					<label htmlFor={ `${ id }-builtin` }>
						{ __( 'Add a built-in rule', 'lwtv-underscores' ) }
					</label>
					<select
						id={ `${ id }-builtin` }
						value={ ruleChosen }
						onChange={ ( e ) => setRuleToAdd( e.target.value ) }
						disabled={ disabled }
					>
						{ missing.map( ( rule ) => (
							<option key={ rule } value={ rule }>
								{ ruleLabel( rule ) }
							</option>
						) ) }
					</select>
					<Button
						variant="secondary"
						onClick={ () => add( ruleChosen ) }
						disabled={ disabled }
						accessibleWhenDisabled
					>
						{ __( 'Add rule', 'lwtv-underscores' ) }
					</Button>
				</div>
			) }
		</>
	);
}

/**
 * @param {Object}                    props             Props.
 * @param {string}                    props.id          Id prefix.
 * @param {string[]}                  props.value       Stop words.
 * @param {Object}                    props.limits      words_max and word_max.
 * @param {boolean}                   props.disabled    Disabled.
 * @param {string}                    props.describedBy Ids of errors.
 * @param {string}                    props.problem     What went wrong with the last words typed.
 * @param {(problem: string) => void} props.onProblem   Set or clear that.
 * @param {(message: string) => void} props.say         Announce.
 * @param {(list: string[]) => void}  props.onChange    Gets the new list.
 * @return {Element} Field.
 */
export function StopWordsField( {
	id,
	value,
	limits,
	disabled,
	describedBy,
	problem,
	onProblem,
	say,
	onChange,
} ) {
	// Cleaned the server's way, de-duplicated and limited; then say what happened.
	const setWords = ( list ) => {
		const result = cleanWords( list, value, limits );
		onProblem( result.problem );
		const said = [];
		if ( result.added.length ) {
			said.push(
				sprintf(
					/* translators: %s: words, comma-separated. */
					__( 'Added %s.', 'lwtv-underscores' ),
					result.added.join( ', ' )
				)
			);
		}
		if ( result.problem ) {
			said.push( result.problem );
		}
		if ( said.length ) {
			say( said.join( ' ' ) );
		}
		onChange( result.kept );
	};

	const removed = ( word ) => {
		onProblem( '' );
		say(
			sprintf(
				/* translators: %s: a word. */
				__( 'Removed “%s”.', 'lwtv-underscores' ),
				word
			)
		);
	};

	return (
		<>
			<WordChips
				id={ `${ id }-words` }
				label={ __( 'Words searches ignore', 'lwtv-underscores' ) }
				placeholder={ __(
					'Type a word, then press Enter or a comma',
					'lwtv-underscores'
				) }
				words={ value }
				onChange={ setWords }
				onRemoved={ removed }
				disabled={ disabled }
				full={ value.length >= limits.words_max }
				describedBy={ ids(
					`${ id }-help`,
					problem ? `${ id }-problem` : '',
					describedBy
				) }
			/>
			<div className="lwtv-settings__typo-words-foot">
				<p className="lwtv-settings__help" id={ `${ id }-help` }>
					{ sprintf(
						/* translators: %d: longest word in characters. */
						__(
							'Common words that would match almost everything. Each word up to %d characters.',
							'lwtv-underscores'
						),
						limits.word_max
					) }
				</p>
				<p className="lwtv-settings__help lwtv-settings__num">
					{ sprintf(
						/* translators: 1: words added, 2: most words. */
						__( '%1$d of %2$d', 'lwtv-underscores' ),
						value.length,
						limits.words_max
					) }
				</p>
			</div>
			{ problem && (
				<p className="lwtv-settings__error" id={ `${ id }-problem` }>
					{ problem }
				</p>
			) }
		</>
	);
}
