<?php
/*
 * WP CLI Commands for generating admin documentation from the code.
 *
 * READ ONLY. Writes a file (or stdout) and nothing else: no meta, no options.
 */

// Bail if directly accessed
if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_CLI' ) ) {
	die();
}

use LWTV\Docs\Data_Architecture;

/**
 * LezWatch.TV commands that generate the admin docs.
 */
class WP_CLI_LWTV_Docs {

	/**
	 * Generate the Data Architecture page from the ACF field groups.
	 *
	 * Reads plugins/lwtv-plugin/acf-json/ and the registered taxonomies, and
	 * writes Markdown in the layout of the docs.lezwatchtv.com pages. With
	 * --since, the Notes section lists what changed in the field groups since
	 * that git ref. Possible renames are listed separately for a person to
	 * confirm before publishing.
	 *
	 * ## OPTIONS
	 *
	 * [--since=<ref>]
	 * : Git ref (branch, tag or commit) to compare against for the changelog.
	 * Needs a git checkout, so run it on a dev site, not production.
	 *
	 * [--title=<title>]
	 * : Page title, e.g. v26.
	 * ---
	 * default: vNext
	 * ---
	 *
	 * [--date=<text>]
	 * : Line under the title. Defaults to this month, e.g. "December 2026".
	 *
	 * [--output=<file>]
	 * : Write to this file instead of stdout.
	 *
	 * ## EXAMPLES
	 *
	 *    wp lwtv docs data-architecture --since=release/8.1.4 --title=v26 --output=v26.md
	 *
	 * @subcommand data-architecture
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Options.
	 */
	public function data_architecture( $args, $assoc_args ) {
		try {
			$markdown = Data_Architecture::render(
				array(
					'version' => \WP_CLI\Utils\get_flag_value( $assoc_args, 'title', 'vNext' ),
					'date'    => \WP_CLI\Utils\get_flag_value( $assoc_args, 'date', wp_date( 'F Y' ) ),
					'since'   => \WP_CLI\Utils\get_flag_value( $assoc_args, 'since', '' ),
				)
			);
		} catch ( \RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
			return;
		}

		$output = \WP_CLI\Utils\get_flag_value( $assoc_args, 'output', '' );
		if ( '' === $output ) {
			WP_CLI::line( $markdown );
			return;
		}

		if ( false === file_put_contents( $output, $markdown ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI writing a local file the person named.
			WP_CLI::error( sprintf( 'Could not write %s.', $output ) );
		}
		WP_CLI::success( sprintf( 'Wrote %s.', $output ) );
	}
}

\WP_CLI::add_command( 'lwtv docs', 'WP_CLI_LWTV_Docs' );
