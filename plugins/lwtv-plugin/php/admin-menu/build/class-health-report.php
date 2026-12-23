<?php
/**
 * Dashboard Data Health report.
 *
 * Turns each validation check's counts into what the "LezWatch.TV Tools"
 * dashboard widget shows: rows grouped by severity and (for admins) the
 * checks that have stopped running and whether the TVMaze calendar file has
 * gone stale. Background jobs are in Site Pulse.
 *
 * Pure. Validation::health_checks() gathers the inputs and the widget renders
 * the result. See docs/architecture/validation-screen.md#dashboard-widget.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu\Build;

use LWTV\Calendar\Build\Ics_Feed;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Health_Report {

	/**
	 * Severity tiers, in display order.
	 */
	const TIERS = array( 'fix_now', 'attention', 'backlog' );

	/**
	 * Where a check with no (or an unknown) severity lands, so a newly added
	 * check is shown rather than silently dropped.
	 */
	const DEFAULT_TIER = 'attention';

	/**
	 * Card and pill tone per tier. Backlog is neutral so a big backlog
	 * doesn't compete with Fix now.
	 */
	const TIER_TONES = array(
		'fix_now'   => 'bad',
		'attention' => 'warn',
		'backlog'   => 'neutral',
	);

	/**
	 * Each check runs once a week on its own weekday, so a check that has not
	 * run for longer than this has missed its slot.
	 */
	const STALE_AFTER = 8 * DAY_IN_SECONDS;

	/**
	 * Build the report.
	 *
	 * @param  array<string, array<string, mixed>>         $checks   Per-check inputs keyed by tab slug:
	 *                                                               name, severity, link_tab, count, cached,
	 *                                                               stored, new, resolved, last, and optional
	 *                                                               cron (false = not in the weekly rotation),
	 *                                                               page (the admin page the row opens) and
	 *                                                               admin_only (true = only admins can open it).
	 * @param  int                                          $now     Current Unix time.
	 * @param  bool                                         $is_admin Whether the viewer sees stale-check warnings,
	 *                                                               the calendar warning and admin-only checks.
	 * @param  int|null                                     $ics_mtime Modification time of the TVMaze ICS file,
	 *                                                               0 when it's missing, null to skip the check.
	 * @return array{tiers: array<string, list<array{key:string, name:string, count:int, new:int, resolved:int, link_tab:string, page:string, as_of:bool, last:int}>>, stale: list<array{name:string,last:int}>, ics_stale: array{last:int}|null, last_checked: int, all_clear: bool}
	 */
	public static function build( array $checks, int $now, bool $is_admin, ?int $ics_mtime = null ): array {
		$tiers        = array_fill_keys( self::TIERS, array() );
		$stale        = array();
		$last_checked = 0;

		foreach ( $checks as $key => $check ) {
			// A row the viewer can't open is left out entirely, including from
			// "last checked", rather than shown as a link that refuses them.
			if ( ! $is_admin && ! empty( $check['admin_only'] ) ) {
				continue;
			}

			$cached = (bool) ( $check['cached'] ?? false );
			$count  = $cached ? (int) ( $check['count'] ?? 0 ) : (int) ( $check['stored'] ?? 0 );
			$last   = (int) ( $check['last'] ?? 0 );
			$name   = (string) ( $check['name'] ?? $key );

			$last_checked = max( $last_checked, $last );

			// Checks outside the weekly rotation (`cron` false) run on demand, so
			// an old or missing `last` is normal for them.
			$on_cron = (bool) ( $check['cron'] ?? true );

			if ( $on_cron && ( 0 === $last || ( $now - $last ) > self::STALE_AFTER ) ) {
				$stale[] = array(
					'name' => $name,
					'last' => $last,
				);
			}

			if ( $count <= 0 ) {
				continue;
			}

			$tier = (string) ( $check['severity'] ?? '' );
			if ( ! in_array( $tier, self::TIERS, true ) ) {
				$tier = self::DEFAULT_TIER;
			}

			$tiers[ $tier ][] = array(
				'key'      => (string) $key,
				'name'     => $name,
				'count'    => $count,
				'new'      => (int) ( $check['new'] ?? 0 ),
				'resolved' => (int) ( $check['resolved'] ?? 0 ),
				'link_tab' => (string) ( $check['link_tab'] ?? $key ),
				'page'     => (string) ( $check['page'] ?? Tool_Pages::DEFAULT_PAGE ),
				'as_of'    => ! $cached,
				'last'     => $last,
			);
		}

		foreach ( $tiers as $tier => $rows ) {
			usort(
				$rows,
				static fn ( array $a, array $b ) => ( $b['count'] <=> $a['count'] ) ?: strcmp( $a['name'], $b['name'] )
			);
			$tiers[ $tier ] = $rows;
		}

		$tiers = array_filter( $tiers );

		// The nightly cron rewrites the calendar file, so an old one means the
		// cron stopped. Kept apart from `stale` (and from all_clear): it isn't a
		// weekly check, and its limit is a day, not eight.
		$ics_stale = null;
		if ( $is_admin && null !== $ics_mtime && Ics_Feed::is_stale( $ics_mtime, $now ) ) {
			$ics_stale = array( 'last' => max( 0, $ics_mtime ) );
		}

		return array(
			'tiers'        => $tiers,
			'stale'        => $is_admin ? $stale : array(),
			'ics_stale'    => $ics_stale,
			'last_checked' => $last_checked,
			'all_clear'    => empty( $tiers ),
		);
	}

	/**
	 * One-line summary shown in place of a list of several stale checks.
	 *
	 * @param  int $count Number of stale checks.
	 * @return string
	 */
	public static function stale_summary( int $count ): string {
		return sprintf(
			/* translators: %s: number of checks. */
			_n( "%s check hasn't run in over 8 days.", "%s checks haven't run in over 8 days.", $count, 'lwtv-underscores' ),
			number_format_i18n( $count )
		);
	}

	/**
	 * Tone for a tier; an unknown tier is treated like the default tier.
	 *
	 * @param  string $tier Tier key.
	 * @return string good, warn, bad or neutral.
	 */
	public static function tier_tone( string $tier ): string {
		return self::TIER_TONES[ $tier ] ?? self::TIER_TONES[ self::DEFAULT_TIER ];
	}

	/**
	 * A tier card's tone, total and pill text ("34 to fix").
	 *
	 * @param  string                 $tier Tier key.
	 * @param  list<array{count:int}> $rows The tier's rows from build().
	 * @return array{tone:string, total:int, label:string}
	 */
	public static function tier_status( string $tier, array $rows ): array {
		$total = (int) array_sum( array_column( $rows, 'count' ) );
		$num   = number_format_i18n( $total );

		switch ( $tier ) {
			case 'fix_now':
				/* translators: %s: number of problems to fix now. */
				$label = sprintf( _n( '%s to fix', '%s to fix', $total, 'lwtv-underscores' ), $num );
				break;
			case 'backlog':
				/* translators: %s: number of problems in the backlog. */
				$label = sprintf( _n( '%s in backlog', '%s in backlog', $total, 'lwtv-underscores' ), $num );
				break;
			default:
				/* translators: %s: number of problems that need a look. */
				$label = sprintf( _n( '%s to check', '%s to check', $total, 'lwtv-underscores' ), $num );
		}

		return array(
			'tone'  => self::tier_tone( $tier ),
			'total' => $total,
			'label' => $label,
		);
	}

	/**
	 * Trend chips for one row: "N new" (up, neutral) and "N fixed" (down,
	 * green), each only when non-zero. Never red: a trend isn't an error.
	 * "New" isn't amber because it sits beside the tier's count pill, and in
	 * Needs attention an amber chip would read as a second count.
	 *
	 * @param  int $added    Findings new since the last full run.
	 * @param  int $resolved Findings fixed since the last full run.
	 * @return list<array{direction:string, tone:string, label:string}>
	 */
	public static function trend_chips( int $added, int $resolved ): array {
		$chips = array();

		if ( $added > 0 ) {
			$chips[] = array(
				'direction' => 'up',
				'tone'      => 'neutral',
				/* translators: %s: number of new problems. */
				'label'     => sprintf( _n( '%s new', '%s new', $added, 'lwtv-underscores' ), number_format_i18n( $added ) ),
			);
		}

		if ( $resolved > 0 ) {
			$chips[] = array(
				'direction' => 'down',
				'tone'      => 'good',
				/* translators: %s: number of fixed problems. */
				'label'     => sprintf( _n( '%s fixed', '%s fixed', $resolved, 'lwtv-underscores' ), number_format_i18n( $resolved ) ),
			);
		}

		return $chips;
	}

	/**
	 * Which top-level state the widget is in.
	 *
	 * "clear" needs at least one run: with nothing ever checked, an empty
	 * report means "unknown", not "no problems".
	 *
	 * @param  array{all_clear:bool, last_checked:int} $report From build().
	 * @return string issues, clear or never_run.
	 */
	public static function state( array $report ): string {
		if ( empty( $report['all_clear'] ) ) {
			return 'issues';
		}
		return $report['last_checked'] > 0 ? 'clear' : 'never_run';
	}
}
