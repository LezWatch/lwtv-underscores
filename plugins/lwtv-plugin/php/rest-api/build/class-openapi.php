<?php
/**
 * Name: OpenAPI
 * Description: Turns REST route descriptors into an OpenAPI 3.1 document.
 *
 * The input is what `wp lwtv api-docs` reads off the REST server: one
 * descriptor per route, shaped
 *
 *     array{
 *         route: string,       // the registered regex route
 *         namespace: string,
 *         public: bool,        // public permission and listed in the index
 *         schema?: array,      // the route-level response schema
 *         endpoints: array<array{methods: string[], args?: array}>
 *     }
 *
 * WordPress writes schemas in JSON Schema draft-04 style (a boolean
 * `required` on each property, `readonly`, a `context` list). OpenAPI 3.1
 * uses JSON Schema 2020-12, so schemas are normalized on the way through.
 *
 * Pure: no WordPress calls, so it is unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenAPI {

	/**
	 * Arg keys copied into a parameter's schema. Everything else (callbacks,
	 * `context`, `arg_options`) is WordPress plumbing.
	 */
	const SCHEMA_KEYWORDS = array(
		'type',
		'enum',
		'default',
		'format',
		'pattern',
		'minimum',
		'maximum',
		'exclusiveMinimum',
		'exclusiveMaximum',
		'minLength',
		'maxLength',
		'minItems',
		'maxItems',
		'uniqueItems',
		'items',
		'properties',
		'additionalProperties',
		'patternProperties',
		'oneOf',
		'anyOf',
	);

	/**
	 * Keys dropped from every schema node.
	 */
	const DROPPED_KEYS = array( '$schema', 'context', 'arg_options', 'sanitize_callback', 'validate_callback' );

	/**
	 * Methods that take their args as a JSON body rather than a query string.
	 */
	const BODY_METHODS = array( 'POST', 'PUT', 'PATCH' );

	/**
	 * Build the document.
	 *
	 * @param array $routes          Route descriptors (see the file comment).
	 * @param array $info            array{
	 *     title:string,
	 *     version:string,
	 *     server:string,
	 *     description?:string,
	 *     tags?: array<string, array{name?:string, description?:string}>,  // display name and blurb per tag slug
	 *     groups?: array<array{name:string, tags:string[]}>                // sidebar groups, in order
	 * }.
	 * @param bool  $include_private Include routes that aren't public.
	 * @return array
	 */
	public static function build( array $routes, array $info, bool $include_private = false ): array {
		$paths = array();

		foreach ( $routes as $route ) {
			if ( ! is_array( $route ) || empty( $route['route'] ) || empty( $route['endpoints'] ) ) {
				continue;
			}
			// The namespace index (/lwtv/v1) describes the API, it isn't part of it.
			if ( isset( $route['namespace'] ) && '/' . trim( $route['namespace'], '/' ) === rtrim( $route['route'], '/' ) ) {
				continue;
			}
			$public = ! empty( $route['public'] );
			if ( ! $public && ! $include_private ) {
				continue;
			}

			$path = self::path( $route['route'] );
			foreach ( $route['endpoints'] as $endpoint ) {
				foreach ( (array) ( $endpoint['methods'] ?? array() ) as $method ) {
					$operation = self::operation( $route, $endpoint, strtoupper( $method ) );
					if ( ! $public ) {
						$operation['x-lwtv-private'] = true;
					}
					$paths[ $path ][ strtolower( $method ) ] = $operation;
				}
			}
		}

		ksort( $paths );

		$document = array(
			'openapi' => '3.1.0',
			'info'    => array(
				'title'   => $info['title'] ?? '',
				'version' => $info['version'] ?? '',
			),
			'servers' => array( array( 'url' => $info['server'] ?? '' ) ),
		);

		// Sidebar names and groups (Redoc reads x-displayName and x-tagGroups).
		$document += self::tag_metadata( $paths, (array) ( $info['tags'] ?? array() ), (array) ( $info['groups'] ?? array() ) );

		$document['paths']      = $paths;
		$document['components'] = array(
			'schemas' => array(
				'Error' => array(
					'type'       => 'object',
					'properties' => array(
						'code'    => array( 'type' => 'string' ),
						'message' => array( 'type' => 'string' ),
						'data'    => array(
							'type'       => 'object',
							'properties' => array(
								'status' => array( 'type' => 'integer' ),
							),
						),
					),
				),
			),
		);

		if ( ! empty( $info['description'] ) ) {
			$document['info']['description'] = $info['description'];
		}

		return $document;
	}

	/**
	 * `/stats/(?P<type>[a-z]+)` → `/stats/{type}`.
	 *
	 * @param string $route Registered route.
	 * @return string
	 */
	public static function path( string $route ): string {
		$out = '';
		foreach ( self::segments( $route ) as $piece ) {
			$out .= is_array( $piece ) ? '{' . $piece[0] . '}' : $piece;
		}
		return $out;
	}

	/**
	 * Named-group regexes, keyed by parameter name.
	 *
	 * @param string $route Registered route.
	 * @return array<string,string>
	 */
	public static function path_patterns( string $route ): array {
		$patterns = array();
		foreach ( self::segments( $route ) as $piece ) {
			if ( is_array( $piece ) ) {
				$patterns[ $piece[0] ] = $piece[1];
			}
		}
		return $patterns;
	}

	/**
	 * Convert a WordPress (draft-04 style) schema node to JSON Schema 2020-12.
	 *
	 * @param array $schema Schema node.
	 * @return array
	 */
	public static function normalize_schema( array $schema ): array {
		foreach ( self::DROPPED_KEYS as $key ) {
			unset( $schema[ $key ] );
		}

		if ( array_key_exists( 'readonly', $schema ) ) {
			$schema['readOnly'] = (bool) $schema['readonly'];
			unset( $schema['readonly'] );
		}

		if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ) {
			$required = ( isset( $schema['required'] ) && is_array( $schema['required'] ) ) ? $schema['required'] : array();
			foreach ( $schema['properties'] as $name => $property ) {
				if ( ! is_array( $property ) ) {
					continue;
				}
				if ( isset( $property['required'] ) && is_bool( $property['required'] ) ) {
					if ( $property['required'] ) {
						$required[] = (string) $name;
					}
					unset( $property['required'] );
				}
				$schema['properties'][ $name ] = self::normalize_schema( $property );
			}
			if ( $required ) {
				$schema['required'] = array_values( array_unique( $required ) );
			} else {
				unset( $schema['required'] );
			}
		} elseif ( isset( $schema['required'] ) && is_bool( $schema['required'] ) ) {
			// A boolean `required` with no properties means nothing in 2020-12.
			unset( $schema['required'] );
		}

		foreach ( array( 'items', 'additionalProperties' ) as $key ) {
			if ( isset( $schema[ $key ] ) && is_array( $schema[ $key ] ) ) {
				$schema[ $key ] = self::normalize_schema( $schema[ $key ] );
			}
		}

		foreach ( array( 'oneOf', 'anyOf', 'allOf' ) as $key ) {
			if ( isset( $schema[ $key ] ) && is_array( $schema[ $key ] ) ) {
				$schema[ $key ] = array_map(
					fn( $branch ) => is_array( $branch ) ? self::normalize_schema( $branch ) : $branch,
					$schema[ $key ]
				);
			}
		}

		if ( isset( $schema['patternProperties'] ) && is_array( $schema['patternProperties'] ) ) {
			foreach ( $schema['patternProperties'] as $pattern => $node ) {
				if ( is_array( $node ) ) {
					$schema['patternProperties'][ $pattern ] = self::normalize_schema( $node );
				}
			}
		}

		return $schema;
	}

	/**
	 * One OpenAPI operation.
	 *
	 * @param array  $route    Route descriptor.
	 * @param array  $endpoint One endpoint of it.
	 * @param string $method   Upper-case HTTP method.
	 * @return array
	 */
	private static function operation( array $route, array $endpoint, string $method ): array {
		$path     = self::path( $route['route'] );
		$schema   = ( isset( $route['schema'] ) && is_array( $route['schema'] ) ) ? $route['schema'] : array();
		$patterns = self::path_patterns( $route['route'] );

		$operation = array(
			'operationId' => strtolower( $method ) . '_' . trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( str_replace( array( '{', '}' ), '', $path ) ) ), '_' ),
			'tags'        => array( self::tag( $route ) ),
		);

		if ( ! empty( $schema['title'] ) ) {
			$operation['summary'] = self::summary( (string) $schema['title'], array_keys( $patterns ) );
		}
		if ( ! empty( $schema['description'] ) ) {
			$operation['description'] = (string) $schema['description'];
		}

		$args       = ( isset( $endpoint['args'] ) && is_array( $endpoint['args'] ) ) ? $endpoint['args'] : array();
		$parameters = array();
		$body       = array();

		// Every path segment is a parameter, declared or not.
		foreach ( $patterns as $name => $pattern ) {
			$arg          = ( isset( $args[ $name ] ) && is_array( $args[ $name ] ) ) ? $args[ $name ] : array( 'type' => 'string' );
			$parameters[] = self::parameter( $name, 'path', $arg, $pattern );
		}

		foreach ( $args as $name => $arg ) {
			if ( isset( $patterns[ $name ] ) || ! is_array( $arg ) ) {
				continue;
			}
			if ( in_array( $method, self::BODY_METHODS, true ) ) {
				$body[ $name ] = $arg;
			} else {
				$parameters[] = self::parameter( (string) $name, 'query', $arg );
			}
		}

		if ( $parameters ) {
			$operation['parameters'] = $parameters;
		}

		if ( $body ) {
			$properties = array();
			$required   = array();
			foreach ( $body as $name => $arg ) {
				if ( ! empty( $arg['required'] ) ) {
					$required[] = (string) $name;
				}
				$properties[ $name ] = self::arg_schema( $arg, true );
			}
			$body_schema = array(
				'type'       => 'object',
				'properties' => $properties,
			);
			if ( $required ) {
				$body_schema['required'] = $required;
			}
			$operation['requestBody'] = array(
				'required' => (bool) $required,
				'content'  => array( 'application/json' => array( 'schema' => $body_schema ) ),
			);
		}

		// A route schema may name a success status other than 200 (the
		// search-log beacon answers 204). 204 has no body to describe.
		$status  = (string) ( $schema['x-lwtv-status'] ?? 200 );
		$success = array( 'description' => 'Successful response.' );
		if ( $schema && '204' !== $status ) {
			$response = $schema;
			unset( $response['title'], $response['description'], $response['x-lwtv-status'] );
			$success['content'] = array( 'application/json' => array( 'schema' => self::normalize_schema( $response ) ) );
		}

		$operation['responses'] = array(
			$status   => $success,
			'default' => array(
				'description' => 'Error.',
				'content'     => array( 'application/json' => array( 'schema' => array( '$ref' => '#/components/schemas/Error' ) ) ),
			),
		);

		return $operation;
	}

	/**
	 * The operation summary: the route title, then the path parameters.
	 *
	 * Every route in a family shares one schema title ("Export"), so without
	 * this the sidebar lists the same label once per path. `/export/{type}/{item}`
	 * becomes "Export by type and item".
	 *
	 * @param string   $title Route schema title.
	 * @param string[] $names Path parameter names, in path order.
	 * @return string
	 */
	private static function summary( string $title, array $names ): string {
		if ( ! $names ) {
			return $title;
		}

		$words = array_map(
			fn( $name ) => str_replace( '_', ' ', (string) $name ),
			$names
		);
		$last  = array_pop( $words );

		return $title . ' by ' . ( $words ? implode( ', ', $words ) . ' and ' : '' ) . $last;
	}

	/**
	 * One OpenAPI parameter object.
	 *
	 * @param string      $name    Parameter name.
	 * @param string      $in      path or query.
	 * @param array       $arg     Registered arg.
	 * @param string|null $pattern Route regex for a path segment.
	 * @return array
	 */
	private static function parameter( string $name, string $in, array $arg, ?string $pattern = null ): array {
		$schema = self::arg_schema( $arg, false );
		if ( null !== $pattern && ! isset( $schema['pattern'] ) ) {
			$schema['pattern'] = '^' . $pattern . '$';
		}

		$parameter = array(
			'name'     => $name,
			'in'       => $in,
			'required' => 'path' === $in || ! empty( $arg['required'] ),
		);
		if ( ! empty( $arg['description'] ) ) {
			$parameter['description'] = (string) $arg['description'];
		}
		$parameter['schema'] = $schema;

		return $parameter;
	}

	/**
	 * The schema part of a registered arg.
	 *
	 * @param array $arg              Registered arg.
	 * @param bool  $with_description Keep the description inside the schema
	 *                                (body properties have nowhere else to put it).
	 * @return array
	 */
	private static function arg_schema( array $arg, bool $with_description ): array {
		$keys = self::SCHEMA_KEYWORDS;
		if ( $with_description ) {
			$keys[] = 'description';
		}
		$schema = array_intersect_key( $arg, array_flip( $keys ) );
		// Keep SCHEMA_KEYWORDS order, so output is stable whatever order the arg used.
		$ordered = array();
		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $schema ) ) {
				$ordered[ $key ] = $schema[ $key ];
			}
		}
		return self::normalize_schema( $ordered );
	}

	/**
	 * The top-level `tags` and `x-tagGroups` entries.
	 *
	 * Only tags that an operation actually uses are listed. Redoc hides a tag
	 * that is in no group once any group exists, so tags the config does not
	 * place go into a trailing "Other" group instead of vanishing. With no
	 * config at all this returns nothing and the document is left as it was.
	 *
	 * @param array $paths  Built paths.
	 * @param array $meta   Tag slug => array{name?:string, description?:string}.
	 * @param array $groups Ordered list of array{name:string, tags:string[]}.
	 * @return array
	 */
	private static function tag_metadata( array $paths, array $meta, array $groups ): array {
		if ( ! $meta && ! $groups ) {
			return array();
		}

		$used = array();
		foreach ( $paths as $operations ) {
			foreach ( (array) $operations as $operation ) {
				foreach ( (array) ( $operation['tags'] ?? array() ) as $tag ) {
					$used[ (string) $tag ] = true;
				}
			}
		}
		$used = array_keys( $used );

		$tag_groups = array();
		$placed     = array();
		foreach ( $groups as $group ) {
			if ( empty( $group['name'] ) ) {
				continue;
			}
			$members = array();
			foreach ( array_unique( (array) ( $group['tags'] ?? array() ) ) as $tag ) {
				if ( in_array( $tag, $used, true ) && ! isset( $placed[ $tag ] ) ) {
					$members[]      = $tag;
					$placed[ $tag ] = true;
				}
			}
			if ( $members ) {
				$tag_groups[] = array(
					'name' => (string) $group['name'],
					'tags' => $members,
				);
			}
		}

		$leftover = array_values( array_diff( $used, array_keys( $placed ) ) );
		if ( $groups && $leftover ) {
			$tag_groups[] = array(
				'name' => 'Other',
				'tags' => $leftover,
			);
		}

		$ordered = $tag_groups ? array_merge( ...array_column( $tag_groups, 'tags' ) ) : $used;

		$tags = array();
		foreach ( $ordered as $slug ) {
			$entry = array(
				'name'          => $slug,
				'x-displayName' => (string) ( $meta[ $slug ]['name'] ?? ucwords( str_replace( array( '-', '_' ), ' ', $slug ) ) ),
			);
			if ( ! empty( $meta[ $slug ]['description'] ) ) {
				$entry['description'] = (string) $meta[ $slug ]['description'];
			}
			$tags[] = $entry;
		}

		$out = array( 'tags' => $tags );
		if ( $tag_groups ) {
			$out['x-tagGroups'] = $tag_groups;
		}
		return $out;
	}

	/**
	 * Group operations by the first path segment after the namespace.
	 *
	 * @param array $route Route descriptor.
	 * @return string
	 */
	private static function tag( array $route ): string {
		$namespace = '/' . trim( (string) ( $route['namespace'] ?? '' ), '/' );
		$rest      = self::path( $route['route'] );
		if ( '/' !== $namespace && str_starts_with( $rest, $namespace ) ) {
			$rest = substr( $rest, strlen( $namespace ) );
		}
		$first = explode( '/', trim( $rest, '/' ) )[0] ?? '';
		return ( '' === $first || '{' === $first[0] ) ? trim( $namespace, '/' ) : $first;
	}

	/**
	 * Split a route into literal text and named groups.
	 *
	 * Scans rather than regex-matching, so a group's own regex may contain
	 * `{4}` quantifiers, character classes or nested parentheses.
	 *
	 * @param string $route Registered route.
	 * @return array<int, string|array{0:string,1:string}>
	 */
	private static function segments( string $route ): array {
		$pieces  = array();
		$literal = '';
		$length  = strlen( $route );
		$i       = 0;

		while ( $i < $length ) {
			if ( '(?P<' !== substr( $route, $i, 4 ) ) {
				$literal .= $route[ $i ];
				++$i;
				continue;
			}

			$close = strpos( $route, '>', $i + 4 );
			if ( false === $close ) {
				$literal .= substr( $route, $i );
				break;
			}
			$name  = substr( $route, $i + 4, $close - $i - 4 );
			$j     = $close + 1;
			$depth = 1;
			$class = false;
			while ( $j < $length && $depth > 0 ) {
				$char = $route[ $j ];
				if ( '\\' === $char ) {
					$j += 2;
					continue;
				}
				if ( $class ) {
					$class = ( ']' !== $char );
				} elseif ( '[' === $char ) {
					$class = true;
				} elseif ( '(' === $char ) {
					++$depth;
				} elseif ( ')' === $char ) {
					--$depth;
				}
				++$j;
			}

			if ( '' !== $literal ) {
				$pieces[] = $literal;
				$literal  = '';
			}
			$pieces[] = array( $name, substr( $route, $close + 1, $j - $close - 2 ) );
			$i        = $j;
		}

		if ( '' !== $literal ) {
			$pieces[] = $literal;
		}

		return $pieces;
	}
}
