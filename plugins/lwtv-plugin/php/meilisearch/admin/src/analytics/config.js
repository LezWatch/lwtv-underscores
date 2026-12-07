/**
 * The Analytics screen's start-up values, from the page.
 */
const config = window.lwtvMeiliAnalytics || {};

export const REST = config.restPath || 'lwtv/v1/meili-analytics';
export const CSV_URL = config.csvUrl || '';
export const RULES_URL = config.rulesUrl || '';
export const COMPARE_URL = config.compareUrl || '';
export const SHOWS_URL = config.showsUrl || '';
export const DISMISSALS =
	config.dismissals || 'lwtv/v1/meili-analytics/dismissals';
export const RANGES =
	Array.isArray( config.ranges ) && config.ranges.length
		? config.ranges.map( Number )
		: [ 7, 30, 90 ];
