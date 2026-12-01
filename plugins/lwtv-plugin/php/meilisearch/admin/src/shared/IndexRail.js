/**
 * The Indexes rail's parts, shared by the Typo tolerance and Ranking & fields
 * tabs: one index's button, and the icon for its last job.
 */
import { __ } from '@wordpress/i18n';

import { isRunning } from './jobText';

/**
 * One index in the rail.
 *
 * @param {Object}     props          Props.
 * @param {Object}     props.row      The index row.
 * @param {boolean}    props.current  Whether it's the one shown.
 * @param {boolean}    props.dirty    Whether it has unsaved edits.
 * @param {() => void} props.onChoose Show it.
 * @return {Element} Item.
 */
export function RailItem( { row, current, dirty, onChoose } ) {
	let note = __( 'Using defaults', 'lwtv-underscores' );
	if ( dirty ) {
		note = __( 'Unsaved changes', 'lwtv-underscores' );
	} else if ( row.stale?.length ) {
		note = __( 'Default changed', 'lwtv-underscores' );
	} else if ( ! row.is_default ) {
		note = __( 'Customised', 'lwtv-underscores' );
	}

	return (
		<button
			type="button"
			className={ `lwtv-settings__rail-item${
				current ? ' is-current' : ''
			}` }
			aria-current={ current ? 'true' : undefined }
			onClick={ onChoose }
		>
			<span className="lwtv-settings__rail-text">
				<span className="lwtv-settings__rail-name">{ row.label }</span>
				<span className="lwtv-settings__rail-note">{ note }</span>
			</span>
			<JobIcon job={ row.job } />
		</button>
	);
}

/**
 * The last job on an index, as an icon with a name. Nothing when there's
 * no job to describe (none yet, or cancelled).
 *
 * @param {Object}  props     Props.
 * @param {?Object} props.job The index's last job.
 * @return {Element|null} Icon.
 */
export function JobIcon( { job } ) {
	const icon = jobIcon( job );
	if ( ! icon ) {
		return null;
	}
	return (
		<svg
			className={ `lwtv-settings__job-icon ${ icon.className }` }
			role="img"
			aria-label={ icon.name }
			width="16"
			height="16"
			viewBox="0 0 16 16"
			fill="none"
			stroke="currentColor"
			strokeWidth="1.75"
			strokeLinecap="round"
			strokeLinejoin="round"
			focusable="false"
		>
			<title>{ icon.name }</title>
			{ icon.path }
		</svg>
	);
}

/**
 * Which icon a job gets.
 *
 * @param {?Object} job The index's last job.
 * @return {?{name: string, className: string, path: Element}} Icon, or null.
 */
function jobIcon( job ) {
	if ( isRunning( job ) ) {
		return {
			name: __( 'Applying', 'lwtv-underscores' ),
			className: 'is-warn',
			path: (
				<>
					<circle cx="8" cy="8" r="6.25" />
					<path d="M8 4.5V8l2.5 1.5" />
				</>
			),
		};
	}
	if ( 'failed' === job?.state ) {
		return {
			name: __( 'Apply failed', 'lwtv-underscores' ),
			className: 'is-error',
			path: (
				<>
					<circle cx="8" cy="8" r="6.25" />
					<path d="M8 4.75v3.75M8 11.25v.01" />
				</>
			),
		};
	}
	if ( 'done' === job?.state ) {
		return {
			name: __( 'Applied', 'lwtv-underscores' ),
			className: 'is-ok',
			path: <path d="M3 8.5l3.25 3.25L13 5" />,
		};
	}
	return null;
}
