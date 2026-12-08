<?php
/**
 * Name: Schema
 * Description: Small builders for REST response schemas.
 *
 * WordPress-style (draft-04) JSON Schema arrays, so they can be passed as a
 * route's `schema` option as-is. OpenAPI::normalize_schema() converts them
 * for the generated reference.
 *
 * The types here describe what the endpoints answer today, including the
 * places where a count arrives as a string: the reference documents
 * behaviour, it doesn't promise a cleaner one.
 *
 * Pure: no WordPress calls, so it is unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Schema {

	/**
	 * The draft WordPress validates REST schemas against.
	 */
	const DRAFT = 'http://json-schema.org/draft-04/schema#';

	/**
	 * A top-level route schema.
	 *
	 * @param string $title       Short name; becomes the operation summary.
	 * @param string $description What the route answers.
	 * @param array  $body        The response schema.
	 * @return array
	 */
	public static function route( string $title, string $description, array $body ): array {
		return array_merge(
			array(
				'$schema'     => self::DRAFT,
				'title'       => $title,
				'description' => $description,
			),
			$body
		);
	}

	/**
	 * An object with known properties.
	 *
	 * @param array  $properties  Property schemas, keyed by name.
	 * @param string $description Optional description.
	 * @return array
	 */
	public static function obj( array $properties, string $description = '' ): array {
		return self::described(
			array(
				'type'       => 'object',
				'properties' => $properties,
			),
			$description
		);
	}

	/**
	 * An object keyed by something dynamic (slug, year, ID), every value
	 * having the same shape.
	 *
	 * @param array  $value       Schema of each value.
	 * @param string $description What the keys are.
	 * @return array
	 */
	public static function keyed( array $value, string $description = '' ): array {
		return self::described(
			array(
				'type'                 => 'object',
				'additionalProperties' => $value,
			),
			$description
		);
	}

	/**
	 * An array of items.
	 *
	 * @param array  $items       Schema of each item.
	 * @param string $description Optional description.
	 * @return array
	 */
	public static function list_of( array $items, string $description = '' ): array {
		return self::described(
			array(
				'type'  => 'array',
				'items' => $items,
			),
			$description
		);
	}

	/**
	 * A scalar.
	 *
	 * @param string|array $type        JSON type or list of types.
	 * @param string       $description Optional description.
	 * @param array        $extra       More keywords (format, enum...).
	 * @return array
	 */
	public static function scalar( $type, string $description = '', array $extra = array() ): array {
		return self::described( array_merge( array( 'type' => $type ), $extra ), $description );
	}

	/**
	 * Several possible shapes, each titled with the request that produces it.
	 *
	 * anyOf, not oneOf: different requests can answer the same shape (every
	 * term breakdown looks alike), and oneOf would call that invalid.
	 *
	 * @param array<string,array> $branches Schemas keyed by title.
	 * @return array
	 */
	public static function variants( array $branches ): array {
		$out = array();
		foreach ( $branches as $title => $branch ) {
			$out[] = array_merge( array( 'title' => (string) $title ), $branch );
		}
		return array( 'anyOf' => $out );
	}

	/**
	 * Add a description when there is one.
	 *
	 * @param array  $schema      Schema node.
	 * @param string $description Description.
	 * @return array
	 */
	private static function described( array $schema, string $description ): array {
		if ( '' !== $description ) {
			$schema['description'] = $description;
		}
		return $schema;
	}
}
