<?php
/**
 * Name: Index Settings Rest
 * Description: REST API for Search → Settings → Index settings: read, save, reset and keep per-index overrides.
 *
 * Admins only (manage_options), with the REST nonce.
 * - GET  lwtv/v1/meili-settings/index-settings        every index's row, the limits and the built-in ranking rules
 * - POST lwtv/v1/meili-settings/index-settings        save { type, settings }, then apply
 * - POST lwtv/v1/meili-settings/index-settings/reset  back to the defaults { type, key? }, then apply
 * - POST lwtv/v1/meili-settings/index-settings/keep   acknowledge a moved default { type, key }; applies nothing
 *
 * A save is stored first, then applied through Index_Jobs::apply_now(). When it
 * can't be applied now, `applied` says why and the settings stay saved.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

use LWTV\_Components\Meilisearch;
use LWTV\Meilisearch\Build\Index_Defaults;
use LWTV\Meilisearch\Build\Index_Overrides;
use LWTV\Meilisearch\Build\Typo_Tolerance;
use LWTV\Rest_API\Schemas\Admin_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Index_Settings_Rest {

	const API_VERSION = 'lwtv/v1';
	const ROUTE       = '/meili-settings/index-settings';
	const CAPABILITY  = 'manage_options';

	private Indexes $indexes;
	private Index_Settings_Store $store;
	private Index_Jobs $jobs;

	/**
	 * @param Indexes              $indexes Every index.
	 * @param Index_Settings_Store $store   Saved index settings.
	 * @param Index_Jobs           $jobs    Background jobs.
	 */
	public function __construct( Indexes $indexes, Index_Settings_Store $store, Index_Jobs $jobs ) {
		$this->indexes = $indexes;
		$this->store   = $store;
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
					'args'                => Admin_Schema::index_settings_args( __( 'Index settings: searchableAttributes, rankingRules, filterableAttributes, sortableAttributes, stopWords.', 'lwtv-underscores' ) ),
				),
				'schema' => array( Admin_Schema::class, 'index_settings' ),
			)
		);

		register_rest_route(
			Meilisearch::API_VERSION,
			self::ROUTE . '/reset',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'reset' ),
					'permission_callback' => $allowed,
					'show_in_index'       => false,
					'args'                => Admin_Schema::index_key_args( false ),
				),
				'schema' => array( Admin_Schema::class, 'index_settings' ),
			)
		);

		register_rest_route(
			Meilisearch::API_VERSION,
			self::ROUTE . '/keep',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'keep' ),
					'permission_callback' => $allowed,
					'show_in_index'       => false,
					'args'                => Admin_Schema::index_key_args( true ),
				),
				'schema' => array( Admin_Schema::class, 'index_settings' ),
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
	 * GET: every index's row.
	 *
	 * @return \WP_REST_Response
	 */
	public function read(): \WP_REST_Response {
		$rows = array();
		foreach ( array_keys( $this->indexes->all() ) as $type ) {
			$index = $this->jobs->index( (string) $type );
			if ( null !== $index ) {
				$rows[] = $this->row( $index );
			}
		}

		return rest_ensure_response(
			array(
				'indexes'  => $rows,
				'limits'   => array(
					'words_max' => Typo_Tolerance::WORDS_MAX,
					'word_max'  => Typo_Tolerance::WORD_MAX,
				),
				'built_in' => Index_Defaults::BUILT_IN_RULES,
			)
		);
	}

	/**
	 * POST: validate, save, then apply.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save( \WP_REST_Request $request ) {
		$body  = $request->get_json_params();
		$body  = is_array( $body ) ? $body : array();
		$index = $this->index_from( $body );
		if ( $index instanceof \WP_Error ) {
			return $index;
		}

		$sent   = $body['settings'] ?? null;
		$result = $this->store->save( $index, $sent );
		if ( ! empty( $result['errors'] ) ) {
			return new \WP_Error(
				'lwtv_meili_index_settings_invalid',
				__( 'Nothing was saved: check the highlighted settings.', 'lwtv-underscores' ),
				array(
					'status' => 400,
					'errors' => $this->translate( $result['errors'], $index->type(), $sent ),
				)
			);
		}

		return $this->applied( $index );
	}

	/**
	 * POST /reset: one setting or all of them back to the defaults, then apply.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reset( \WP_REST_Request $request ) {
		$body  = $request->get_json_params();
		$body  = is_array( $body ) ? $body : array();
		$index = $this->index_from( $body );
		if ( $index instanceof \WP_Error ) {
			return $index;
		}

		$key = null;
		if ( isset( $body['key'] ) ) {
			$key = $this->key_from( $body );
			if ( $key instanceof \WP_Error ) {
				return $key;
			}
		}

		$this->store->reset( $index->type(), $key );

		return $this->applied( $index );
	}

	/**
	 * POST /keep: acknowledge a moved default. The value doesn't change, so nothing is applied.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function keep( \WP_REST_Request $request ) {
		$body  = $request->get_json_params();
		$body  = is_array( $body ) ? $body : array();
		$index = $this->index_from( $body );
		if ( $index instanceof \WP_Error ) {
			return $index;
		}

		$key = $this->key_from( $body );
		if ( $key instanceof \WP_Error ) {
			return $key;
		}

		$this->store->keep( $index, $key );

		return rest_ensure_response( array( 'index' => $this->row( $index ) ) );
	}

	/**
	 * Index_Overrides' English messages, by setting, as translatable text.
	 *
	 * A key can fail for different reasons, so the reason is worked out again
	 * from what was sent.
	 *
	 * @param array<string, string> $errors Errors by setting key.
	 * @param string                $type   Index type.
	 * @param mixed                 $sent   The settings that were sent.
	 * @return array<string, string>
	 */
	private function translate( array $errors, string $type, mixed $sent ): array {
		$fields  = Index_Defaults::fields( $type );
		$private = Index_Defaults::private_fields( $type );
		$sent    = is_array( $sent ) ? $sent : array();

		$out = array();
		foreach ( $errors as $key => $message ) {
			$raw  = $sent[ $key ] ?? null;
			$list = ( is_array( $raw ) && array_is_list( $raw ) ) ? $raw : null;

			switch ( $key ) {
				case 'settings':
					$out[ $key ] = __( 'Send the settings as an object.', 'lwtv-underscores' );
					break;
				case 'searchableAttributes':
					$out[ $key ] = ( empty( $list ) )
						? __( 'Choose at least one field.', 'lwtv-underscores' )
						: __( 'Choose only this index\'s fields.', 'lwtv-underscores' );
					break;
				case 'rankingRules':
					$out[ $key ] = $this->rules_uses_private( $list, $private )
						? __( 'That field can\'t be used for filtering, sorting or tie-breaks.', 'lwtv-underscores' )
						: __( 'Each rule once, and one tie-break per field.', 'lwtv-underscores' );
					break;
				case 'filterableAttributes':
				case 'sortableAttributes':
					$out[ $key ] = $this->field_list_message( $key, $list, $fields, $private );
					break;
				case 'stopWords':
					$out[ $key ] = sprintf(
						/* translators: 1: most words, 2: longest word in characters. */
						__( 'Use up to %1$d words, each up to %2$d characters.', 'lwtv-underscores' ),
						Typo_Tolerance::WORDS_MAX,
						Typo_Tolerance::WORD_MAX
					);
					break;
				default:
					$out[ $key ] = $message;
			}
		}

		return $out;
	}

	/**
	 * Why a filterable or sortable list was refused.
	 *
	 * @param string        $key     filterableAttributes or sortableAttributes.
	 * @param array|null    $sent_list    The list sent, or null if it wasn't a list.
	 * @param string[]      $fields  Every field of the index.
	 * @param string[]      $hidden Private fields.
	 * @return string
	 */
	private function field_list_message( string $key, ?array $sent_list, array $fields, array $hidden ): string {
		if ( null === $sent_list ) {
			return __( 'Choose only this index\'s fields.', 'lwtv-underscores' );
		}
		foreach ( $sent_list as $name ) {
			if ( ! is_string( $name ) || ! in_array( $name, $fields, true ) ) {
				return __( 'Choose only this index\'s fields.', 'lwtv-underscores' );
			}
			if ( in_array( $name, $hidden, true ) ) {
				return __( 'That field can\'t be used for filtering, sorting or tie-breaks.', 'lwtv-underscores' );
			}
		}
		if ( 'filterableAttributes' === $key && array_diff( Index_Defaults::REQUIRED_FILTERABLE, $sent_list ) ) {
			return __( 'Filtering on id can\'t be turned off: reindexing needs it to remove deleted posts.', 'lwtv-underscores' );
		}

		return __( 'Choose each field only once.', 'lwtv-underscores' );
	}

	/**
	 * Whether a ranking-rule list has a tie-breaker on a private field.
	 *
	 * @param array|null $sent_list    The rules sent, or null.
	 * @param string[]   $hidden Private fields.
	 * @return bool
	 */
	private function rules_uses_private( ?array $sent_list, array $hidden ): bool {
		foreach ( (array) $sent_list as $rule ) {
			if ( is_string( $rule ) && 1 === preg_match( Index_Overrides::TIE_BREAKER, $rule, $m ) && $m[0] === $rule && in_array( $m[1], $hidden, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The index named by `type`, or a 400.
	 *
	 * @param array $body Request body.
	 * @return Index|\WP_Error
	 */
	private function index_from( array $body ) {
		$type  = is_string( $body['type'] ?? null ) ? $body['type'] : '';
		$index = ( '' !== $type && array_key_exists( $type, $this->indexes->all() ) ) ? $this->jobs->index( $type ) : null;

		if ( null === $index ) {
			return new \WP_Error(
				'lwtv_meili_index_settings_invalid',
				__( 'Unknown index.', 'lwtv-underscores' ),
				array(
					'status' => 400,
					'errors' => array( 'type' => __( 'Unknown index.', 'lwtv-underscores' ) ),
				)
			);
		}

		return $index;
	}

	/**
	 * The editable setting named by `key`, or a 400.
	 *
	 * @param array $body Request body.
	 * @return string|\WP_Error
	 */
	private function key_from( array $body ) {
		$key = $body['key'] ?? null;
		if ( ! is_string( $key ) || ! in_array( $key, Index_Defaults::EDITABLE, true ) ) {
			return new \WP_Error(
				'lwtv_meili_index_settings_invalid',
				__( 'Unknown setting.', 'lwtv-underscores' ),
				array(
					'status' => 400,
					'errors' => array( 'key' => __( 'Unknown setting.', 'lwtv-underscores' ) ),
				)
			);
		}

		return $key;
	}

	/**
	 * Apply the saved settings now if they can be, and say what happened.
	 *
	 * @param Index $index Index.
	 * @return \WP_REST_Response
	 */
	private function applied( Index $index ): \WP_REST_Response {
		$result = $this->jobs->apply_now( $index );

		return rest_ensure_response(
			array(
				'index'   => $this->row( $index ),
				'applied' => $result['applied'],
				'reason'  => $result['reason'],
			)
		);
	}

	/**
	 * One index's row.
	 *
	 * @param Index $index Index.
	 * @return array
	 */
	private function row( Index $index ): array {
		$type  = $index->type();
		$state = $this->store->state( $index );

		return array(
			'type'                => $type,
			'label'               => $index->label(),
			'settings'            => array_intersect_key( $state['settings'], array_flip( Index_Defaults::EDITABLE ) ),
			'defaults'            => $this->store->defaults( $index ),
			'customised'          => $state['customised'],
			'stale'               => $state['stale'],
			'invalid'             => $state['invalid'],
			'fields'              => Index_Defaults::fields( $type ),
			'private'             => Index_Defaults::private_fields( $type ),
			'required_filterable' => Index_Defaults::REQUIRED_FILTERABLE,
			'is_default'          => empty( $state['customised'] ),
			'job'                 => $this->jobs->refresh( $type ),
		);
	}
}
