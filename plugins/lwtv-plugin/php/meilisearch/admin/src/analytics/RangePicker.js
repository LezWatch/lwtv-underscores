/**
 * The 7 / 30 / 90 day choice: a native radio group drawn as WordPress
 * buttons, so arrow keys move between ranges and the admin colour scheme
 * colours the chosen one.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

import { RANGES } from './config';

/**
 * @param {Object}                 props          Props.
 * @param {number}                 props.days     Chosen range.
 * @param {(days: number) => void} props.onChange Called with the new range in days.
 * @return {Element} The group.
 */
export default function RangePicker( { days, onChange } ) {
	return (
		<fieldset className="lwtv-analytics__range">
			<legend className="screen-reader-text">
				{ __( 'Date range', 'lwtv-underscores' ) }
			</legend>
			{ RANGES.map( ( value ) => {
				const checked = value === days;
				return (
					<label
						key={ value }
						htmlFor={ `lwtv-analytics-range-${ value }` }
						className={
							checked ? 'button button-primary' : 'button'
						}
					>
						<input
							id={ `lwtv-analytics-range-${ value }` }
							type="radio"
							className="screen-reader-text"
							name="lwtv-analytics-range"
							value={ value }
							checked={ checked }
							onChange={ () => onChange( value ) }
						/>
						{ sprintf(
							/* translators: %d: number of days. */
							_n(
								'Last %d day',
								'Last %d days',
								value,
								'lwtv-underscores'
							),
							value
						) }
					</label>
				);
			} ) }
		</fieldset>
	);
}
