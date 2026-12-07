/**
 * Two small charts side by side: searches per day (bars) and the zero-result
 * rate per day (a line). Long ranges come from PHP already grouped by week.
 *
 * Plain HTML and SVG, no chart library. Each period is a focusable column, so
 * hovering or tabbing to it shows its value in the chart's readout, and a
 * visually hidden table carries every value for screen readers.
 */
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { longDay, num, shortDay, weekday } from './format';

const PLOT_HEIGHT = 160;

/**
 * A round top for the y axis: 1, 2 or 5 times a power of ten.
 *
 * @param {number} max Largest value.
 * @return {number} Axis top.
 */
function niceTop( max ) {
	if ( max <= 0 ) {
		return 1;
	}
	const power = Math.pow( 10, Math.floor( Math.log10( max ) ) );
	const step = [ 1, 2, 5, 10 ].find( ( s ) => s * power >= max );
	return step * power;
}

/**
 * The period a point covers, in words.
 *
 * @param {Object} point {start, end}.
 * @return {string} Text.
 */
function periodName( point ) {
	return point.start === point.end
		? longDay( point.start )
		: sprintf(
				/* translators: 1: first day, 2: last day. */
				__( '%1$s to %2$s', 'lwtv-underscores' ),
				shortDay( point.start ),
				shortDay( point.end )
			);
}

/**
 * The axis label under a point: weekdays for a week, dates otherwise, and
 * only every few for a long run.
 *
 * @param {Object} point Point.
 * @param {number} i     Index.
 * @param {number} count Points.
 * @return {string} Text, or ''.
 */
function tickLabel( point, i, count ) {
	if ( count <= 7 ) {
		return weekday( point.start );
	}
	const every = Math.ceil( count / 7 );
	return ( count - 1 - i ) % every === 0 ? shortDay( point.start ) : '';
}

/**
 * The value of a rate, or "no data".
 *
 * @param {?number} rate Percent.
 * @return {string} Text.
 */
function rateText( rate ) {
	return null === rate
		? __( 'no data', 'lwtv-underscores' )
		: sprintf(
				/* translators: %s: a percentage. */
				__( '%s%%', 'lwtv-underscores' ),
				rate.toLocaleString()
			);
}

/**
 * One chart's frame: title, readout, y-axis labels, plot, x-axis labels.
 *
 * @param {Object}   props          Props.
 * @param {string}   props.id       Id prefix.
 * @param {string}   props.title    Title.
 * @param {string}   props.readout  The picked period's value, or a hint.
 * @param {string[]} props.axis     Y-axis labels, top to bottom.
 * @param {Array}    props.points   Points.
 * @param {Element}  props.children Plot.
 * @return {Element} Figure.
 */
function Frame( { id, title, readout, axis, points, children } ) {
	return (
		<figure className="lwtv-analytics__chart card" aria-labelledby={ id }>
			<figcaption className="lwtv-analytics__chart-head">
				<strong id={ id }>{ title }</strong>
				<span
					className="lwtv-analytics__chart-readout"
					aria-live="polite"
				>
					{ readout }
				</span>
			</figcaption>
			<div className="lwtv-analytics__chart-body">
				<div className="lwtv-analytics__chart-axis" aria-hidden="true">
					{ axis.map( ( label ) => (
						<span key={ label }>{ label }</span>
					) ) }
				</div>
				<div className="lwtv-analytics__chart-main">
					{ children }
					<div
						className="lwtv-analytics__chart-ticks"
						aria-hidden="true"
					>
						{ points.map( ( point, i ) => (
							<span key={ point.start }>
								{ tickLabel( point, i, points.length ) }
							</span>
						) ) }
					</div>
				</div>
			</div>
		</figure>
	);
}

/**
 * The columns over a plot, one per point, as one Tab stop: arrow keys, Home
 * and End move between periods, and pointing at a column picks it too.
 *
 * @param {Object}                                 props           Props.
 * @param {string}                                 props.label     The chart's accessible name.
 * @param {Array}                                  props.points    Points.
 * @param {?number}                                props.active    Picked index, or null.
 * @param {(index: ?number) => void}               props.onPick    Pick a period.
 * @param {(point: Object) => string}              props.valueText A period's value in words.
 * @param {(point: Object, i: number) => ?Element} props.render    What to draw in a column.
 * @return {Element} Columns.
 */
function Columns( { label, points, active, onPick, valueText, render } ) {
	const last = points.length - 1;
	const keys = {
		ArrowRight: ( i ) => Math.min( last, i + 1 ),
		ArrowDown: ( i ) => Math.min( last, i + 1 ),
		ArrowLeft: ( i ) => Math.max( 0, i - 1 ),
		ArrowUp: ( i ) => Math.max( 0, i - 1 ),
		Home: () => 0,
		End: () => last,
	};

	return (
		<div
			className="lwtv-analytics__chart-columns"
			role="slider"
			aria-label={ label }
			aria-valuemin={ 0 }
			aria-valuemax={ last }
			aria-valuenow={ null === active ? last : active }
			aria-valuetext={ valueText(
				points[ null === active ? last : active ]
			) }
			// One stop in the Tab order; arrows move inside it.
			tabIndex={ 0 }
			onFocus={ () => null === active && onPick( last ) }
			onBlur={ () => onPick( null ) }
			onMouseLeave={ () => onPick( null ) }
			onKeyDown={ ( event ) => {
				const move = keys[ event.key ];
				if ( move ) {
					event.preventDefault();
					onPick( move( null === active ? last : active ) );
				}
			} }
		>
			{ points.map( ( point, i ) => (
				<span
					key={ point.start }
					className={ `lwtv-analytics__chart-column${
						i === active ? ' is-active' : ''
					}` }
					aria-hidden="true"
					onMouseEnter={ () => onPick( i ) }
				>
					{ render( point, i ) }
				</span>
			) ) }
		</div>
	);
}

/**
 * @param {Object} props       Props.
 * @param {Object} props.daily {unit: 'day'|'week', points: [{start, end, total, zero_rate}]}.
 * @return {Element} The charts.
 */
export default function DailyCharts( { daily } ) {
	const [ bar, setBar ] = useState( null );
	const [ dot, setDot ] = useState( null );
	const points = daily?.points || [];
	if ( ! points.length ) {
		return null;
	}

	const weekly = 'week' === daily.unit;
	const hint = __(
		'Point at a column, or focus the chart and use the arrow keys.',
		'lwtv-underscores'
	);

	const searches = ( point ) =>
		sprintf(
			/* translators: 1: day or week, 2: number of searches. */
			_n(
				'%1$s: %2$s search',
				'%1$s: %2$s searches',
				point.total,
				'lwtv-underscores'
			),
			periodName( point ),
			num( point.total )
		);
	const rate = ( point ) =>
		sprintf(
			/* translators: 1: day or week, 2: the zero-result rate. */
			__( '%1$s: %2$s found nothing', 'lwtv-underscores' ),
			periodName( point ),
			rateText( point.zero_rate )
		);

	const top = niceTop( Math.max( ...points.map( ( p ) => p.total ) ) );
	const rateTop = Math.max(
		5,
		niceTop( Math.max( 0, ...points.map( ( p ) => p.zero_rate || 0 ) ) )
	);

	// The line joins the centres of the columns; a missing rate breaks it.
	const step = 100 / points.length;
	const segments = [];
	let run = [];
	points.forEach( ( point, i ) => {
		if ( null === point.zero_rate ) {
			if ( run.length ) {
				segments.push( run );
			}
			run = [];
			return;
		}
		const y = PLOT_HEIGHT - ( point.zero_rate / rateTop ) * PLOT_HEIGHT;
		run.push( `${ ( i + 0.5 ) * step },${ y.toFixed( 1 ) }` );
	} );
	if ( run.length ) {
		segments.push( run );
	}

	return (
		<div className="lwtv-analytics__charts">
			<Frame
				id="lwtv-analytics-chart-searches"
				title={
					weekly
						? __( 'Searches per week', 'lwtv-underscores' )
						: __( 'Searches per day', 'lwtv-underscores' )
				}
				readout={ null === bar ? hint : searches( points[ bar ] ) }
				axis={ [ num( top ), num( top / 2 ), '0' ] }
				points={ points }
			>
				<div className="lwtv-analytics__chart-plot">
					<Columns
						label={ __( 'Searches by period', 'lwtv-underscores' ) }
						points={ points }
						active={ bar }
						onPick={ setBar }
						valueText={ searches }
						render={ ( point ) => (
							<span
								className="lwtv-analytics__chart-bar"
								style={ {
									height: `${ ( point.total / top ) * 100 }%`,
								} }
							/>
						) }
					/>
				</div>
			</Frame>

			<Frame
				id="lwtv-analytics-chart-zero"
				title={
					weekly
						? __( 'Zero-result rate per week', 'lwtv-underscores' )
						: __( 'Zero-result rate per day', 'lwtv-underscores' )
				}
				readout={ null === dot ? hint : rate( points[ dot ] ) }
				axis={ [
					rateText( rateTop ),
					rateText( rateTop / 2 ),
					rateText( 0 ),
				] }
				points={ points }
			>
				<div className="lwtv-analytics__chart-plot">
					<svg
						className="lwtv-analytics__chart-line"
						viewBox={ `0 0 100 ${ PLOT_HEIGHT }` }
						preserveAspectRatio="none"
						aria-hidden="true"
						focusable="false"
					>
						{ segments.map( ( segment ) => (
							<polyline
								key={ segment[ 0 ] }
								points={ segment.join( ' ' ) }
								fill="none"
								vectorEffect="non-scaling-stroke"
							/>
						) ) }
					</svg>
					<Columns
						label={ __(
							'Zero-result rate by period',
							'lwtv-underscores'
						) }
						points={ points }
						active={ dot }
						onPick={ setDot }
						valueText={ rate }
						render={ ( point, i ) =>
							i === dot && null !== point.zero_rate ? (
								<span
									className="lwtv-analytics__chart-dot"
									style={ {
										bottom: `${
											( point.zero_rate / rateTop ) * 100
										}%`,
									} }
								/>
							) : null
						}
					/>
				</div>
			</Frame>

			<table className="screen-reader-text">
				<caption>
					{ weekly
						? __(
								'Searches and zero-result rate per week',
								'lwtv-underscores'
							)
						: __(
								'Searches and zero-result rate per day',
								'lwtv-underscores'
							) }
				</caption>
				<thead>
					<tr>
						<th scope="col">
							{ weekly
								? __( 'Week', 'lwtv-underscores' )
								: __( 'Day', 'lwtv-underscores' ) }
						</th>
						<th scope="col">
							{ __( 'Searches', 'lwtv-underscores' ) }
						</th>
						<th scope="col">
							{ __( 'Found nothing', 'lwtv-underscores' ) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ points.map( ( point ) => (
						<tr key={ point.start }>
							<th scope="row">{ periodName( point ) }</th>
							<td>{ num( point.total ) }</td>
							<td>{ rateText( point.zero_rate ) }</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}
