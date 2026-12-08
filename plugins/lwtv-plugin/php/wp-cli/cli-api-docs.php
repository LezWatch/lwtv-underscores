<?php
/*
 * WP CLI Commands for LezWatch.TV
 *
 * Dumps the lwtv/* REST API as an OpenAPI 3.1 document, built from the args
 * and schemas the routes declare. See docs/architecture/rest-api-reference.md.
 */

// Bail if directly accessed
if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_CLI' ) ) {
	die();
}

use LWTV\Rest_API\Build\OpenAPI;

/**
 * Generate the LezWatch.TV REST API reference.
 */
class WP_CLI_LWTV_Api_Docs {

	/**
	 * Print or save the OpenAPI 3.1 reference for the lwtv REST API.
	 *
	 * Only public routes are included unless --include-private is given. A
	 * route counts as public when every endpoint's permission_callback is
	 * __return_true and it is listed in the REST index.
	 *
	 * ## OPTIONS
	 *
	 * [--namespace=<namespace>]
	 * : Only this namespace, e.g. lwtv/v1. Default: every lwtv/* namespace.
	 *
	 * [--include-private]
	 * : Include admin routes too, marked x-lwtv-private.
	 *
	 * [--output=<file>]
	 * : Write to this file instead of standard output.
	 *
	 * [--server=<url>]
	 * : Base URL written to servers[0].url. Default: this site's REST URL, so
	 * a local or staging run says so. Pass the live one when building docs, e.g.
	 * https://lezwatchtv.com/wp-json
	 *
	 * ## EXAMPLES
	 *
	 *     wp lwtv api-docs > openapi.json
	 *     wp lwtv api-docs --server=https://lezwatchtv.com/wp-json --output=openapi.json
	 *     wp lwtv api-docs --namespace=lwtv/v1 --output=lwtv-v1.json
	 *     wp lwtv api-docs --include-private
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Flags.
	 */
	public function __invoke( $args, $assoc_args = array() ) {
		$namespace       = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'namespace', '' );
		$include_private = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'include-private', false );
		$output          = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'output', '' );
		$server          = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'server', '' );

		$document = OpenAPI::build(
			$this->routes( $namespace ),
			array(
				'title'       => 'LezWatch.TV API',
				'version'     => (string) ( ( defined( 'LWTV_THEME_VERSION' ) && is_array( LWTV_THEME_VERSION ) ) ? ( LWTV_THEME_VERSION['lwtv-underscores'] ?? '' ) : '' ),
				'server'      => untrailingslashit( '' !== $server ? esc_url_raw( $server ) : rest_url() ),
				'tags'        => $this->tags(),
				'groups'      => $this->groups(),
				'description' => 'Data about queer female, non-binary and transgender characters on TV, and the shows and actors they belong to. No API key is needed. Responses are JSON; an object keyed by slug, ID or year is sent as an empty array ([]) when it has no entries, and some counts arrive as strings (the schemas say which).',
			),
			$include_private
		);

		$json = wp_json_encode( $document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			\WP_CLI::error( 'Could not encode the reference as JSON.' );
		}

		if ( '' === $output ) {
			\WP_CLI::line( $json );
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI writes a local file the operator named.
		if ( false === file_put_contents( $output, $json . "\n" ) ) {
			\WP_CLI::error( 'Could not write ' . $output . '.' );
		}
		\WP_CLI::success( sprintf( 'Wrote %d paths to %s.', count( $document['paths'] ), $output ) );
	}

	/**
	 * Sidebar names for each tag. A tag is the first path segment after the
	 * namespace; one missing here still renders, with its slug title-cased.
	 *
	 * @return array<string, array{name:string, description?:string}>
	 */
	private function tags(): array {
		return array(
			'export'        => array( 'name' => 'Export' ),
			'on-this-day'   => array( 'name' => 'On This Day' ),
			'of-the-day'    => array( 'name' => '… Of The Day' ),
			'last-death'    => array( 'name' => 'Last Death' ),
			'what-happened' => array( 'name' => 'What Happened' ),
			'whats-on'      => array( 'name' => 'What’s On' ),
			'stats'         => array( 'name' => 'Stats' ),
			'this-year'     => array( 'name' => 'This Year' ),
			'imdb'          => array( 'name' => 'IMDb' ),
			'wikidata'      => array( 'name' => 'Wikidata' ),
			'list'          => array( 'name' => 'Lists' ),
			'when-died'     => array( 'name' => 'When Died' ),
			'app'           => array( 'name' => 'App' ),
		);
	}

	/**
	 * Sidebar groups, in order. Any tag not listed lands in "Other".
	 *
	 * @return array<int, array{name:string, tags:string[]}>
	 */
	private function groups(): array {
		return array(
			array(
				'name' => 'Global Endpoints',
				'tags' => array( 'export', 'on-this-day', 'of-the-day', 'last-death', 'what-happened', 'whats-on' ),
			),
			array(
				'name' => 'Statistics',
				'tags' => array( 'stats', 'this-year' ),
			),
		);
	}

	/**
	 * Route descriptors for OpenAPI::build(), read off the REST server.
	 *
	 * @param string $only_namespace Limit to one namespace ('' for every lwtv/*).
	 * @return array
	 */
	private function routes( string $only_namespace ): array {
		$server      = rest_get_server();
		$descriptors = array();

		foreach ( $server->get_routes() as $route => $handlers ) {
			$options   = $server->get_route_options( $route );
			$namespace = (string) ( $options['namespace'] ?? '' );
			if ( ! str_starts_with( $namespace, 'lwtv/' ) ) {
				continue;
			}
			if ( '' !== $only_namespace && $namespace !== $only_namespace ) {
				continue;
			}

			$public    = true;
			$endpoints = array();
			foreach ( $handlers as $handler ) {
				if ( '__return_true' !== ( $handler['permission_callback'] ?? null ) || empty( $handler['show_in_index'] ) ) {
					$public = false;
				}
				$endpoints[] = array(
					'methods' => array_keys( array_filter( (array) $handler['methods'] ) ),
					'args'    => (array) ( $handler['args'] ?? array() ),
				);
			}

			$descriptor = array(
				'route'     => $route,
				'namespace' => $namespace,
				'public'    => $public,
				'endpoints' => $endpoints,
			);
			if ( isset( $options['schema'] ) && is_callable( $options['schema'] ) ) {
				$descriptor['schema'] = (array) call_user_func( $options['schema'] );
			}
			$descriptors[] = $descriptor;
		}

		return $descriptors;
	}
}

\WP_CLI::add_command( 'lwtv api-docs', 'WP_CLI_LWTV_Api_Docs' );
