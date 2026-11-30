/**
 * Export the saved list as JSON, and import one through the same save.
 */
import { Button, Modal, Notice } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { REPROCESS } from './Dictionary';
import { parseImport } from './rules';

export default function ImportExport( { exportFile, busy, onImport } ) {
	const input = useRef();
	const [ pending, setPending ] = useState( null );
	const [ problem, setProblem ] = useState( '' );

	const exportList = () => {
		const date = new Date().toISOString().slice( 0, 10 );
		const blob = new Blob( [ JSON.stringify( exportFile, null, '\t' ) ], {
			type: 'application/json',
		} );
		const url = URL.createObjectURL( blob );
		const a = document.createElement( 'a' );
		a.href = url;
		a.download = `lwtv-search-rules-${ window.location.hostname }-${ date }.json`;
		document.body.appendChild( a );
		a.click();
		a.remove();
		URL.revokeObjectURL( url );
	};

	const readFile = ( event ) => {
		const file = event.target.files?.[ 0 ];
		event.target.value = '';
		setProblem( '' );
		if ( ! file ) {
			return;
		}
		file.text().then( ( text ) => {
			const parsed = parseImport( text );
			if ( ! parsed ) {
				setProblem(
					__(
						"That file isn't a search rules export, so nothing was imported.",
						'lwtv-underscores'
					)
				);
				return;
			}
			setPending( parsed );
		} );
	};

	return (
		<div className="lwtv-rules__import-export">
			<h3>{ __( 'Export and import', 'lwtv-underscores' ) }</h3>
			<div className="lwtv-rules__file">
				<Button variant="secondary" onClick={ exportList }>
					{ __( 'Export', 'lwtv-underscores' ) }
				</Button>
				<Button
					variant="secondary"
					onClick={ () => input.current?.click() }
					disabled={ busy }
					accessibleWhenDisabled
				>
					{ __( 'Import…', 'lwtv-underscores' ) }
				</Button>
				{ /* The real picker, opened by the button above. */ }
				<input
					ref={ input }
					type="file"
					accept="application/json,.json"
					onChange={ readFile }
					className="screen-reader-text"
					tabIndex={ -1 }
					aria-hidden="true"
				/>
			</div>
			<p className="lwtv-rules__hint">
				{ __(
					'Export downloads the saved synonyms and dictionary as JSON. Import replaces them with a file’s, after you confirm.',
					'lwtv-underscores'
				) }
			</p>
			{ problem && (
				<Notice status="error" onRemove={ () => setProblem( '' ) }>
					{ problem }
				</Notice>
			) }
			{ pending && (
				<Modal
					title={ __( 'Import search rules?', 'lwtv-underscores' ) }
					onRequestClose={ () => setPending( null ) }
				>
					<p>
						{ sprintf(
							/* translators: 1: groups summary, 2: one-way summary. */
							__(
								'%1$s, %2$s. This replaces the current list.',
								'lwtv-underscores'
							),
							sprintf(
								/* translators: %d: number of groups. */
								_n(
									'%d group',
									'%d groups',
									pending.synonyms.two_way.length,
									'lwtv-underscores'
								),
								pending.synonyms.two_way.length
							),
							sprintf(
								/* translators: %d: number of one-way entries. */
								_n(
									'%d one-way',
									'%d one-way',
									pending.synonyms.one_way.length,
									'lwtv-underscores'
								),
								pending.synonyms.one_way.length
							)
						) }
					</p>
					<p>
						{ null === pending.dictionary
							? __(
									'No dictionary in this file; the current dictionary is kept.',
									'lwtv-underscores'
								)
							: sprintf(
									/* translators: %d: number of dictionary terms. */
									_n(
										'%d dictionary term. This replaces the current dictionary.',
										'%d dictionary terms. This replaces the current dictionary.',
										pending.dictionary.length,
										'lwtv-underscores'
									),
									pending.dictionary.length
								) }
					</p>
					{ null !== pending.dictionary && <p>{ REPROCESS }</p> }
					<div className="lwtv-rules__modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setPending( null ) }
						>
							{ __( 'Cancel', 'lwtv-underscores' ) }
						</Button>
						<Button
							variant="primary"
							onClick={ () => {
								const parsed = pending;
								setPending( null );
								onImport( parsed );
							} }
						>
							{ __( 'Replace and save', 'lwtv-underscores' ) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
