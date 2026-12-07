<?php
/**
 * Name: Search Analytics Page
 * Description: Search > Analytics, the report on what visitors search for.
 *
 * Admins only. Listed after Compare. The page is a screen of the Search admin
 * app (the `admin/` npm workspace, built by `npm run build:workspace`) that
 * talks to Search_Analytics_Rest. This class adds the submenu item, prints the
 * mount point, loads the build on its own screen, registers the REST routes and
 * serves the CSV download through admin-post.php, so the browser saves it as a
 * file.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\_Components\Meilisearch;
use LWTV\Meilisearch\Build\Search_Log_Csv;
use LWTV\Meilisearch\Build\Search_Log_Range;

class Search_Analytics_Page {

	const SLUG       = 'lwtv_meili_analytics';
	const CAPABILITY = 'manage_options';
	const CSV_ACTION = 'lwtv_search_log_csv';

	/**
	 * Rows read per query while streaming the CSV.
	 */
	const CSV_CHUNK = 5000;

	/**
	 * Hook suffix of the page, set when the menu item is added.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Register the hooks. After Compare (23), so Analytics is listed last.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 24 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_' . self::CSV_ACTION, array( $this, 'download_csv' ) );
		( new Search_Analytics_Rest() )->register();
	}

	/**
	 * Add the page under the Search menu, labelled Analytics.
	 *
	 * @return void
	 */
	public function admin_menu(): void {
		$hook = add_submenu_page( Search_Menu::PARENT, __( 'Search Analytics', 'lwtv-underscores' ), __( 'Analytics', 'lwtv-underscores' ), self::CAPABILITY, self::SLUG, array( $this, 'render' ) );

		$this->hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Load the app on this page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( '' === $this->hook || $hook_suffix !== $this->hook || ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$loaded = Admin_App::enqueue(
			'lwtvMeiliAnalytics',
			array(
				'restPath'   => Meilisearch::API_VERSION . Search_Analytics_Rest::ROUTE,
				// The JS appends &range=. Not wp_nonce_url(): its &amp; would reach the browser as-is in JSON.
				'csvUrl'     => add_query_arg(
					array(
						'action'   => self::CSV_ACTION,
						'_wpnonce' => wp_create_nonce( self::CSV_ACTION ),
					),
					admin_url( 'admin-post.php' )
				),
				'rulesUrl'   => admin_url( 'admin.php?page=' . Search_Rules_Page::SLUG ),
				'compareUrl' => admin_url( 'admin.php?page=' . Compare_Page::SLUG ),
				// The JS appends &s=<term>: every status, so a draft or a trashed show turns up too.
				'showsUrl'   => admin_url( 'edit.php?post_type=post_type_shows&post_status=all' ),
				'dismissals' => Meilisearch::API_VERSION . Search_Analytics_Rest::DISMISSALS_ROUTE,
				'ranges'     => Search_Log_Range::DAYS,
			)
		);
		if ( ! $loaded ) {
			add_action( 'admin_notices', array( Admin_App::class, 'missing_build_notice' ) );
		}
	}

	/**
	 * The mount point for the app.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Search Analytics', 'lwtv-underscores' ); ?></h1>
			<div id="lwtv-meili-analytics-root"></div>
			<noscript><p><?php esc_html_e( 'The Search Analytics page needs JavaScript.', 'lwtv-underscores' ); ?></p></noscript>
		</div>
		<?php
	}

	/**
	 * admin-post.php: every logged search in the range, as a CSV file.
	 *
	 * Times are in site time. Terms a spreadsheet would read as a formula are
	 * defused by Search_Log_Csv.
	 *
	 * @return void
	 */
	public function download_csv(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to download the search log.', 'lwtv-underscores' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CSV_ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked by check_admin_referer() above.
		$raw    = isset( $_GET['range'] ) ? sanitize_text_field( wp_unslash( $_GET['range'] ) ) : null;
		$days   = Search_Log_Range::days( $raw );
		$bounds = Search_Log_Range::bounds( $days, time(), wp_timezone() );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=search-log-' . $days . 'd-' . wp_date( 'Ymd' ) . '.csv' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming to the response, not the file system.
		$out = fopen( 'php://output', 'w' );
		if ( false !== $out ) {
			fputcsv( $out, Search_Log_Csv::HEADER, ',', '"', '' );

			// A chunk at a time, so a busy 90 days never sits in memory whole.
			$after = 0;
			do {
				$chunk = Search_Log_Store::csv( $bounds['start'], $bounds['end'], $after, self::CSV_CHUNK );
				foreach ( Search_Log_Csv::rows( $chunk, wp_timezone(), false ) as $row ) {
					fputcsv( $out, $row, ',', '"', '' );
				}
				$got   = count( $chunk );
				$last  = end( $chunk );
				$after = is_array( $last ) ? (int) ( $last['id'] ?? 0 ) : 0;
				flush();
			} while ( self::CSV_CHUNK === $got && $after > 0 );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See fopen() above.
			fclose( $out );
		}
		exit;
	}
}
