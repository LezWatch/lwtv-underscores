/**
 * The four summary cards. A rate or average the range can't give (null)
 * shows a dash.
 */
import { __, sprintf } from '@wordpress/i18n';

export const DASH = '—';

/**
 * A percentage, or a dash.
 *
 * @param {?number} value Percent, one decimal.
 * @return {string} Text.
 */
function percent( value ) {
	if ( null === value || undefined === value ) {
		return DASH;
	}
	return sprintf(
		/* translators: %s: a percentage, e.g. 12.5. */
		__( '%s%%', 'lwtv-underscores' ),
		Number( value ).toLocaleString()
	);
}

/**
 * Milliseconds, or a dash.
 *
 * @param {?number} value Milliseconds.
 * @return {string} Text.
 */
export function ms( value ) {
	if ( null === value || undefined === value ) {
		return DASH;
	}
	return sprintf(
		/* translators: %s: a time in milliseconds. */
		__( '%s ms', 'lwtv-underscores' ),
		Number( value ).toLocaleString()
	);
}

/**
 * @param {Object} props         Props.
 * @param {Object} props.summary {total, zero_rate, avg_ms, fallback_rate}.
 * @return {Element} Cards.
 */
export default function Cards( { summary } ) {
	const cards = [
		{
			key: 'total',
			label: __( 'Total searches', 'lwtv-underscores' ),
			value: Number( summary.total || 0 ).toLocaleString(),
		},
		{
			key: 'zero',
			label: __( 'Zero-result rate', 'lwtv-underscores' ),
			value: percent( summary.zero_rate ),
		},
		{
			key: 'ms',
			label: __( 'Average response time', 'lwtv-underscores' ),
			value: ms( summary.avg_ms ),
		},
		{
			key: 'fallback',
			label: __( 'Fallback rate', 'lwtv-underscores' ),
			value: percent( summary.fallback_rate ),
		},
	];

	return (
		<ul className="lwtv-analytics__cards">
			{ cards.map( ( card ) => (
				<li key={ card.key } className="card lwtv-analytics__card">
					<span className="lwtv-analytics__card-label">
						{ card.label }
					</span>
					<span className="lwtv-analytics__card-value">
						{ card.value }
					</span>
				</li>
			) ) }
		</ul>
	);
}
