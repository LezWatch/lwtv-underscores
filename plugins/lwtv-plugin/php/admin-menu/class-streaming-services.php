<?php
/**
 * Streaming Services: what the companion app shows for where to watch.
 *
 * Lists every service in the app's availability response, the TMDB providers
 * grouped into it and how each got there, so an editor can spot a wrong
 * grouping. Read-only: fixes happen on the Ways to Watch term's TMDB provider
 * IDs field, which this page links to.
 *
 * The rows come from Rest_API\Build\Service_Report (pure, unit-tested). This
 * class keeps the WordPress half: the cached JSON, the terms, links and labels.
 * See docs/architecture/app-api.md#streaming-services-page.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\CPTs\Shows as CPT_Shows;
use LWTV\Rest_API\App_JSON;
use LWTV\Rest_API\Build\Service_Map;
use LWTV\Rest_API\Build\Service_Report;

class Streaming_Services {

	const SLUG       = 'lwtv_pwa_services';
	const CAPABILITY = Pwa_Menu::CAPABILITY;

	/**
	 * Query arg for the flagged-only view. Read-only, so no nonce.
	 */
	const FILTER_ARG = 'flagged';

	/**
	 * Add the submenu with the parent's slug, so the first item reads
	 * "Streaming Services" rather than repeating the menu name.
	 *
	 * @return void
	 */
	public function init(): void {
		$title = __( 'Streaming Services', 'lwtv-underscores' );
		add_submenu_page( Pwa_Menu::PARENT, $title, $title, self::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Page content.
	 *
	 * Decoding the availability JSON adds about 67 MB, and on a cold cache the
	 * build adds about 131 MB first. That's fine here and nowhere else: never
	 * call this outside the admin page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'lwtv-underscores' ) );
		}

		$app     = new App_JSON();
		$payload = json_decode( $app->availability_json(), true );
		$view    = array( 'error' => ! is_array( $payload ) );

		if ( is_array( $payload ) ) {
			$report = Service_Report::build( $payload, $app->service_overrides(), $app->override_terms() );
			unset( $payload );

			$view = array_merge( $view, $this->view( $report ) );
		}

		include __DIR__ . '/templates/streaming-services.php';
	}

	/**
	 * Everything the template prints, already labelled and linked.
	 *
	 * @param array{generated_at: string, totals: array{services: int, providers: int, regions: int, unassigned: int, stale: int}, rows: list<array{slug: string, name: string, shows: int, regions: int, term_id: ?int, flags: list<string>, providers: list<array{id: int, name: string, reason: string, reseller: bool, stale: bool}>}>} $report Service_Report::build() output.
	 *
	 * @return array<string, mixed>
	 */
	private function view( array $report ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view filter.
		$filter       = $_GET[ self::FILTER_ARG ] ?? 0;
		$flagged_only = is_scalar( $filter ) && 1 === absint( wp_unslash( $filter ) );

		$all     = array();
		$flagged = array();
		foreach ( $report['rows'] as $row ) {
			$item  = $this->row( $row );
			$all[] = $item;

			if ( self::is_flagged( $row['flags'] ) ) {
				$flagged[] = $item;
			}
		}

		$generated = strtotime( $report['generated_at'] );
		$totals    = $report['totals'];

		$summary = sprintf(
			/* translators: 1: number of services, 2: number of providers, 3: number of regions, 4: date and time the data was built */
			__( '%1$s services · %2$s providers · %3$s regions · data as of %4$s', 'lwtv-underscores' ),
			number_format_i18n( $totals['services'] ),
			number_format_i18n( $totals['providers'] ),
			number_format_i18n( $totals['regions'] ),
			false === $generated ? '—' : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $generated )
		);

		if ( $totals['unassigned'] > 0 ) {
			$summary .= ' · ' . sprintf(
				/* translators: %s: number of providers */
				_n( '%s provider without a service', '%s providers without a service', $totals['unassigned'], 'lwtv-underscores' ),
				number_format_i18n( $totals['unassigned'] )
			);
		}

		$base = admin_url( 'admin.php?page=' . self::SLUG );

		$stale = '';
		if ( $totals['stale'] > 0 ) {
			$stale = sprintf(
				/* translators: %s: number of providers */
				_n(
					'%s provider is grouped differently by the Ways to Watch terms than in the app’s cached data. The app catches up when its cache rebuilds: the next time a Ways to Watch term is saved, or within a day.',
					'%s providers are grouped differently by the Ways to Watch terms than in the app’s cached data. The app catches up when its cache rebuilds: the next time a Ways to Watch term is saved, or within a day.',
					$totals['stale'],
					'lwtv-underscores'
				),
				number_format_i18n( $totals['stale'] )
			);
		}

		return array(
			'summary'      => $summary,
			'stale'        => $stale,
			'flagged_only' => $flagged_only,
			'rows'         => $flagged_only ? $flagged : $all,
			'filters'      => array(
				array(
					'label'   => sprintf(
						/* translators: %s: number of services */
						__( 'All (%s)', 'lwtv-underscores' ),
						number_format_i18n( count( $all ) )
					),
					'url'     => $base,
					'current' => ! $flagged_only,
				),
				array(
					'label'   => sprintf(
						/* translators: %s: number of services */
						__( 'Flagged (%s)', 'lwtv-underscores' ),
						number_format_i18n( count( $flagged ) )
					),
					'url'     => add_query_arg( self::FILTER_ARG, 1, $base ),
					'current' => $flagged_only,
				),
			),
		);
	}

	/**
	 * Whether a row needs a look. "No term" alone is the normal state for an
	 * automatic service, so it doesn't count.
	 *
	 * @param list<string> $flags Row flags.
	 *
	 * @return bool
	 */
	private static function is_flagged( array $flags ): bool {
		return array() !== array_diff( $flags, array( Service_Report::FLAG_NO_TERM ) );
	}

	/**
	 * One table row, labelled and linked.
	 *
	 * @param array{slug: string, name: string, shows: int, regions: int, term_id: ?int, flags: list<string>, providers: list<array{id: int, name: string, reason: string, reseller: bool, stale: bool}>} $row Report row.
	 *
	 * @return array<string, mixed>
	 */
	private function row( array $row ): array {
		$reasons = array(
			Service_Map::REASON_OVERRIDE  => __( 'editor override', 'lwtv-underscores' ),
			Service_Map::REASON_AD_TIER   => __( 'ad tier', 'lwtv-underscores' ),
			Service_Map::REASON_AUTOMATIC => __( 'automatic', 'lwtv-underscores' ),
		);
		$flags   = array(
			Service_Report::FLAG_FALLBACK      => __( 'fallback slug', 'lwtv-underscores' ),
			Service_Report::FLAG_TERM_FALLBACK => __( 'term fallback slug', 'lwtv-underscores' ),
			Service_Report::FLAG_COLLISION     => __( 'name collision', 'lwtv-underscores' ),
			Service_Report::FLAG_NO_TERM       => __( 'no term', 'lwtv-underscores' ),
		);

		$providers = array();
		foreach ( $row['providers'] as $provider ) {
			$how = $reasons[ $provider['reason'] ] ?? $provider['reason'];
			if ( $provider['reseller'] ) {
				$how .= ', ' . __( 'reseller', 'lwtv-underscores' );
			}
			if ( $provider['stale'] ) {
				$how .= ' ' . __( '(not in the app yet)', 'lwtv-underscores' );
			}

			$providers[] = sprintf( '%1$s (%2$d) — %3$s', $provider['name'], $provider['id'], $how );
		}

		$term_url = null;
		if ( null !== $row['term_id'] ) {
			$link     = get_edit_term_link( $row['term_id'], App_JSON::AVAILABILITY_TAXONOMY, CPT_Shows::SLUG );
			$term_url = is_string( $link ) ? $link : null;
		}

		return array(
			'name'      => $row['name'],
			'slug'      => $row['slug'],
			'shows'     => number_format_i18n( $row['shows'] ),
			'regions'   => number_format_i18n( $row['regions'] ),
			'flags'     => array_map(
				static function ( $flag ) use ( $flags ) {
					return array(
						'key'   => $flag,
						'label' => $flags[ $flag ] ?? $flag,
					);
				},
				$row['flags']
			),
			'providers' => $providers,
			'term_url'  => $term_url,
			'find_url'  => add_query_arg(
				array(
					'taxonomy'  => App_JSON::AVAILABILITY_TAXONOMY,
					'post_type' => CPT_Shows::SLUG,
					's'         => rawurlencode( $row['name'] ),
				),
				admin_url( 'edit-tags.php' )
			),
		);
	}
}
