<?php
/**
 * Name: Dictionary Rest
 * Description: REST API for Search → Settings → Dictionary: read and save the terms Meilisearch keeps whole.
 *
 * Admins only (manage_options), with the REST nonce.
 * - GET  lwtv/v1/meili-settings/dictionary  the saved terms, their warnings, the limits, and each index's latest job
 * - POST lwtv/v1/meili-settings/dictionary  save { dictionary }, then apply to every index; 400 on errors
 *
 * The terms stay where they always were (lwtv_meili_search_rules.dictionary,
 * via Search_Rules_Store) and go out in settings_payload(), so Status, drift
 * and `wp lwtv meili status` see them. A save is stored first, then applied
 * through each index's Apply job, like Typo tolerance; per index, `applied`
 * says started, job_running, unreachable, not_set_up or not_applied.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

use LWTV\Meilisearch\Build\Dictionary;
use LWTV\_Components\Meilisearch;
use LWTV\Rest_API\Schemas\Admin_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Dictionary_Rest {

	const ROUTE      = '/meili-settings/dictionary';
	const CAPABILITY = 'manage_options';

	private Indexes $indexes;
	private Search_Rules_Store $rules;
	private Index_Jobs $jobs;

	/**
	 * @param Indexes            $indexes Every index.
	 * @param Search_Rules_Store $rules   Where the dictionary is saved.
	 * @param Index_Jobs         $jobs    Background jobs.
	 */
	public function __construct( Indexes $indexes, Search_Rules_Store $rules, Index_Jobs $jobs ) {
		$this->indexes = $indexes;
		$this->rules   = $rules;
		$this->jobs    = $jobs;
	}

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

		register_rest_route(
			Meilisearch::API_VERSION,
			self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read' ),
					'permission_callback' => $allowed,
					'show_in_index'       => false,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => $allowed,
					'show_in_index'       => false,
					'args'                => array(
						'dictionary' => Admin_Schema::describe(
							array(
								'required' => true,
								'type'     => 'array',
							),
							__( 'Every dictionary word, replacing the list.', 'lwtv-underscores' )
						),
					),
				),
				'schema' => array( Admin_Schema::class, 'dictionary' ),
			)
		);
	}

	/**
	 * Admins only.
	 *
	 * @return bool
	 */
	public function allowed(): bool {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * GET: the saved terms and each index's latest job.
	 *
	 * @return \WP_REST_Response
	 */
	public function read(): \WP_REST_Response {
		return rest_ensure_response( $this->shape( $this->rules->dictionary_warnings(), array() ) );
	}

	/**
	 * POST: validate, save, then apply to every index.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save( \WP_REST_Request $request ) {
		$result = $this->rules->store_dictionary( $request->get_param( 'dictionary' ) );

		if ( ! $result['ok'] ) {
			return new \WP_Error(
				'lwtv_meili_dictionary_invalid',
				_n( 'The dictionary has a problem, so nothing was saved.', 'The dictionary has problems, so nothing was saved.', count( $result['errors'] ), 'lwtv-underscores' ),
				array(
					'status'   => 400,
					'errors'   => $result['errors'],
					'warnings' => $result['warnings'],
				)
			);
		}

		$applied = array();
		foreach ( $this->targets() as $index ) {
			$applied[ $index->type() ] = $this->jobs->apply_now( $index );
		}

		return rest_ensure_response( $this->shape( $result['warnings'], $applied ) );
	}

	/**
	 * The response: terms, warnings, limits, indexes and (after a save) what applying did.
	 *
	 * @param array $warnings Warnings for the saved terms.
	 * @param array $applied  Per index type, { applied, reason }.
	 * @return array
	 */
	private function shape( array $warnings, array $applied ): array {
		$rows = array();
		foreach ( $this->targets() as $index ) {
			$rows[] = array(
				'type'  => $index->type(),
				'label' => $index->label(),
				'job'   => $this->jobs->refresh( $index->type() ),
			);
		}

		return array(
			'terms'    => $this->rules->dictionary(),
			'warnings' => $warnings,
			'limits'   => array(
				'max_terms'  => Dictionary::MAX_TERMS,
				'max_length' => Dictionary::MAX_LENGTH,
			),
			'indexes'  => $rows,
			'applied'  => (object) $applied,
		);
	}

	/**
	 * Every index, as its jobs see it (the same debug filter as Status).
	 *
	 * @return Index[]
	 */
	private function targets(): array {
		$out = array();
		foreach ( array_keys( $this->indexes->all() ) as $type ) {
			$index = $this->jobs->index( (string) $type );
			if ( null !== $index ) {
				$out[] = $index;
			}
		}

		return $out;
	}
}
