<?php
/*
 * Dashboard Widget
 *
 * The "LezWatch.TV Tools" Data Health widget: validation problems grouped by
 * severity for editors, plus stalled checks and a stale TVMaze calendar for
 * admins. Background jobs are
 * in the Site Pulse widget. See docs/architecture/validation-screen.md#dashboard-widget.
 */

namespace LWTV\_Components;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Admin_Menu\Build\Health_Report;
use LWTV\Admin_Menu\Validation;
use LWTV\Admin_Menu\Watch_Data_Check;

class Dashboard_Widgets implements Component {

	use Dashboard_Card;

	/*
	 * Construct
	 */
	public function init() {
		add_action( 'wp_dashboard_setup', array( $this, 'custom_dashboard_widgets' ) );
	}

	/**
	 * Custom Dashboard Widget
	 */
	public function custom_dashboard_widgets() {
		if ( current_user_can( Validation::CAPABILITY ) ) {
			wp_add_dashboard_widget( 'lwtv_data_check_widget', __( 'LezWatch.TV Tools', 'lwtv-underscores' ), array( $this, 'check_dashboard_content' ) );
		}
	}

	/**
	 * Check dashboard content
	 *
	 * Echos page. Tones, totals, pill text and trends come from Health_Report;
	 * this only renders them.
	 *
	 * @return void
	 */
	public function check_dashboard_content() {
		// Admin here means "can open Watch Data Check": it decides both the
		// stale-check warnings and whether the watch rows appear at all.
		$is_admin  = current_user_can( Watch_Data_Check::CAPABILITY );
		$ics_mtime = $is_admin ? $this->ics_mtime() : null;
		$report    = Health_Report::build( Validation::health_checks(), time(), $is_admin, $ics_mtime );
		$titles    = array(
			'fix_now'   => __( 'Fix now', 'lwtv-underscores' ),
			'attention' => __( 'Needs attention', 'lwtv-underscores' ),
			'backlog'   => __( 'Backlog', 'lwtv-underscores' ),
		);
		$icons     = array(
			'fix_now'   => 'warning',
			'attention' => 'flag',
			'backlog'   => 'archive',
		);

		echo '<div class="main lwtv-dash lwtv-health">';

		if ( null !== $report['ics_stale'] ) {
			$this->render_ics_stale( $report['ics_stale']['last'] );
		}

		if ( ! empty( $report['stale'] ) ) {
			$this->render_stale( $report['stale'] );
		}

		switch ( Health_Report::state( $report ) ) {
			case 'clear':
				$this->open_card( 'lwtv-health-clear', 'yes-alt', __( 'Data health', 'lwtv-underscores' ), 'good', __( 'All clear', 'lwtv-underscores' ) );
				echo '<p>' . esc_html__( 'No issues found! Celebrate gay times!', 'lwtv-underscores' ) . '</p>';
				$this->close_card();
				break;
			case 'never_run':
				$this->open_card( 'lwtv-health-never', 'clock', __( 'Data health', 'lwtv-underscores' ), 'neutral', __( 'Not run yet', 'lwtv-underscores' ) );
				echo '<p>' . esc_html__( 'The tools have not been run yet.', 'lwtv-underscores' ) . '</p>';
				$this->close_card();
				break;
		}

		foreach ( $report['tiers'] as $tier => $rows ) {
			$status = Health_Report::tier_status( $tier, $rows );
			$this->open_card( 'lwtv-health-' . $tier, $icons[ $tier ] ?? 'flag', $titles[ $tier ] ?? $tier, $status['tone'], $status['label'] );
			$this->render_rows( $rows, $status['tone'] );
			$this->close_card();
		}

		echo '<div class="lwtv-health__foot">';
		if ( $report['last_checked'] ) {
			printf(
				'<p class="lwtv-health__asof">%s</p>',
				sprintf(
					/* translators: %s: date the newest check ran. */
					esc_html__( 'Last checked %s', 'lwtv-underscores' ),
					esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $report['last_checked'] ), 'F j, Y' ) )
				)
			);
		}
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . Validation::PAGE ) ) . '" class="button button-secondary lwtv-dash-button">' . esc_html__( 'Go to the Tools Dashboard', 'lwtv-underscores' ) . '</a>';
		echo '</div></div>';
	}

	/**
	 * When the TVMaze calendar file last changed: 0 when it's missing.
	 *
	 * @return int
	 */
	private function ics_mtime(): int {
		$path = ( new Calendar() )->tvmaze_ics_path();
		clearstatcache( true, $path );

		return (int) ( is_file( $path ) ? filemtime( $path ) : 0 );
	}

	/**
	 * The stale-calendar card (admins only; Health_Report leaves `ics_stale`
	 * null for everyone else). The nightly cron rewrites the file, so an old
	 * one means the cron or the TVMaze download stopped.
	 *
	 * @param int $last File modification time; 0 when the file is missing.
	 */
	private function render_ics_stale( int $last ): void {
		$pill = $last ? __( 'Out of date', 'lwtv-underscores' ) : __( 'Missing', 'lwtv-underscores' );

		$this->open_card( 'lwtv-health-ics', 'calendar-alt', __( 'TVMaze calendar', 'lwtv-underscores' ), 'warn', $pill );

		echo '<p>';
		if ( $last ) {
			printf(
				/* translators: %s: how long ago, e.g. "3 days". */
				esc_html__( 'TVMaze calendar last updated %s ago.', 'lwtv-underscores' ),
				esc_html( human_time_diff( $last ) )
			);
		} else {
			esc_html_e( 'The TVMaze calendar file is missing.', 'lwtv-underscores' );
		}
		echo ' ' . esc_html__( 'The daily cron should refresh it every night, so check that it is still running.', 'lwtv-underscores' );
		echo '</p>';

		$this->close_card();
	}

	/**
	 * The stalled-checks card (admins only; Health_Report leaves `stale`
	 * empty for everyone else).
	 *
	 * @param list<array{name:string,last:int}> $stale From Health_Report::build().
	 */
	private function render_stale( array $stale ): void {
		$count = count( $stale );
		/* translators: %s: number of checks that have stopped running. */
		$pill = sprintf( _n( '%s stalled', '%s stalled', $count, 'lwtv-underscores' ), number_format_i18n( $count ) );

		$this->open_card( 'lwtv-health-stale', 'clock', __( 'Stalled checks', 'lwtv-underscores' ), 'warn', $pill );

		$many = $count > 1;
		if ( $many ) {
			echo '<p>' . esc_html( Health_Report::stale_summary( $count ) ) . '</p>';
			echo '<details class="lwtv-health__details"><summary>' . esc_html__( 'Show which', 'lwtv-underscores' ) . '</summary>';
		}

		echo '<ul class="lwtv-health__stale">';
		foreach ( $stale as $check ) {
			echo '<li>';
			if ( $check['last'] ) {
				printf(
					/* translators: 1: check name, 2: date it last ran. */
					esc_html__( '%1$s hasn\'t run since %2$s.', 'lwtv-underscores' ),
					'<strong>' . esc_html( $check['name'] ) . '</strong>',
					esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $check['last'] ), 'F j, Y' ) )
				);
			} else {
				printf(
					/* translators: %s: check name. */
					esc_html__( '%s has never run.', 'lwtv-underscores' ),
					'<strong>' . esc_html( $check['name'] ) . '</strong>'
				);
			}
			echo '</li>';
		}
		echo '</ul>';

		if ( $many ) {
			echo '</details>';
		}

		$this->close_card();
	}

	/**
	 * A tier's rows: check name on the left; trend chips (or "as of N ago"
	 * for a stale row) and the count pill on the right.
	 *
	 * @param list<array{name:string, count:int, new:int, resolved:int, link_tab:string, page:string, as_of:bool, last:int}> $rows From Health_Report::build().
	 * @param string                                                                                                    $tone The tier's tone, for the count pills.
	 */
	private function render_rows( array $rows, string $tone ): void {
		echo '<ul class="lwtv-dash-list lwtv-health__rows">';
		foreach ( $rows as $row ) {
			$url = add_query_arg(
				array(
					'page' => $row['page'],
					'tab'  => 'tab_' . $row['link_tab'],
				),
				admin_url( 'admin.php' )
			);

			// A stored count (no live findings) is outlined, not filled, so it
			// reads as a record rather than a current alarm.
			$pill = 'lwtv-dash-pill lwtv-dash-pill--' . $tone . ( $row['as_of'] ? ' lwtv-dash-pill--stale' : '' );

			echo '<li>';
			echo '<a class="lwtv-dash-list__label" href="' . esc_url( $url ) . '">' . esc_html( $row['name'] ) . '</a>';
			echo '<span class="lwtv-health__figures">';

			if ( $row['as_of'] && $row['last'] ) {
				echo '<span class="lwtv-dash-list__quiet">';
				printf(
					/* translators: %s: human-readable time difference, e.g. "3 days". */
					esc_html__( 'as of %s ago', 'lwtv-underscores' ),
					esc_html( human_time_diff( $row['last'] ) )
				);
				echo '</span>';
			} elseif ( ! $row['as_of'] ) {
				foreach ( Health_Report::trend_chips( $row['new'], $row['resolved'] ) as $chip ) {
					$this->render_chip( $chip['tone'], $chip['label'], 'up' === $chip['direction'] ? 'arrow-up-alt' : 'arrow-down-alt' );
				}
			}

			echo '<span class="' . esc_attr( $pill ) . '">' . esc_html( number_format_i18n( $row['count'] ) ) . '</span>';
			echo '</span></li>';
		}
		echo '</ul>';
	}
}
