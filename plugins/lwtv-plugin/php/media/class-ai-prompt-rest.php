<?php
/**
 * Name: AI Prompt REST
 * Description: The admin route behind the after-upload "Is this image
 * AI-generated?" pop-up. GET reads what the pop-up shows; POST saves the
 * answer (and Attribution) through Ai_Check::record_answer().
 *
 * Hidden from the public REST index; needs permission to edit the attachment.
 *
 * @package LWTV
 */

namespace LWTV\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Media\Build\Ai_Prompt;
use LWTV\Rest_API\Schemas\Admin_Schema;

class Ai_Prompt_Rest {

	/**
	 * Namespace, shared with the other admin routes.
	 */
	const API_NAMESPACE = 'lwtv/v1';

	/**
	 * Route, relative to the namespace.
	 */
	const ROUTE = '/media-ai/(?P<id>\d+)';

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Add the routes.
	 *
	 * @return void
	 */
	public function routes(): void {
		$allowed = array( $this, 'allowed' );
		$id      = array(
			'id' => Admin_Schema::describe(
				array(
					'type'     => 'integer',
					'required' => true,
				),
				__( 'The uploaded image\'s attachment ID.', 'lwtv-underscores' )
			),
		);

		register_rest_route(
			self::API_NAMESPACE,
			self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read' ),
					'permission_callback' => $allowed,
					'show_in_index'       => false,
					'args'                => $id,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => $allowed,
					'show_in_index'       => false,
					'args'                => $id + Admin_Schema::ai_answer_args(),
				),
				'schema' => array( Admin_Schema::class, 'ai_answer' ),
			)
		);
	}

	/**
	 * Images the user may edit only.
	 *
	 * @param  \WP_REST_Request $request Request.
	 * @return bool
	 */
	public function allowed( \WP_REST_Request $request ): bool {
		$id = (int) $request->get_param( 'id' );

		return $id > 0 && wp_attachment_is_image( $id ) && current_user_can( 'edit_post', $id );
	}

	/**
	 * GET: what the pop-up shows.
	 *
	 * @param  \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function read( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response( $this->payload( (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * POST: save the answer and Attribution.
	 *
	 * @param  \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save( \WP_REST_Request $request ) {
		$id     = (int) $request->get_param( 'id' );
		$body   = (array) $request->get_json_params();
		$errors = Ai_Prompt::errors( $body );

		if ( ! empty( $errors ) ) {
			return new \WP_Error(
				'lwtv_ai_answer_invalid',
				implode( ' ', $errors ),
				array(
					'status' => 400,
					'errors' => $errors,
				)
			);
		}

		$source_changed = false;
		if ( array_key_exists( 'attribution', $body ) ) {
			$attribution    = sanitize_text_field( (string) $body['attribution'] );
			$source_changed = get_post_meta( $id, 'lwtv_attribution', true ) !== $attribution;
			update_post_meta( $id, 'lwtv_attribution', $attribution );
		}

		// The report quotes Attribution, so a new source alone also refreshes it.
		if ( ! Ai_Check::record_answer( $id, (string) $body['answer'] ) && $source_changed ) {
			Ai_Check::refresh_report();
		}

		return rest_ensure_response( $this->payload( $id ) );
	}

	/**
	 * One attachment as the pop-up reads it.
	 *
	 * @param  int $id Attachment ID.
	 * @return array
	 */
	private function payload( int $id ): array {
		$thumb = wp_get_attachment_image_url( $id, 'thumbnail' );

		return Ai_Prompt::payload(
			array(
				'id'          => $id,
				'title'       => get_the_title( $id ),
				'filename'    => wp_basename( (string) get_attached_file( $id ) ),
				'thumb'       => $thumb ? $thumb : '',
				'signals'     => get_post_meta( $id, Ai_Check::META_SIGNALS, true ),
				'answer'      => get_post_meta( $id, Ai_Check::META_ANSWER, true ),
				'attribution' => (string) get_post_meta( $id, 'lwtv_attribution', true ),
			)
		);
	}
}
