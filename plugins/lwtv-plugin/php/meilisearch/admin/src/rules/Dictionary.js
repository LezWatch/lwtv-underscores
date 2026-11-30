/**
 * The dictionary: terms Meilisearch keeps whole even though they contain
 * spaces or punctuation. Saved on its own, after a confirm, because every
 * change makes Meilisearch reprocess every index.
 *
 * Design: docs/superpowers/specs/2026-11-30-meilisearch-tasks-dictionary-design.md
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Modal,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import WordChips from '../settings/WordChips';
import Messages from './Messages';
import Status from './Status';

// Same limits as Build\Dictionary.
export const MAX_TERMS = 100;
export const MAX_LENGTH = 64;

// What saving the dictionary costs, in the same words as Ranking & fields.
export const REPROCESS = __(
	'Saving makes Meilisearch reprocess every index. Search keeps working, but changes take a few minutes to show.',
	'lwtv-underscores'
);

// What the dictionary is for. "9-1-1" is a show title typed with hyphens,
// not a number range, so the en-dash rule doesn't apply.
// eslint-disable-next-line @wordpress/i18n-hyphenated-range
const HELP = __(
	'Terms Meilisearch should keep whole even though they contain spaces or punctuation, like “9-1-1” or “sci-fi”. To make a ship name find its characters, add a synonym group instead.',
	'lwtv-underscores'
);

/**
 * @param {Object}                    props          Props.
 * @param {string[]}                  props.terms    The terms being edited.
 * @param {boolean}                   props.dirty    Whether they differ from the saved terms.
 * @param {Array}                     props.errors   Errors from the last save ({ row, message }).
 * @param {Array}                     props.warnings Warnings for the terms ({ row, message }).
 * @param {boolean}                   props.busy     A request is running.
 * @param {(terms: string[]) => void} props.onChange Gets the whole new list.
 * @param {() => void}                props.onSave   Save and apply.
 * @param {(text: string) => void}    props.say      Announce to screen readers.
 * @param {Object}                    props.status   Props for this card's Status line (applied, labels, timedOut, onApplyAgain).
 * @return {Element} Section.
 */
export default function Dictionary( {
	terms,
	dirty,
	errors,
	warnings,
	busy,
	onChange,
	onSave,
	say,
	status,
} ) {
	const [ confirming, setConfirming ] = useState( false );

	// Clean what WordChips reports, and say what was turned away.
	const change = ( next ) => {
		const kept = [];
		const seen = new Set();
		for ( const raw of next ) {
			const term = raw.replace( /\s+/g, ' ' ).trim();
			const key = term.toLowerCase();
			if ( ! term ) {
				continue;
			}
			// The saved list has no duplicates, so a repeat is a new entry.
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
			if ( term.length > MAX_LENGTH ) {
				say(
					sprintf(
						/* translators: %d: most characters in a term. */
						__(
							'Not added: terms can be %d characters at most.',
							'lwtv-underscores'
						),
						MAX_LENGTH
					)
				);
				continue;
			}
			if ( kept.length >= MAX_TERMS ) {
				say(
					sprintf(
						/* translators: %d: most terms. */
						__(
							'Not added: the dictionary holds %d terms.',
							'lwtv-underscores'
						),
						MAX_TERMS
					)
				);
				break;
			}
			seen.add( key );
			kept.push( term );
		}
		onChange( kept );
	};

	// Server messages name a row in the saved list; show them by term.
	const named = ( list ) =>
		list.map( ( m ) => ( {
			...m,
			message:
				m.row >= 0 && terms[ m.row ]
					? sprintf(
							/* translators: 1: a term, 2: what's wrong with it. */
							__( '“%1$s”: %2$s', 'lwtv-underscores' ),
							terms[ m.row ],
							m.message
						)
					: m.message,
		} ) );

	const hasMessages = errors.length > 0 || warnings.length > 0;

	return (
		<Card className="lwtv-rules__section lwtv-rules__dictionary">
			<CardHeader className="lwtv-rules__section-header">
				<p id="lwtv-rules-dictionary-help">{ HELP }</p>
			</CardHeader>
			<CardBody>
				<WordChips
					id="lwtv-rules-dictionary"
					label={ __( 'Dictionary terms', 'lwtv-underscores' ) }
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
								__( 'Removed “%s”.', 'lwtv-underscores' ),
								term
							)
						)
					}
					disabled={ busy }
					full={ terms.length >= MAX_TERMS }
					describedBy={ `lwtv-rules-dictionary-help${
						hasMessages ? ' lwtv-rules-dictionary-messages' : ''
					}` }
				/>
				<div id="lwtv-rules-dictionary-messages">
					<Messages
						errors={ named( errors ) }
						warnings={ named( warnings ) }
					/>
				</div>
				<div className="lwtv-rules__save">
					<Button
						variant="secondary"
						onClick={ () => setConfirming( true ) }
						disabled={ busy || ! dirty }
						accessibleWhenDisabled
					>
						{ __( 'Save dictionary', 'lwtv-underscores' ) }
					</Button>
					{ dirty && (
						<span className="lwtv-rules__dirty">
							{ __(
								'Unsaved dictionary changes',
								'lwtv-underscores'
							) }
						</span>
					) }
					<Status
						{ ...status }
						busy={ busy }
						id="lwtv-rules-dictionary-status"
					/>
				</div>
			</CardBody>
			{ confirming && (
				<Modal
					title={ __( 'Save the dictionary?', 'lwtv-underscores' ) }
					onRequestClose={ () => setConfirming( false ) }
				>
					<p>{ REPROCESS }</p>
					<div className="lwtv-rules__modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setConfirming( false ) }
						>
							{ __( 'Cancel', 'lwtv-underscores' ) }
						</Button>
						<Button
							variant="primary"
							onClick={ () => {
								setConfirming( false );
								onSave();
							} }
						>
							{ __( 'Save and apply', 'lwtv-underscores' ) }
						</Button>
					</div>
				</Modal>
			) }
		</Card>
	);
}
