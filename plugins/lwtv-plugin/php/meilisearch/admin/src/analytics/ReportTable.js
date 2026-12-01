/**
 * One report table: a WordPress list table with a caption, inside its own
 * scrolling box so a phone scrolls the table, not the page.
 *
 * A masked row (the stored placeholder for an actor's other name) shows a
 * translated "(hidden name)" and no links. The check is the row's `masked`
 * flag from PHP, never its text.
 */
import { __ } from '@wordpress/i18n';

const SCOPES = {
	all: __( 'All', 'lwtv-underscores' ),
	shows: __( 'Shows', 'lwtv-underscores' ),
	characters: __( 'Characters', 'lwtv-underscores' ),
	actors: __( 'Actors', 'lwtv-underscores' ),
	content: __( 'Content', 'lwtv-underscores' ),
};

/**
 * @param {Object}                   props         Props.
 * @param {string}                   props.id      Unique id prefix.
 * @param {string}                   props.caption Table caption.
 * @param {Array}                    props.rows    Rows from Search_Log_Report::rows().
 * @param {Array}                    props.columns Extra columns after Term, Scope and Searches: {key, label, value( row )}.
 * @param {(row: Object) => Element} props.action  Optional: row → link element, for unmasked rows only.
 * @return {Element} Table.
 */
export default function ReportTable( { id, caption, rows, columns, action } ) {
	const captionId = `${ id }-caption`;
	const span = 3 + columns.length + ( action ? 1 : 0 );

	return (
		<div
			className="lwtv-analytics__table"
			role="region"
			aria-labelledby={ captionId }
			// Focusable, so a keyboard can scroll a table wider than the screen.
			tabIndex={ 0 }
		>
			<table className="widefat striped">
				<caption id={ captionId }>{ caption }</caption>
				<thead>
					<tr>
						<th scope="col">
							{ __( 'Search', 'lwtv-underscores' ) }
						</th>
						<th scope="col">
							{ __( 'Scope', 'lwtv-underscores' ) }
						</th>
						<th scope="col" className="lwtv-analytics__num">
							{ __( 'Searches', 'lwtv-underscores' ) }
						</th>
						{ columns.map( ( column ) => (
							<th
								key={ column.key }
								scope="col"
								className="lwtv-analytics__num"
							>
								{ column.label }
							</th>
						) ) }
						{ action && (
							<th scope="col">
								<span className="screen-reader-text">
									{ __( 'Actions', 'lwtv-underscores' ) }
								</span>
							</th>
						) }
					</tr>
				</thead>
				<tbody>
					{ rows.length ? (
						rows.map( ( row ) => (
							<tr key={ `${ row.term }\u0000${ row.scope }` }>
								<td className="lwtv-analytics__term">
									{ row.masked ? (
										<em>
											{ __(
												'(hidden name)',
												'lwtv-underscores'
											) }
										</em>
									) : (
										row.term
									) }
								</td>
								<td>{ SCOPES[ row.scope ] || row.scope }</td>
								<td className="lwtv-analytics__num">
									{ Number( row.searches ).toLocaleString() }
								</td>
								{ columns.map( ( column ) => (
									<td
										key={ column.key }
										className="lwtv-analytics__num"
									>
										{ column.value( row ) }
									</td>
								) ) }
								{ action && (
									<td>
										{ row.masked ? null : action( row ) }
									</td>
								) }
							</tr>
						) )
					) : (
						<tr>
							<td colSpan={ span }>
								{ __(
									'None in this range.',
									'lwtv-underscores'
								) }
							</td>
						</tr>
					) }
				</tbody>
			</table>
		</div>
	);
}
