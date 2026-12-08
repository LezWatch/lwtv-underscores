<?php
/**
 * Name: Route Args
 * Description: Builds `args` entries for register_rest_route().
 *
 * WordPress gives any arg with a `type` and no `sanitize_callback` its own
 * rest_parse_request_arg(), which validates and coerces the value. On routes
 * that already validate in the callback, that changes what the API answers
 * (an unknown stats type becomes a 400 rest_invalid_param, not the 404 the
 * callback returns). So there are two kinds of arg:
 *
 *   - documented(): describes the parameter for the index, OPTIONS and the
 *     generated reference, and opts out of core validation by setting both
 *     callbacks to null. WP_REST_Request::sanitize_params() checks the key
 *     with array_key_exists(), so a present-but-null callback means "none".
 *   - enforced(): leaves core validation on. Use it only where a stricter
 *     answer is the intended behaviour.
 *
 * Pure: no WordPress calls, so it is unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Route_Args {

	/**
	 * A parameter that is described but not validated by WordPress.
	 *
	 * @param string|array $type        JSON Schema type (or list of types).
	 * @param string       $description What the parameter does.
	 * @param array        $extra       More schema keywords: enum, default,
	 *                                  pattern, minimum, maximum, items...
	 *                                  Callbacks passed here are ignored.
	 * @return array
	 */
	public static function documented( $type, string $description, array $extra = array() ): array {
		return array_merge(
			array(
				'type'        => $type,
				'description' => $description,
			),
			$extra,
			array(
				'sanitize_callback' => null,
				'validate_callback' => null,
			)
		);
	}

	/**
	 * A documented URL segment. Always present when the route matches.
	 *
	 * @param string|array $type        JSON Schema type.
	 * @param string       $description What the segment does.
	 * @param array        $extra       More schema keywords.
	 * @return array
	 */
	public static function path( $type, string $description, array $extra = array() ): array {
		return self::documented( $type, $description, array_merge( $extra, array( 'required' => true ) ) );
	}

	/**
	 * A parameter that WordPress validates and sanitizes.
	 *
	 * @param string|array $type        JSON Schema type.
	 * @param string       $description What the parameter does.
	 * @param array        $extra       More schema keywords and, if needed,
	 *                                  explicit sanitize/validate callbacks.
	 * @return array
	 */
	public static function enforced( $type, string $description, array $extra = array() ): array {
		return array_merge(
			array(
				'type'        => $type,
				'description' => $description,
			),
			$extra
		);
	}
}
