<?php
/**
 * Unit tests for the OpenAPI reference builder.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\OpenAPI;

class OpenApiTest extends TestCase {

	private function info(): array {
		return array(
			'title'   => 'LezWatch.TV API',
			'version' => '8.1.4',
			'server'  => 'https://lezwatchtv.com/wp-json',
		);
	}

	private function stats_route( bool $is_public = true ): array {
		return array(
			'route'     => '/lwtv/v1/stats/(?P<type>[a-zA-Z.\-]+)',
			'namespace' => 'lwtv/v1',
			'public'    => $is_public,
			'schema'    => array(
				'$schema'     => 'http://json-schema.org/draft-04/schema#',
				'title'       => 'Statistics',
				'description' => 'Counts for one group.',
				'type'        => 'object',
				'properties'  => array(
					'total' => array(
						'type'     => 'integer',
						'required' => true,
						'context'  => array( 'view' ),
					),
					'name'  => array( 'type' => 'string' ),
				),
			),
			'endpoints' => array(
				array(
					'methods' => array( 'GET' ),
					'args'    => array(
						'type'   => array(
							'type'              => 'string',
							'description'       => 'Group.',
							'enum'              => array( 'actors', 'shows' ),
							'required'          => true,
							'sanitize_callback' => null,
							'validate_callback' => null,
						),
						'format' => array(
							'type'        => 'string',
							'description' => 'Shape.',
							'default'     => 'simple',
						),
					),
				),
			),
		);
	}

	public function test_document_header(): void {
		$doc = OpenAPI::build( array(), $this->info() );

		$this->assertSame( '3.1.0', $doc['openapi'] );
		$this->assertSame( 'LezWatch.TV API', $doc['info']['title'] );
		$this->assertSame( '8.1.4', $doc['info']['version'] );
		$this->assertSame( array( array( 'url' => 'https://lezwatchtv.com/wp-json' ) ), $doc['servers'] );
		$this->assertSame( array(), $doc['paths'] );
		$this->assertArrayHasKey( 'Error', $doc['components']['schemas'] );
	}

	public function test_regex_segments_become_openapi_params(): void {
		$this->assertSame(
			'/lwtv/v1/stats/{type}/{format}',
			OpenAPI::path( '/lwtv/v1/stats/(?P<type>[a-zA-Z.\-]+)/(?P<format>[a-zA-Z\-]+)' )
		);
		$this->assertSame(
			array(
				'type'   => '[a-zA-Z.\-]+',
				'format' => '[a-zA-Z\-]+',
			),
			OpenAPI::path_patterns( '/lwtv/v1/stats/(?P<type>[a-zA-Z.\-]+)/(?P<format>[a-zA-Z\-]+)' )
		);
	}

	public function test_nested_quantifier_regex_survives(): void {
		$this->assertSame(
			'/lwtv/v1/what-happened/{date}',
			OpenAPI::path( '/lwtv/v1/what-happened/(?P<date>[\d]{4}-[\d]{2})' )
		);
		$this->assertSame(
			array( 'date' => '[\d]{4}-[\d]{2}' ),
			OpenAPI::path_patterns( '/lwtv/v1/what-happened/(?P<date>[\d]{4}-[\d]{2})' )
		);
	}

	public function test_path_and_query_parameters(): void {
		$doc = OpenAPI::build( array( $this->stats_route() ), $this->info() );
		$op  = $doc['paths']['/lwtv/v1/stats/{type}']['get'];

		$this->assertSame( 'Statistics by type', $op['summary'] );
		$this->assertSame( 'Counts for one group.', $op['description'] );
		$this->assertSame( array( 'stats' ), $op['tags'] );

		$params = array_column( $op['parameters'], null, 'name' );
		$this->assertSame( 'path', $params['type']['in'] );
		$this->assertTrue( $params['type']['required'] );
		$this->assertSame( 'Group.', $params['type']['description'] );
		$this->assertSame(
			array(
				'type'    => 'string',
				'enum'    => array( 'actors', 'shows' ),
				'pattern' => '^[a-zA-Z.\-]+$',
			),
			$params['type']['schema']
		);

		$this->assertSame( 'query', $params['format']['in'] );
		$this->assertFalse( $params['format']['required'] );
		$this->assertSame( 'simple', $params['format']['schema']['default'] );
	}

	public function test_response_schema_is_converted_to_2020_12(): void {
		$doc    = OpenAPI::build( array( $this->stats_route() ), $this->info() );
		$schema = $doc['paths']['/lwtv/v1/stats/{type}']['get']['responses']['200']['content']['application/json']['schema'];

		$this->assertArrayNotHasKey( '$schema', $schema );
		$this->assertArrayNotHasKey( 'title', $schema );
		$this->assertSame( array( 'total' ), $schema['required'] );
		$this->assertArrayNotHasKey( 'required', $schema['properties']['total'] );
		$this->assertArrayNotHasKey( 'context', $schema['properties']['total'] );
	}

	public function test_route_without_schema_gets_untyped_response(): void {
		$route = $this->stats_route();
		unset( $route['schema'] );
		$doc = OpenAPI::build( array( $route ), $this->info() );
		$op  = $doc['paths']['/lwtv/v1/stats/{type}']['get'];

		$this->assertSame( 'Successful response.', $op['responses']['200']['description'] );
		$this->assertArrayNotHasKey( 'content', $op['responses']['200'] );
		$this->assertSame( '#/components/schemas/Error', $op['responses']['default']['content']['application/json']['schema']['$ref'] );
	}

	public function test_private_routes_are_left_out_by_default(): void {
		$doc = OpenAPI::build( array( $this->stats_route( false ) ), $this->info() );
		$this->assertSame( array(), $doc['paths'] );

		$doc = OpenAPI::build( array( $this->stats_route( false ) ), $this->info(), true );
		$this->assertTrue( $doc['paths']['/lwtv/v1/stats/{type}']['get']['x-lwtv-private'] );
	}

	public function test_namespace_index_is_skipped(): void {
		$route              = $this->stats_route();
		$route['route']     = '/lwtv/v1';
		$route['endpoints'] = array( array( 'methods' => array( 'GET' ) ) );

		$this->assertSame( array(), OpenAPI::build( array( $route ), $this->info() )['paths'] );
	}

	public function test_post_args_become_a_json_body(): void {
		$route              = $this->stats_route();
		$route['route']     = '/lwtv/v1/meili-rules';
		$route['endpoints'] = array(
			array(
				'methods' => array( 'POST' ),
				'args'    => array(
					'synonyms' => array(
						'type'        => 'object',
						'description' => 'Synonym groups.',
						'required'    => true,
					),
				),
			),
		);
		$op                 = OpenAPI::build( array( $route ), $this->info() )['paths']['/lwtv/v1/meili-rules']['post'];

		$this->assertArrayNotHasKey( 'parameters', $op );
		$body = $op['requestBody']['content']['application/json']['schema'];
		$this->assertSame( 'object', $body['type'] );
		$this->assertSame( array( 'synonyms' ), $body['required'] );
		$this->assertSame( 'Synonym groups.', $body['properties']['synonyms']['description'] );
	}

	public function test_one_operation_per_method_and_stable_ids(): void {
		$route                            = $this->stats_route();
		$route['endpoints'][0]['methods'] = array( 'GET', 'POST' );
		$doc                              = OpenAPI::build( array( $route ), $this->info() );

		$this->assertSame( 'get_lwtv_v1_stats_type', $doc['paths']['/lwtv/v1/stats/{type}']['get']['operationId'] );
		$this->assertSame( 'post_lwtv_v1_stats_type', $doc['paths']['/lwtv/v1/stats/{type}']['post']['operationId'] );
	}

	public function test_nested_items_and_one_of_are_normalized(): void {
		$schema = OpenAPI::normalize_schema(
			array(
				'oneOf' => array(
					array(
						'title' => 'complex',
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id' => array(
									'type'     => 'integer',
									'required' => true,
									'readonly' => true,
								),
							),
						),
					),
				),
			)
		);

		$item = $schema['oneOf'][0]['items'];
		$this->assertSame( 'complex', $schema['oneOf'][0]['title'] );
		$this->assertSame( array( 'id' ), $item['required'] );
		$this->assertTrue( $item['properties']['id']['readOnly'] );
		$this->assertArrayNotHasKey( 'readonly', $item['properties']['id'] );
	}

	public function test_schema_can_name_its_success_status(): void {
		$route                            = $this->stats_route();
		$route['schema']                  = array(
			'title'         => 'Beacon',
			'x-lwtv-status' => 204,
			'type'          => 'null',
		);
		$route['endpoints'][0]['methods'] = array( 'POST' );
		$responses                        = OpenAPI::build( array( $route ), $this->info() )['paths']['/lwtv/v1/stats/{type}']['post']['responses'];

		$this->assertArrayNotHasKey( '200', $responses );
		$this->assertSame( array( 'description' => 'Successful response.' ), $responses['204'] );
	}

	public function test_paths_are_sorted(): void {
		$b          = $this->stats_route();
		$a          = $this->stats_route();
		$a['route'] = '/lwtv/v1/export';
		$doc        = OpenAPI::build( array( $b, $a ), $this->info() );

		$this->assertSame( array( '/lwtv/v1/export', '/lwtv/v1/stats/{type}' ), array_keys( $doc['paths'] ) );
	}

	private function tagged_route( string $route ): array {
		$descriptor          = $this->stats_route();
		$descriptor['route'] = $route;
		return $descriptor;
	}

	public function test_no_tag_config_leaves_the_document_without_tag_metadata(): void {
		$doc = OpenAPI::build( array( $this->stats_route() ), $this->info() );

		$this->assertArrayNotHasKey( 'tags', $doc );
		$this->assertArrayNotHasKey( 'x-tagGroups', $doc );
	}

	public function test_tags_carry_display_names_and_only_used_tags_appear(): void {
		$info         = $this->info();
		$info['tags'] = array(
			'export' => array( 'name' => 'Export' ),
			'stats'  => array(
				'name'        => 'Stats',
				'description' => 'Counts.',
			),
			'unused' => array( 'name' => 'Never Seen' ),
		);

		$doc = OpenAPI::build( array( $this->tagged_route( '/lwtv/v1/export' ), $this->stats_route() ), $info );

		$this->assertSame(
			array(
				array(
					'name'          => 'export',
					'x-displayName' => 'Export',
				),
				array(
					'name'          => 'stats',
					'x-displayName' => 'Stats',
					'description'   => 'Counts.',
				),
			),
			$doc['tags']
		);
	}

	public function test_unnamed_tag_gets_a_readable_fallback_name(): void {
		$info         = $this->info();
		$info['tags'] = array( 'export' => array( 'name' => 'Export' ) );

		$doc = OpenAPI::build( array( $this->tagged_route( '/lwtv/v1/on-this-day/(?P<date>[0-9\-]+)' ) ), $info );

		$this->assertSame( 'on-this-day', $doc['tags'][0]['name'] );
		$this->assertSame( 'On This Day', $doc['tags'][0]['x-displayName'] );
	}

	public function test_tag_groups_keep_configured_order_and_drop_unused_tags(): void {
		$info           = $this->info();
		$info['groups'] = array(
			array(
				'name' => 'Global Endpoints',
				'tags' => array( 'export', 'last-death' ),
			),
			array(
				'name' => 'Statistics',
				'tags' => array( 'stats' ),
			),
			array(
				'name' => 'Empty Group',
				'tags' => array( 'nothing-here' ),
			),
		);

		$doc = OpenAPI::build( array( $this->stats_route(), $this->tagged_route( '/lwtv/v1/export' ) ), $info );

		$this->assertSame(
			array(
				array(
					'name' => 'Global Endpoints',
					'tags' => array( 'export' ),
				),
				array(
					'name' => 'Statistics',
					'tags' => array( 'stats' ),
				),
			),
			$doc['x-tagGroups']
		);
	}

	public function test_ungrouped_tags_land_in_other_so_redoc_does_not_hide_them(): void {
		$info           = $this->info();
		$info['groups'] = array(
			array(
				'name' => 'Statistics',
				'tags' => array( 'stats' ),
			),
		);

		$doc = OpenAPI::build( array( $this->stats_route(), $this->tagged_route( '/lwtv/v1/imdb/(?P<id>[a-z0-9]+)' ) ), $info );

		$this->assertSame(
			array(
				'name' => 'Other',
				'tags' => array( 'imdb' ),
			),
			$doc['x-tagGroups'][1]
		);
	}

	public function test_tags_list_follows_group_order(): void {
		$info           = $this->info();
		$info['groups'] = array(
			array(
				'name' => 'Statistics',
				'tags' => array( 'stats' ),
			),
			array(
				'name' => 'Global',
				'tags' => array( 'export' ),
			),
		);

		$doc = OpenAPI::build( array( $this->tagged_route( '/lwtv/v1/export' ), $this->stats_route() ), $info );

		$this->assertSame( array( 'stats', 'export' ), array_column( $doc['tags'], 'name' ) );
	}

	public function test_summary_names_the_path_parameters(): void {
		$cases = array(
			array( '/lwtv/v1/export', 'Statistics' ),
			array( '/lwtv/v1/export/(?P<type>[a-z]+)', 'Statistics by type' ),
			array( '/lwtv/v1/export/(?P<type>[a-z]+)/(?P<item>[a-z\-]+)', 'Statistics by type and item' ),
			array( '/lwtv/v1/export/(?P<type>[a-z]+)/(?P<item>[a-z]+)/(?P<tax>[a-z]+)', 'Statistics by type, item and tax' ),
		);

		foreach ( $cases as list( $route, $expected ) ) {
			$doc  = OpenAPI::build( array( $this->tagged_route( $route ) ), $this->info() );
			$path = OpenAPI::path( $route );

			$this->assertSame( $expected, $doc['paths'][ $path ]['get']['summary'], $route );
		}
	}

	public function test_summaries_are_unique_within_a_family(): void {
		$routes = array(
			$this->tagged_route( '/lwtv/v1/export' ),
			$this->tagged_route( '/lwtv/v1/export/(?P<type>[a-z]+)' ),
			$this->tagged_route( '/lwtv/v1/export/(?P<type>[a-z]+)/(?P<item>[a-z]+)' ),
		);
		$doc    = OpenAPI::build( $routes, $this->info() );

		$summaries = array();
		foreach ( $doc['paths'] as $operations ) {
			$summaries[] = $operations['get']['summary'];
		}

		$this->assertSame( $summaries, array_values( array_unique( $summaries ) ) );
	}

	public function test_summary_turns_underscored_parameter_names_into_words(): void {
		$route = $this->tagged_route( '/lwtv/v1/thing/(?P<post_type>[a-z]+)' );
		$doc   = OpenAPI::build( array( $route ), $this->info() );

		$this->assertSame( 'Statistics by post type', $doc['paths']['/lwtv/v1/thing/{post_type}']['get']['summary'] );
	}

	public function test_route_without_a_title_gets_no_summary(): void {
		$route = $this->tagged_route( '/lwtv/v1/export/(?P<type>[a-z]+)' );
		unset( $route['schema']['title'] );
		$doc = OpenAPI::build( array( $route ), $this->info() );

		$this->assertArrayNotHasKey( 'summary', $doc['paths']['/lwtv/v1/export/{type}']['get'] );
	}
}
