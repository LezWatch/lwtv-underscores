<?php
/**
 * WP CLI.
 *
 * We have WP-CLI commands. We use them. Now they're organized.
 *
 * @since 2.0
 */

namespace LWTV\_Components;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WP_CLI implements Component {

	public function init(): void {
		// Null
	}

	/**
	 * Constructor. Wraps around CLI.
	 */
	public function __construct() {
		if ( ! defined( 'WP_CLI' ) || false === WP_CLI ) {
			return;
		}

		// CLI Commands Loader.
		$cli_loader = array(
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-api-docs.php' ),  // wp lwtv API-DOCS [--namespace] [--include-private] [--output]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-audit.php' ),     // wp lwtv AUDIT [shows|show <id>|actors|actor <id>]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-cache.php' ),     // wp lwtv CACHE [check|verify]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-calc.php' ),      // wp lwtv CALC [ID]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-check.php' ),     // wp lwtv CHECK [queerchars|wiki] [id]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-debug.php' ),     // wp lwtv DEBUG
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-debug-log.php' ), // wp lwtv DEBUG-LOG [tail|status|topics|rotate|clear]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-docs.php' ),      // wp lwtv DOCS [data-architecture]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-dupes.php' ),     // wp lwtv DUPES
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-generate.php' ),  // wp lwtv GENERATE [otd|tvmaze]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-imdb.php' ),      // wp lwtv IMDB [status|verify|list]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-links.php' ),     // wp lwtv LINKS [rebuild|diff|purge-shadow]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-meili.php' ),     // wp lwtv MEILI [status|settings|reindex|sync]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-migrate.php' ),   // wp lwtv MIGRATE [type] [subtype]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-namekeys.php' ), // wp lwtv NAMEKEYS [backfill]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-scheduler.php' ), // wp lwtv SCHEDULER [missed|tmdb] [status]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-score-preview.php' ), // wp lwtv SCORE-PREVIEW [ID|--all]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-sweep.php' ),     // wp lwtv SWEEP-DEATH
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-tmdb.php' ),      // wp lwtv TMDB [status|backfill]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-triage.php' ),    // wp lwtv TRIAGE <entry_id> [--now] [--force]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-tvmaze.php' ),    // wp lwtv TVMAZE [status|backfill]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-viewerscore.php' ), // wp lwtv VIEWER-SCORE [pull|status]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-waystowatch.php' ), // wp lwtv WAYSTOWATCH [hosts|enrich|forget]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-watchproviders.php' ), // wp lwtv WATCHPROVIDERS [status|refresh]
			sprintf( '%s/%s', dirname( __DIR__, 1 ) . '/wp-cli/', 'cli-wikidata.php' ),  // wp lwtv WIKIDATA [status|backfill|actor <id>]
		);

		foreach ( $cli_loader as $path_to_command ) {
			if ( file_exists( $path_to_command ) ) {
				require_once $path_to_command; //phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
			}
		}

		$args = array(
			'shortdesc' => 'Useful commands for LezWatch.TV.',
			'longdesc'  => 'Useful commands for LezWatch.TV.',
		);

		\WP_CLI::add_command( 'lwtv', 'WP_CLI', $args );
	}
}
