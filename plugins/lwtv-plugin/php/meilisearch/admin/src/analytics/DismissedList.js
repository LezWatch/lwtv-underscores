/**
 * The dismissed term scopes, newest first, each with an Undo (admins only;
 * editors see the list without it).
 */
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { CAN_MANAGE, DISMISSALS } from './config';
import { scopeLabel } from './format';

/**
 * @param {Object}                                         props         Props.
 * @param {(term: string, scope: string) => Promise<void>} props.onUndo  Undo one dismissal; reloads the screen.
 * @param {() => void}                                     props.onClose Close the list.
 * @return {Element} Section.
 */
export default function DismissedList( { onUndo, onClose } ) {
	const [ rows, setRows ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );

	const load = useCallback(
		() =>
			apiFetch( { path: `/${ DISMISSALS }` } )
				.then( ( data ) => {
					setRows( Array.isArray( data ) ? data : [] );
					setError( '' );
				} )
				.catch( ( e ) =>
					setError(
						e?.message ||
							__(
								'Could not load the dismissed searches.',
								'lwtv-underscores'
							)
					)
				),
		[]
	);

	useEffect( () => {
		load();
	}, [ load ] );

	const undo = ( row ) => {
		const id = `${ row.term }\u0000${ row.scope }`;
		setBusy( id );
		onUndo( row.term, row.scope )
			.then( load )
			.finally( () => setBusy( '' ) );
	};

	return (
		<section
			className="lwtv-analytics__dismissed card"
			aria-labelledby="lwtv-analytics-dismissed-title"
		>
			<div className="lwtv-analytics__worklist-head">
				<h2 id="lwtv-analytics-dismissed-title">
					{ __( 'Dismissed searches', 'lwtv-underscores' ) }
				</h2>
				<Button variant="link" onClick={ onClose }>
					{ __( 'Back to the list', 'lwtv-underscores' ) }
				</Button>
			</div>

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ ! rows && ! error && <Spinner /> }
			{ rows && ! rows.length && (
				<p>
					{ __( 'Nothing has been dismissed.', 'lwtv-underscores' ) }
				</p>
			) }
			{ rows && rows.length > 0 && (
				<div className="lwtv-analytics__table">
					<table className="widefat striped">
						<thead>
							<tr>
								<th scope="col">
									{ __( 'Search', 'lwtv-underscores' ) }
								</th>
								<th
									scope="col"
									className="lwtv-analytics__scope"
								>
									{ __( 'Scope', 'lwtv-underscores' ) }
								</th>
								<th scope="col">
									{ __( 'Dismissed', 'lwtv-underscores' ) }
								</th>
								{ CAN_MANAGE && (
									<th scope="col">
										<span className="screen-reader-text">
											{ __(
												'Actions',
												'lwtv-underscores'
											) }
										</span>
									</th>
								) }
							</tr>
						</thead>
						<tbody>
							{ rows.map( ( row ) => {
								const id = `${ row.term }\u0000${ row.scope }`;
								return (
									<tr key={ id }>
										<td className="lwtv-analytics__term">
											<span className="lwtv-analytics__term-text">
												{ row.term }
											</span>
										</td>
										<td className="lwtv-analytics__scope">
											{ scopeLabel( row.scope ) }
										</td>
										<td>
											{ row.by
												? sprintf(
														/* translators: 1: date and time, 2: a person's name. */
														__(
															'%1$s by %2$s',
															'lwtv-underscores'
														),
														row.dismissed_at,
														row.by
													)
												: row.dismissed_at }
										</td>
										{ CAN_MANAGE && (
											<td>
												<Button
													variant="secondary"
													size="compact"
													isBusy={ busy === id }
													disabled={ !! busy }
													accessibleWhenDisabled
													onClick={ () =>
														undo( row )
													}
													aria-label={ sprintf(
														/* translators: 1: search term, 2: scope. */
														__(
															'Undo dismissing “%1$s” in %2$s',
															'lwtv-underscores'
														),
														row.term,
														scopeLabel( row.scope )
													) }
												>
													{ __(
														'Undo',
														'lwtv-underscores'
													) }
												</Button>
											</td>
										) }
									</tr>
								);
							} ) }
						</tbody>
					</table>
				</div>
			) }
		</section>
	);
}
