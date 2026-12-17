<?php
/**
 * Name: Meilisearch
 * Description: Boots Meilisearch once it is configured.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Meilisearch {

	private Config $config;
	private Client $client;
	private Indexes $indexes;

	/**
	 * @param Config $config Connection settings; must be configured.
	 */
	public function __construct( Config $config ) {
		$this->config  = $config;
		$this->client  = new Client( $config );
		$this->indexes = new Indexes( $this->client, $config );
	}

	/**
	 * Register the sync hooks, the Search admin menu and its pages.
	 *
	 * Menu order (Settings, Synonyms, MS Logs, Compare, Analytics) comes from each
	 * page's admin_menu priority (20, 21, 22, 23, 24), not from the order
	 * they're registered here.
	 *
	 * @return void
	 */
	public function register(): void {
		( new Sync( $this->indexes ) )->register();
		( new Admin_Notice( $this->indexes ) )->register();

		$settings_page = new Search_Settings_Page();
		( new Search_Menu( $settings_page ) )->register();
		$settings_page->register();
		( new Search_Rules_Page() )->register();
		( new Search_Logs_Page() )->register();

		$index_settings = new Index_Settings_Store();
		$store          = new Search_Rules_Store( $this->indexes, $this->client, $index_settings );
		( new Search_Rules_Rest( $store, $this->indexes, $this->client ) )->register();

		$typo = new Typo_Store( $index_settings );
		$jobs = new Index_Jobs( $this->indexes, $this->client, new Reindexer( $this->client, $store, $typo, $index_settings ) );
		$jobs->register();
		( new Search_Settings_Rest( $this->config, $this->client, $this->indexes, new Search_Settings_Store(), $store, $jobs, $typo, $index_settings ) )->register();
		( new Typo_Rest( $this->indexes, $typo, $jobs ) )->register();
		( new Dictionary_Rest( $this->indexes, $store, $jobs ) )->register();
		( new Index_Settings_Rest( $this->indexes, $index_settings, $jobs ) )->register();

		( new Compare_Page( $this->config, $this->indexes ) )->register();

		// Search analytics: the log table and the other-names mask list.
		add_action( 'admin_init', array( Search_Log_Store::class, 'maybe_install' ) );
		add_action( 'admin_init', array( Search_Log_Dismissals::class, 'maybe_install' ) );
		Search_Log_Masks::register();
		( new Search_Log_Endpoint() )->register();
		( new Search_Analytics_Page() )->register();

		// Station and identity results for the modal, the sidebar and the results page (#847, #862).
		Term_Lookup::register();
	}

	/**
	 * Every index.
	 *
	 * @return Indexes
	 */
	public function indexes(): Indexes {
		return $this->indexes;
	}
}
