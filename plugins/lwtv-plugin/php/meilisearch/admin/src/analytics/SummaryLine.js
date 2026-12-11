/**
 * The one-line summary above the charts: searches, zero-result rate, typical
 * response time and fallback rate, each with its change since the previous
 * period in words (never colour or an arrow alone).
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { ms, percent } from './numbers';
import { num } from './format';

/**
 * "up 12%", "down 3%", "no change", or ''.
 *
 * @param {?number} value Percent change.
 * @return {string} Text.
 */
function percentChange( value ) {
	if ( null === value || undefined === value ) {
		return '';
	}
	if ( 0 === value ) {
		return __( 'no change', 'lwtv-underscores' );
	}
	const size = Math.abs( value ).toLocaleString();
	return value > 0
		? /* translators: %s: a percentage. */
			sprintf( __( 'up %s%%', 'lwtv-underscores' ), size )
		: /* translators: %s: a percentage. */
			sprintf( __( 'down %s%%', 'lwtv-underscores' ), size );
}

/**
 * "up 0.6 points", "down 1 point", "no change", or ''.
 *
 * @param {?number} value Change in percentage points.
 * @return {string} Text.
 */
function pointsChange( value ) {
	if ( null === value || undefined === value ) {
		return '';
	}
	if ( 0 === value ) {
		return __( 'no change', 'lwtv-underscores' );
	}
	const size = Math.abs( value );
	const text = size.toLocaleString();
	return value > 0
		? sprintf(
				/* translators: %s: percentage points. */
				_n( 'up %s point', 'up %s points', size, 'lwtv-underscores' ),
				text
			)
		: sprintf(
				/* translators: %s: percentage points. */
				_n(
					'down %s point',
					'down %s points',
					size,
					'lwtv-underscores'
				),
				text
			);
}

/**
 * "40 ms slower", "40 ms faster", "no change", or ''.
 *
 * @param {?number} value Change in milliseconds.
 * @return {string} Text.
 */
function msChange( value ) {
	if ( null === value || undefined === value ) {
		return '';
	}
	if ( 0 === value ) {
		return __( 'no change', 'lwtv-underscores' );
	}
	const size = Math.abs( value ).toLocaleString();
	return value > 0
		? /* translators: %s: milliseconds. */
			sprintf( __( '%s ms slower', 'lwtv-underscores' ), size )
		: /* translators: %s: milliseconds. */
			sprintf( __( '%s ms faster', 'lwtv-underscores' ), size );
}

/**
 * @param {Object} props         Props.
 * @param {Object} props.summary {total, zero_rate, avg_ms, fallback_rate, p50_ms, p95_ms}.
 * @param {Object} props.change  {total_pct, zero_rate_pts, p50_ms, fallback_rate_pts}.
 * @param {number} props.days    Range in days.
 * @return {Element} The line.
 */
export default function SummaryLine( { summary, change = {}, days } ) {
	const items = [
		{
			key: 'total',
			value: num( summary.total ),
			// The count is shown separately in `value`, so the label
			// has no placeholder; pick the word instead of using _n().
			label:
				1 === Number( summary.total )
					? __( 'search', 'lwtv-underscores' )
					: __( 'searches', 'lwtv-underscores' ),
			change: percentChange( change.total_pct ),
		},
		{
			key: 'zero',
			value: percent( summary.zero_rate ),
			label: __( 'found nothing', 'lwtv-underscores' ),
			change: pointsChange( change.zero_rate_pts ),
		},
		{
			key: 'ms',
			value: ms( summary.p50_ms ),
			label: sprintf(
				/* translators: %s: the 95th-percentile response time, e.g. "1,050 ms". */
				__( 'typical response (95%% within %s)', 'lwtv-underscores' ),
				ms( summary.p95_ms )
			),
			change: msChange( change.p50_ms ),
		},
		{
			key: 'fallback',
			value: percent( summary.fallback_rate ),
			label: __( 'fell back', 'lwtv-underscores' ),
			change: pointsChange( change.fallback_rate_pts ),
		},
	];

	return (
		<div className="lwtv-analytics__summary">
			<ul className="lwtv-analytics__summary-list">
				{ items.map( ( item ) => (
					<li key={ item.key }>
						<strong>{ item.value }</strong> { item.label }
						{ item.change && (
							<span className="lwtv-analytics__change">
								{ ' ' }
								({ item.change })
							</span>
						) }
					</li>
				) ) }
			</ul>
			<p className="lwtv-analytics__summary-note">
				{ sprintf(
					/* translators: %d: number of days. */
					_n(
						'Changes compare with the %d day before.',
						'Changes compare with the %d days before.',
						days,
						'lwtv-underscores'
					),
					days
				) }
			</p>
		</div>
	);
}
