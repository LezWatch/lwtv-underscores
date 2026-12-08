<?php
/**
 * Site Pulse dashboard widget.
 *
 * Companion to the "LezWatch.TV Tools" (Data Health) widget: what's happening
 * rather than what's broken. Editors see unread messages and what was added
 * this week; admins also see failed or overdue background jobs and the API
 * routes that are failing.
 *
 * Reading Gravity Forms, WP_Query, Action Scheduler and the API usage report
 * happens here; what
 * to show is decided by the pure LWTV\Admin_Menu\Build\Site_Pulse.
 *
 * @package LWTV
 */

namespace LWTV\_Components;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Admin_Menu\Api_Usage;
use LWTV\Admin_Menu\Build\Api_Known_Consumers;
use LWTV\Admin_Menu\Build\Api_Route_Matcher;
use LWTV\Admin_Menu\Build\Site_Pulse as Pulse;

class Site_Pulse implements Component {

	/**
	 * Action Scheduler groups our background jobs run in.
	 */
	const JOB_GROUPS = array( 'lwtv', 'lwtv_byq' );

	/**
	 * Init.
	 */
	public function init() {
		add_action( 'wp_dashboard_setup', array( $this, 'register' ) );
	}

	/**
	 * Register the widget for editors and up.
	 */
	public function register(): void {
		if ( current_user_can( 'upload_files' ) ) {
			wp_add_dashboard_widget( 'lwtv_site_pulse_widget', __( 'Site Pulse', 'lwtv-underscores' ), array( $this, 'render' ) );
		}
	}

	/**
	 * Echo the widget.
	 */
	public function render(): void {
		echo '<div class="main lwtv-dash lwtv-site-pulse">';

		// upload_files includes Authors; only show the inbox to people who can open the entries.
		if ( class_exists( '\GFAPI' ) && \GFAPI::current_user_can_any( 'gravityforms_view_entries' ) ) {
			$this->render_inbox( Pulse::inbox( $this->forms(), $this->feeds() ) );
		}

		$this->render_added();

		if ( current_user_can( 'manage_options' ) ) {
			$this->render_jobs( $this->job_counts() );
			$this->render_api();
		}

		echo '</div>';
	}

	/**
	 * Gravity Forms with their unread counts.
	 *
	 * @return list<array{id:int,title:string,unread:int,is_active:bool}>
	 */
	private function forms(): array {
		$forms = array();
		foreach ( (array) \GFAPI::get_forms() as $form ) {
			$id      = (int) $form['id'];
			$forms[] = array(
				'id'        => $id,
				'title'     => (string) $form['title'],
				'unread'    => (int) \GFAPI::count_entries(
					$id,
					array(
						'status'        => 'active',
						'field_filters' => array(
							array(
								'key'   => 'is_read',
								'value' => 0,
							),
						),
					)
				),
				'is_active' => ! empty( $form['is_active'] ),
			);
		}
		return $forms;
	}

	/**
	 * Active feed add-on slugs per form ID.
	 *
	 * @return array<int, list<string>>
	 */
	private function feeds(): array {
		$feeds = \GFAPI::get_feeds( null, null, null, true );
		if ( is_wp_error( $feeds ) ) {
			return array();
		}

		$by_form = array();
		foreach ( (array) $feeds as $feed ) {
			$by_form[ (int) $feed['form_id'] ][] = (string) $feed['addon_slug'];
		}
		return $by_form;
	}

	/**
	 * Published posts of a type between two local dates.
	 *
	 * @param string      $post_type Post type.
	 * @param string      $from      Y-m-d, inclusive.
	 * @param string|null $before    Y-m-d, exclusive; null for "until now".
	 */
	private function count_published( string $post_type, string $from, ?string $before ): int {
		// Separate clauses: 'inclusive' applies to both bounds of one clause, which
		// would count a post at exactly midnight on the week-start day in both weeks.
		$range = array(
			array(
				'after'     => $from . ' 00:00:00',
				'inclusive' => true,
			),
		);
		if ( null !== $before ) {
			$range[] = array(
				'before'    => $before . ' 00:00:00',
				'inclusive' => false,
			);
		}

		$query = new \WP_Query(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'date_query'             => $range,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * Open a section card: icon, title and a status pill with text.
	 *
	 * @param string $slug  Section slug, for the heading id.
	 * @param string $icon  Dashicon name, without the `dashicons-` prefix.
	 * @param string $title Section title.
	 * @param string $tone  good, warn, bad or neutral (from Pulse).
	 * @param string $pill  Pill text.
	 */
	private function open_card( string $slug, string $icon, string $title, string $tone, string $pill ): void {
		$id = 'lwtv-pulse-' . $slug;
		echo '<section class="lwtv-dash-card lwtv-dash-card--' . esc_attr( $tone ) . '" aria-labelledby="' . esc_attr( $id ) . '">';
		echo '<header class="lwtv-dash-card__head">';
		echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
		echo '<h3 class="lwtv-dash-card__title" id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h3>';
		echo '<span class="lwtv-dash-pill lwtv-dash-pill--' . esc_attr( $tone ) . '">' . esc_html( $pill ) . '</span>';
		echo '</header><div class="lwtv-dash-card__body">';
	}

	/**
	 * Close a section card.
	 */
	private function close_card(): void {
		echo '</div></section>';
	}

	/**
	 * Unavailable-data pill text, shared by the admin sections.
	 */
	private static function unavailable(): string {
		return __( 'Unavailable', 'lwtv-underscores' );
	}

	/**
	 * Render the unread-messages list.
	 *
	 * @param array{rows: list<array{id:int,title:string,unread:int}>, total:int} $inbox From Pulse::inbox().
	 */
	private function render_inbox( array $inbox ): void {
		$status = Pulse::inbox_status( $inbox );
		$pill   = $status['count'] > 0
			/* translators: %s: number of unread entries */
			? sprintf( _n( '%s unread', '%s unread', $status['count'], 'lwtv-underscores' ), number_format_i18n( $status['count'] ) )
			: __( 'All read', 'lwtv-underscores' );

		$this->open_card( 'inbox', 'email-alt', __( 'Inbox', 'lwtv-underscores' ), $status['tone'], $pill );

		if ( empty( $inbox['rows'] ) ) {
			echo '<p>' . esc_html__( 'No message forms found.', 'lwtv-underscores' ) . '</p>';
			$this->close_card();
			return;
		}

		echo '<ul class="lwtv-dash-list">';
		foreach ( $inbox['rows'] as $row ) {
			echo '<li>';
			if ( $row['unread'] > 0 ) {
				$url = admin_url( 'admin.php?page=gf_entries&id=' . $row['id'] . '&filter=unread' );
				/* translators: %s: number of unread entries */
				$count = sprintf( _n( '%s unread', '%s unread', $row['unread'], 'lwtv-underscores' ), number_format_i18n( $row['unread'] ) );
				echo '<a class="lwtv-dash-list__label" href="' . esc_url( $url ) . '">' . esc_html( $row['title'] ) . '</a>';
				echo '<span class="lwtv-dash-pill lwtv-dash-pill--warn">' . esc_html( $count ) . '</span>';
			} else {
				echo '<span class="lwtv-dash-list__label">' . esc_html( $row['title'] ) . '</span>';
				echo '<span class="lwtv-dash-list__quiet"><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . esc_html__( 'all read', 'lwtv-underscores' ) . '</span>';
			}
			echo '</li>';
		}
		echo '</ul>';
		$this->close_card();
	}

	/**
	 * Render shows/characters/actors added this week vs last week.
	 */
	private function render_added(): void {
		$weeks     = Pulse::week_bounds( current_time( 'Y-m-d' ), (int) get_option( 'start_of_week', 1 ) );
		$this_week = array();
		$last_week = array();
		foreach ( Pulse::TYPES as $type ) {
			$this_week[ $type ] = $this->count_published( 'post_type_' . $type, $weeks['this_start'], null );
			$last_week[ $type ] = $this->count_published( 'post_type_' . $type, $weeks['last_start'], $weeks['this_start'] );
		}

		$labels = array(
			'shows'      => __( 'Shows', 'lwtv-underscores' ),
			'characters' => __( 'Characters', 'lwtv-underscores' ),
			'actors'     => __( 'Actors', 'lwtv-underscores' ),
		);

		$rows  = Pulse::added( $this_week, $last_week );
		$total = array_sum( array_column( $rows, 'this' ) );
		/* translators: %s: number of posts published this week */
		$pill = sprintf( _n( '%s new', '%s new', $total, 'lwtv-underscores' ), number_format_i18n( $total ) );

		$this->open_card( 'added', 'plus-alt', __( 'Added this week', 'lwtv-underscores' ), 'neutral', $pill );
		echo '<div class="lwtv-pulse-tiles">';
		foreach ( $rows as $row ) {
			$tile = Pulse::tile( $row['this'], $row['last'] );
			$url  = admin_url( 'edit.php?post_type=post_type_' . $row['type'] . '&orderby=date&order=desc' );

			switch ( $tile['direction'] ) {
				case 'up':
					$icon = 'arrow-up-alt';
					/* translators: %s: how many more were published than last week */
					$delta = sprintf( _n( '%s more than last week', '%s more than last week', $tile['delta'], 'lwtv-underscores' ), number_format_i18n( $tile['delta'] ) );
					break;
				case 'down':
					$icon = 'arrow-down-alt';
					/* translators: %s: how many fewer were published than last week */
					$delta = sprintf( _n( '%s fewer than last week', '%s fewer than last week', $tile['delta'], 'lwtv-underscores' ), number_format_i18n( $tile['delta'] ) );
					break;
				default:
					$icon  = 'minus';
					$delta = __( 'Same as last week', 'lwtv-underscores' );
			}

			echo '<a class="lwtv-pulse-tile" href="' . esc_url( $url ) . '">';
			echo '<span class="lwtv-pulse-tile__label">' . esc_html( $labels[ $row['type'] ] ) . '</span>';
			echo '<span class="lwtv-pulse-tile__num">' . esc_html( number_format_i18n( $row['this'] ) ) . '</span>';
			echo '<span class="lwtv-pulse-tile__delta lwtv-pulse-tile__delta--' . esc_attr( $tile['direction'] ) . '"><span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $delta ) . '</span>';
			$this->render_bar( __( 'This week', 'lwtv-underscores' ), $row['this'], $tile['this_pct'], '' );
			$this->render_bar( __( 'Last week', 'lwtv-underscores' ), $row['last'], $tile['last_pct'], 'lwtv-pulse-bar__fill--last' );
			echo '</a>';
		}
		echo '</div>';
		$this->close_card();
	}

	/**
	 * One labelled bar inside a tile. The number is printed, so the bar is
	 * decoration for sighted skimming only.
	 *
	 * @param string $label Bar label.
	 * @param int    $count Count shown beside the bar.
	 * @param int    $pct   Bar width, 0-100 (from Pulse::tile()).
	 * @param string $fill_class Extra class for the fill.
	 */
	private function render_bar( string $label, int $count, int $pct, string $fill_class ): void {
		echo '<span class="lwtv-pulse-bar"><span>' . esc_html( $label ) . '</span>';
		echo '<span class="lwtv-pulse-bar__track" aria-hidden="true"><span class="lwtv-pulse-bar__fill ' . esc_attr( $fill_class ) . '" style="width:' . (int) $pct . '%"></span></span>';
		echo '<span class="lwtv-pulse-bar__num">' . esc_html( number_format_i18n( $count ) ) . '</span></span>';
	}

	/**
	 * Background job counts across our Action Scheduler groups.
	 *
	 * Failed = last attempt in the past 7 days. Overdue = still pending more
	 * than an hour after its scheduled time.
	 *
	 * @return array{available: bool, failed: int, overdue: int}
	 */
	private function job_counts(): array {
		if ( ! class_exists( 'ActionScheduler' ) || ! class_exists( 'ActionScheduler_Store' ) ) {
			return array(
				'available' => false,
				'failed'    => 0,
				'overdue'   => 0,
			);
		}

		$store   = \ActionScheduler::store();
		$week    = new \DateTime( '@' . ( time() - 7 * DAY_IN_SECONDS ) );
		$hour    = new \DateTime( '@' . ( time() - HOUR_IN_SECONDS ) );
		$failed  = 0;
		$overdue = 0;

		foreach ( self::JOB_GROUPS as $group ) {
			$failed += (int) $store->query_actions(
				array(
					'group'            => $group,
					'status'           => \ActionScheduler_Store::STATUS_FAILED,
					'modified'         => $week,
					'modified_compare' => '>=',
				),
				'count'
			);

			$overdue += (int) $store->query_actions(
				array(
					'group'        => $group,
					'status'       => \ActionScheduler_Store::STATUS_PENDING,
					'date'         => $hour,
					'date_compare' => '<=',
				),
				'count'
			);
		}

		return array(
			'available' => true,
			'failed'    => $failed,
			'overdue'   => $overdue,
		);
	}

	/**
	 * Render failed / overdue background jobs (admins only; caller checks).
	 *
	 * @param array{available: bool, failed: int, overdue: int} $jobs From job_counts().
	 */
	private function render_jobs( array $jobs ): void {
		$tone = Pulse::jobs_status( $jobs );
		$pill = match ( $tone ) {
			/* translators: %s: number of failed jobs */
			'bad'   => sprintf( _n( '%s failed', '%s failed', $jobs['failed'], 'lwtv-underscores' ), number_format_i18n( $jobs['failed'] ) ),
			/* translators: %s: number of overdue jobs */
			'warn'  => sprintf( _n( '%s overdue', '%s overdue', $jobs['overdue'], 'lwtv-underscores' ), number_format_i18n( $jobs['overdue'] ) ),
			'good'  => __( 'All clear', 'lwtv-underscores' ),
			default => self::unavailable(),
		};

		$this->open_card( 'jobs', 'clock', __( 'Background jobs', 'lwtv-underscores' ), $tone, $pill );

		if ( ! $jobs['available'] ) {
			echo '<p>' . esc_html__( 'Action Scheduler unavailable.', 'lwtv-underscores' ) . '</p>';
			$this->close_card();
			return;
		}

		// The Action Scheduler list can't filter by date or group, so these open
		// every failed / past-due job whose hook matches ours (all start `lwtv_`);
		// the counts are this week's.
		$as_url  = admin_url( 'tools.php?page=action-scheduler' );
		$failed  = add_query_arg(
			array(
				'status' => 'failed',
				's'      => 'lwtv_',
			),
			$as_url
		);
		$pastdue = add_query_arg(
			array(
				'status' => 'past-due',
				's'      => 'lwtv_',
			),
			$as_url
		);

		$cells = array(
			array( $jobs['failed'], 'bad', _n( 'failed this week', 'failed this week', $jobs['failed'], 'lwtv-underscores' ) ),
			array( $jobs['overdue'], 'warn', _n( 'overdue', 'overdue', $jobs['overdue'], 'lwtv-underscores' ) ),
		);

		echo '<div class="lwtv-dash-stats">';
		foreach ( $cells as list( $count, $tone_if_any, $label ) ) {
			$class = $count > 0 ? ' lwtv-dash-stat--' . $tone_if_any : '';
			echo '<div class="lwtv-dash-stat' . esc_attr( $class ) . '"><span class="lwtv-dash-stat__num">' . esc_html( number_format_i18n( $count ) ) . '</span><span class="lwtv-dash-stat__label">' . esc_html( $label ) . '</span></div>';
		}
		echo '</div>';

		echo '<p class="lwtv-dash-links">';
		echo '<a href="' . esc_url( $failed ) . '">' . esc_html__( 'All failed jobs', 'lwtv-underscores' ) . '</a>';
		echo '<a href="' . esc_url( $pastdue ) . '">' . esc_html__( 'Past-due jobs', 'lwtv-underscores' ) . '</a></p>';
		$this->close_card();
	}

	/**
	 * Render the failing API routes (admins only; caller checks).
	 */
	private function render_api(): void {
		/* translators: %d: number of days */
		$title = sprintf( __( 'API: most errors, last %d days', 'lwtv-underscores' ), Api_Usage::RANGE_DAYS );

		// Same arguments as the API Usage page's default view, so the two share a cache and agree.
		$data = Api_Usage::load( (string) Api_Usage::RANGE_DAYS, Api_Known_Consumers::internal_labels( Api_Usage::known_consumers() ) );
		if ( isset( $data['error'] ) || ! isset( $data['report']['routes'] ) ) {
			$this->open_card( 'api', 'rest-api', $title, 'neutral', self::unavailable() );
			echo '<p>' . esc_html__( 'API usage data unavailable.', 'lwtv-underscores' ) . '</p>';
		} else {
			$rows   = Pulse::api( $data['report']['routes'] );
			$status = Pulse::api_status( $rows );
			$pill   = match ( $status['tone'] ) {
				/* translators: %s: number of API routes returning server errors */
				'bad'   => sprintf( _n( '%s route with 5xx', '%s routes with 5xx', $status['count'], 'lwtv-underscores' ), number_format_i18n( $status['count'] ) ),
				'good'  => __( 'All clear', 'lwtv-underscores' ),
				/* translators: %s: number of API routes with many 404s */
				default => sprintf( _n( '%s route with 404s', '%s routes with 404s', count( $rows ), 'lwtv-underscores' ), number_format_i18n( count( $rows ) ) ),
			};

			$this->open_card( 'api', 'rest-api', $title, $status['tone'], $pill );

			if ( empty( $rows ) ) {
				/* translators: %d: number of days */
				echo '<p>' . esc_html( sprintf( __( 'No failing routes in the last %d days.', 'lwtv-underscores' ), Api_Usage::RANGE_DAYS ) ) . '</p>';
			} else {
				echo '<ul class="lwtv-dash-list lwtv-pulse-api">';
				foreach ( $rows as $row ) {
					$chips = Pulse::api_chips( $row );
					echo '<li><code class="lwtv-pulse-api__route">' . esc_html( Api_Route_Matcher::label( $row['route'] ) ) . '</code><span class="lwtv-dash-chips">';
					/* translators: %s: number of 5xx responses */
					$this->render_chip( $chips['s5xx'], sprintf( __( '%s × 5xx', 'lwtv-underscores' ), number_format_i18n( $row['s5xx'] ) ) );
					/* translators: %s: number of 404 responses */
					$this->render_chip( $chips['s404'], sprintf( __( '%s × 404', 'lwtv-underscores' ), number_format_i18n( $row['s404'] ) ) );
					if ( $chips['last_5xx'] ) {
						/* translators: %s: date of the most recent 5xx response */
						$this->render_chip( 'neutral', sprintf( __( 'last 5xx %s', 'lwtv-underscores' ), $row['last_5xx'] ) );
					}
					echo '</span></li>';
				}
				echo '</ul>';
			}
		}

		echo '<a href="' . esc_url( admin_url( 'admin.php?page=lwtv_api_usage' ) ) . '" class="button button-secondary lwtv-dash-button">' . esc_html__( 'Go to API Usage', 'lwtv-underscores' ) . '</a>';
		$this->close_card();
	}

	/**
	 * One chip.
	 *
	 * @param string $tone Tone from Pulse::api_chips().
	 * @param string $text Chip text.
	 */
	private function render_chip( string $tone, string $text ): void {
		echo '<span class="lwtv-dash-chip lwtv-dash-chip--' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
	}
}
