<?php
/**
 * PHPUnit bootstrap for pure (non-WordPress) unit tests.
 *
 * These tests cover logic that has no WordPress runtime dependency. We define
 * ABSPATH so class files guarded by the standard `if ( ! defined( 'ABSPATH' ) )`
 * check load correctly, then require the classes under test directly — no WP
 * bootstrap is loaded or needed.
 *
 * @package lwtv-underscores
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/*
 * WordPress's time constants. Plain deterministic integers, not a bootstrap:
 * class constants like Findings_Store::TTL are defined in terms of them, and a
 * test that reads one would otherwise fatal on an undefined constant.
 */
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 60 * 60 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 24 * 60 * 60 );
}
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 7 * 24 * 60 * 60 );
}

require_once __DIR__ . '/../vendor/autoload.php';

/*
 * Shims for WordPress functions that are themselves pure. Not a WordPress
 * bootstrap: only deterministic, side-effect-free, state-free functions
 * qualify. See docs/testing.md#shim-policy.
 */
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound,Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- matches core's signature; the shim doesn't translate.
		return $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound,Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- matches core's signature; the shim doesn't translate.
		return ( 1 === (int) $number ) ? $single : $plural;
	}
}

if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $number, $decimals = 0 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return number_format( (float) $number, (int) $decimals );
	}
}

require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-trends.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-deaths-strip.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-longest-running.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-breakdowns.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-standouts.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-character-facts.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-characters-on-air.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-dead-characters.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-shared-builder.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-characters-builder.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/build/class-shows-block.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-overview-factsheet.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-intersection-pairs.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-format-decade-buckets.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-genre-decade-buckets.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-character-identity-decade-buckets.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/scoring/class-trope-categories.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/scoring/class-trigger-warning.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/scoring/class-show-rating.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/scoring/class-show-tropes.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/class-airdates.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/characters/class-privacy.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/schedulers/class-watch-providers-tiers.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/scoring/class-death-window.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/scoring/class-longevity.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/scoring/class-character-score.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_helpers/class-imdb-canonical.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_helpers/class-tmdb-response.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_helpers/class-tmdb-providers.php';
/*
 * Pure string work. Accent folding is injectable rather than shimmed here,
 * because WordPress's remove_accents() branches on get_locale() and so fails
 * the bar set above; the tests pass their own deterministic fold.
 */
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_helpers/class-name-key.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_helpers/class-bootstrap6-markup.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/watching/class-host-name.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/watching/class-watch-url-health.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/watching/class-watch-term-url-audit.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/watching/class-watch-host-map.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/watching/class-watch-term-match.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/cpts/shows/watching/class-ways-mode.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-trope-category-coverage.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-term-count-distribution.php'; // to_cells() lives here too.
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-score-distribution.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-series-trend.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-star-podium.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-role-podium.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-character-roles.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-trigger-levels.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-worth-it-grid.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/build/class-we-love-compare.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/format/class-new-shows-formatter.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/format/class-canceled-shows-formatter.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/this-year/format/class-dead-characters-formatter.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_components/interface-component.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_components/interface-templater.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_components/class-transients.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/calendar/build/class-agenda.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/calendar/build/class-ics-feed.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/calendar/build/class-airing-episode.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-issue-registry.php';
// AI image check: signals from an upload's bytes, and the editor's answer.
require_once __DIR__ . '/../plugins/lwtv-plugin/php/media/build/class-ai-signals.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/media/build/class-ai-answer.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/media/build/class-ai-prompt.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-findings.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-baseline.php';
/*
 * from_findings() needs get_permalink(); from_term_findings(), the half that is
 * tested, is pure and calls nothing.
 */
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/format/class-rows.php';
// Pure: partitions rows on a count already in the row, calls nothing.
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/format/class-triage.php';
/*
 * Requiring this only declares the class. Its option reads and writes are never
 * touched from here -- the tests cover expired(), remaining() and option_name(),
 * which are pure arithmetic and string work.
 */
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/class-findings-store.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-show-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-character-rules.php';
/*
 * Actor_Rules calls two static validators on this class. They are stateless
 * string work -- the class docblock says so explicitly -- and requiring the file
 * only declares the class; the instance methods that read options are never
 * touched from here.
 */
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_components/class-debugger.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-actor-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-on-air-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-byq-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-duplicate-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-ai-image-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-imdb-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-queer-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-actor-completeness-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-actor-death-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/wikidata/build/class-qid-trust.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/postiz/build/class-show-announcement.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/postiz/build/class-post-announcement.php';
// Pure string work; accent folding is injected, as with Name_Key above.
require_once __DIR__ . '/../plugins/lwtv-plugin/php/postiz/build/class-hashtags.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/postiz/build/class-channel-posts.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/debugger/build/class-log-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/admin-menu/build/class-exclusion-registry.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/admin-menu/build/class-api-usage-csv.php';
// Pure stream work on php://temp; no WordPress.
require_once __DIR__ . '/../plugins/lwtv-plugin/php/statistics/format/class-csv.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/admin-menu/build/class-api-route-matcher.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/admin-menu/build/class-api-usage-report.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/admin-menu/build/class-api-known-consumers.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/admin-menu/build/class-tool-pages.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/admin-menu/build/class-health-report.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/admin-menu/build/class-site-pulse.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/admin-menu/build/class-trope-category-report.php';
/*
 * Only css_class() is exercised here. set()/show() touch transients and echo,
 * and are verified on the running site; requiring the file only declares the
 * class, whose constants are plain integers for exactly this reason.
 */
require_once __DIR__ . '/../plugins/lwtv-plugin/php/_helpers/class-admin-notice.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/theme/build/class-avatar-markup.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/theme/build/class-share-links.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-name-match.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-sheet-table.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-extraction.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-triage-decision.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-row-builder.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-triage-plan.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-duplicate-verdict.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-submit-check-log.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-service-account-jwt.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-already-exists.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-edit-diff.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/plugins/gravity-forms/build/class-edit-row.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/relationships/build/class-link-rows.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-export-rows.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-export-batches.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-death-years.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-death-month-count.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-death-date.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-complex-entries.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-app-envelope.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-app-airing.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-app-show-record.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-viewer-aggregates.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-viewer-guard.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-viewer-digest.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/grading/class-viewer-score.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-app-catalogue.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-service-map.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-app-availability.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-service-report.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-app-purge.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-whats-on-show-cache.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-route-args.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-schema.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/build/class-openapi.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/schemas/class-stats-schema.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/schemas/class-this-year-schema.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/schemas/class-byq-schema.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/schemas/class-global-schema.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/schemas/class-app-schema.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/rest-api/schemas/class-admin-schema.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/class-config.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-index-settings.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-character-document.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/class-client.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-change-filter.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-show-group.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-prune-filter.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-show-title.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-show-document.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-actor-document.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-other-names.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-index-state.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-sync-routes.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-type-option.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-content-document.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-modal-switch.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-modal-config.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-params.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-request.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-results.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-facet-search.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-alt-names.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-term-match.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-station-match.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-term-groups.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-term-alias.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-rules.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-index-defaults.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-index-overrides.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-connection.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-settings.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-typo-tolerance.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-settings-drift.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-count-drift.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-index-job.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-job-checks.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-compare-search.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-task-rows.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-dictionary.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-rules-export.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-entry.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-cap.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-mask.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-dedupe.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-range.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-report.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-csv.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-analytics-access.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-worklist.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-google.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/meilisearch/build/class-search-log-daily.php';
// Data Architecture docs generator: ACF JSON arrays in, doc model / Markdown out.
require_once __DIR__ . '/../plugins/lwtv-plugin/php/docs/build/class-acf-schema.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/docs/build/class-acf-diff.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/docs/build/class-meta-registry.php';
require_once __DIR__ . '/../plugins/lwtv-plugin/php/docs/format/class-markdown.php';
