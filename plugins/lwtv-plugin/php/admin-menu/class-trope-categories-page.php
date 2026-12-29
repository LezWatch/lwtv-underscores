<?php
/**
 * Trope Categories: every trope's category on one screen (#910).
 *
 * Read-only. Categories change on the trope's own edit screen, which only
 * administrators can do (#907) and which queues the rescore (#909). Anyone
 * who can manage trope terms can see this page; the link to each trope says
 * "Edit" for administrators and "View" for everyone else.
 *
 * The rows come from Admin_Menu\Build\Trope_Category_Report (pure,
 * unit-tested). This class keeps the WordPress half: the query, links and
 * labels. See docs/scoring/show-score.md#where-the-categories-come-from.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Admin_Menu\Build\Trope_Category_Report;
use LWTV\CPTs\Shows as CPT_Shows;
use LWTV\CPTs\Shows\Scoring\Trope_Categories;

class Trope_Categories_Page {

	const SLUG = 'lwtv_trope_categories';

	/**
	 * Who can see the page: anyone who can manage trope terms (editors up).
	 */
	const CAPABILITY = 'manage_categories';

	/**
	 * Who can change a category, matching ACF::keep_trope_category().
	 */
	const EDIT_CAPABILITY = 'activate_plugins';

	/**
	 * Query arg for the category filter. Read-only, so no nonce.
	 */
	const FILTER_ARG = 'category';

	/**
	 * Add the submenu under LezWatch.TV. Called from Admin_Menu.
	 *
	 * @return void
	 */
	public function init(): void {
		$title = __( 'Trope Categories', 'lwtv-underscores' );
		add_submenu_page( 'lwtv', $title, $title, self::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/**
	 * Page content.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'lwtv-underscores' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$filter = isset( $_GET[ self::FILTER_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER_ARG ] ) ) : Trope_Category_Report::ALL;
		$report = Trope_Category_Report::build( $this->terms(), $filter );
		$view   = $this->view( $report );

		include __DIR__ . '/templates/trope-categories.php';
	}

	/**
	 * Every trope with its raw stored category, in one query.
	 *
	 * Newest meta row first, so the oldest wins if a term ever has two,
	 * matching Trope_Category_Store::map() and get_term_meta( ..., true ).
	 *
	 * @return list<array{term_id: int, name: string, slug: string, count: int, stored: ?string}>
	 */
	private function terms(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one admin page view.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, tt.count, tm.meta_value
				FROM {$wpdb->term_taxonomy} tt
				INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				LEFT JOIN {$wpdb->termmeta} tm ON tm.term_id = tt.term_id AND tm.meta_key = %s
				WHERE tt.taxonomy = %s
				ORDER BY tm.meta_id DESC",
				Trope_Categories::META_KEY,
				'lez_tropes'
			),
			ARRAY_A
		);

		$terms = array();
		foreach ( (array) $rows as $row ) {
			$terms[ (int) $row['term_id'] ] = array(
				'term_id' => (int) $row['term_id'],
				'name'    => (string) $row['name'],
				'slug'    => (string) $row['slug'],
				'count'   => (int) $row['count'],
				'stored'  => null === $row['meta_value'] ? null : (string) $row['meta_value'],
			);
		}

		return array_values( $terms );
	}

	/**
	 * Everything the template prints, already labelled and linked.
	 *
	 * @param array{filter: string, totals: array<string, int>, gaps: int, rows: list<array{term_id: int, name: string, slug: string, count: int, category: string, source: string, gap: bool, own_rule: ?string}>} $report Trope_Category_Report::build() output.
	 * @return array{filters: list<array{label: string, url: string, current: bool}>, summary: string, link_label: string, rows: list<array<string, mixed>>}
	 */
	private function view( array $report ): array {
		$labels = self::category_labels();
		$base   = admin_url( 'admin.php?page=' . self::SLUG );

		$filters = array();
		foreach ( array( Trope_Category_Report::ALL => __( 'All', 'lwtv-underscores' ) ) + $labels as $key => $label ) {
			$filters[] = array(
				/* translators: 1: category name, 2: number of tropes. */
				'label'   => sprintf( __( '%1$s (%2$d)', 'lwtv-underscores' ), $label, $report['totals'][ $key ] ?? 0 ),
				'url'     => Trope_Category_Report::ALL === $key ? $base : add_query_arg( self::FILTER_ARG, $key, $base ),
				'current' => $report['filter'] === $key,
			);
		}

		$can_edit = current_user_can( self::EDIT_CAPABILITY );
		$rules    = self::own_rule_labels();
		$rows     = array();

		foreach ( $report['rows'] as $row ) {
			$rows[] = array(
				'name'     => $row['name'],
				'slug'     => $row['slug'],
				'category' => $labels[ $row['category'] ] ?? $row['category'],
				'shows'    => number_format_i18n( $row['count'] ),
				'source'   => 'stored' === $row['source'] ? __( 'Stored', 'lwtv-underscores' ) : __( 'Default', 'lwtv-underscores' ),
				'gap'      => $row['gap'],
				'own_rule' => null === $row['own_rule'] ? '' : ( $rules[ $row['own_rule'] ] ?? '' ),
				'edit_url' => get_edit_term_link( $row['term_id'], 'lez_tropes', CPT_Shows::SLUG ),
			);
		}

		return array(
			'filters'    => $filters,
			'summary'    => sprintf(
				/* translators: 1: number of N/A tropes flagged, 2: show threshold. */
				_n(
					'%1$d trope on N/A is used by %2$d or more shows and probably needs a category.',
					'%1$d tropes on N/A are used by %2$d or more shows and probably need a category.',
					$report['gaps'],
					'lwtv-underscores'
				),
				$report['gaps'],
				Trope_Category_Report::GAP_THRESHOLD
			),
			'link_label' => $can_edit ? __( 'Edit', 'lwtv-underscores' ) : __( 'View', 'lwtv-underscores' ),
			'rows'       => $rows,
		);
	}

	/**
	 * Category display names, in Trope_Categories::CATEGORIES order.
	 *
	 * @return array<string, string>
	 */
	private static function category_labels(): array {
		return array(
			'good'  => __( 'Good', 'lwtv-underscores' ),
			'bad'   => __( 'Bad', 'lwtv-underscores' ),
			'maybe' => __( 'Maybe', 'lwtv-underscores' ),
			'ploy'  => __( 'Ploy', 'lwtv-underscores' ),
			'na'    => __( 'N/A', 'lwtv-underscores' ),
		);
	}

	/**
	 * What each own-rule slug does beyond its category.
	 *
	 * @return array<string, string>
	 */
	private static function own_rule_labels(): array {
		return array(
			'death' => __( 'Own rule: not tallied; cuts the trope score by a third (a quarter with Happy Ending), unless the show overrides it', 'lwtv-underscores' ),
			'happy' => __( 'Own rule: also softens the Bury Your Queers cut', 'lwtv-underscores' ),
			'none'  => __( 'Own rule: the show scores as having no tropes', 'lwtv-underscores' ),
		);
	}
}
