<?php
/**
 * Name: Search Analytics REST
 * Description: The REST API behind Search → Analytics.
 *
 * Reading (the two GETs) is open to editors (edit_others_posts); every write
 * (clear, dismiss, undo) stays admins only (manage_options). Each route checks
 * on its own, whatever the screen shows. All need the standard REST nonce. Reads the
 * search log through Search_Log_Store and shapes it with Build\Search_Log_Report.
 *
 * - GET    lwtv/v1/meili-analytics?range=7|30|90  {days, start, end, summary, change, daily,
 *                                                 worklist, zero, top, slow}
 * - DELETE lwtv/v1/meili-analytics                 delete every logged search: {deleted}
 * - GET    lwtv/v1/meili-analytics/dismissals      the dismissed term scopes: [{term, scope, dismissed_at, by}]
 * - POST   lwtv/v1/meili-analytics/dismissals      dismiss {term, scopes[]}: {dismissed}
 * - DELETE lwtv/v1/meili-analytics/dismissals      undo {term, scope}: {undone}
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\_Components\Meilisearch;
use LWTV\Meilisearch\Build\Search_Log_Daily;
use LWTV\Meilisearch\Build\Search_Log_Entry;
use LWTV\Meilisearch\Build\Search_Log_Range;
use LWTV\Meilisearch\Build\Search_Log_Report;
use LWTV\Meilisearch\Build\Search_Log_Worklist;
use LWTV\Rest_API\Schemas\Admin_Schema;

class Search_Analytics_Rest {

	const ROUTE            = '/meili-analytics';
	const DISMISSALS_ROUTE = '/meili-analytics/dismissals';
	const CAPABILITY       = 'manage_options';
	const VIEW_CAPABILITY  = 'edit_others_posts';

	/**
	 * Most worklist items one response carries; the counts cover them all.
	 */
	const WORKLIST_ITEMS = 500;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function routes(): void {
		$can_read   = array( $this, 'can_read' );
		$can_manage = array( $this, 'allowed' );

		register_rest_route(
			Meilisearch::API_VERSION,
			self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read' ),
					'permission_callback' => $can_read,
					'show_in_index'       => false,
					'args'                => array(
						// Anything but 7/30/90 becomes 7 (Search_Log_Range::days()), so no enum.
						'range' => array(
							'type'        => 'string',
							'description' => __( 'Days to report: 7, 30 or 90. Anything else is 7.', 'lwtv-underscores' ),
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'clear' ),
					'permission_callback' => $can_manage,
					'show_in_index'       => false,
				),
				'schema' => array( Admin_Schema::class, 'analytics' ),
			)
		);

		$term = array(
			'type'     => 'string',
			'required' => true,
		);

		register_rest_route(
			Meilisearch::API_VERSION,
			self::DISMISSALS_ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'dismissals' ),
					'permission_callback' => $can_read,
					'show_in_index'       => false,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'dismiss' ),
					'permission_callback' => $can_manage,
					'show_in_index'       => false,
					'args'                => array(
						'term'   => $term,
						'scopes' => array(
							'type'        => 'array',
							'description' => __( 'Scopes to dismiss the term from.', 'lwtv-underscores' ),
							'required'    => true,
							'items'       => array(
								'type' => 'string',
								'enum' => Search_Log_Entry::SCOPES,
							),
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'undo' ),
					'permission_callback' => $can_manage,
					'show_in_index'       => false,
					'args'                => array(
						'term'  => $term,
						'scope' => array(
							'type'        => 'string',
							'description' => __( 'The scope to undo.', 'lwtv-underscores' ),
							'required'    => true,
							'enum'        => Search_Log_Entry::SCOPES,
						),
					),
				),
				'schema' => array( Admin_Schema::class, 'dismissals' ),
			)
		);
	}

	/**
	 * Writes: admins only.
	 *
	 * @return bool
	 */
	public function allowed(): bool {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Reads: editors and up.
	 *
	 * @return bool
	 */
	public function can_read(): bool {
		return current_user_can( self::VIEW_CAPABILITY );
	}

	/**
	 * GET: the cards and the three tables for a range.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function read( \WP_REST_Request $request ): \WP_REST_Response {
		$now      = time();
		$tz       = wp_timezone();
		$days     = Search_Log_Range::days( $request->get_param( 'range' ) );
		$bounds   = Search_Log_Range::bounds( $days, $now, $tz );
		$start    = $bounds['start'];
		$end      = $bounds['end'];
		$previous = Search_Log_Range::previous( $days, $now, $tz );

		$summary = Search_Log_Report::summary( Search_Log_Store::summary( $start, $end ) )
			+ Search_Log_Report::timing( Search_Log_Store::timing( $start, $end ) );
		$before  = Search_Log_Report::summary( Search_Log_Store::summary( $previous['start'], $previous['end'] ) )
			+ Search_Log_Report::timing( Search_Log_Store::timing( $previous['start'], $previous['end'] ) );

		$worklist          = Search_Log_Worklist::build(
			Search_Log_Store::worklist( $start, $end ),
			array(
				'previous'  => Search_Log_Store::failed_terms( $previous['start'], $previous['end'] ),
				'dismissed' => Search_Log_Dismissals::all(),
			)
		);
		$worklist['total'] = count( $worklist['items'] );
		$worklist['items'] = array_slice( $worklist['items'], 0, self::WORKLIST_ITEMS );

		return rest_ensure_response(
			array(
				'days'     => $days,
				'start'    => $start,
				'end'      => $end,
				'summary'  => $summary,
				'change'   => Search_Log_Report::change( $summary, $before ),
				'daily'    => Search_Log_Daily::series( Search_Log_Store::daily( $start, $end ), $days, $now, $tz ),
				'worklist' => $worklist,
				'zero'     => Search_Log_Report::rows( Search_Log_Store::zero( $start, $end ) ),
				'top'      => Search_Log_Report::rows( Search_Log_Store::top( $start, $end ) ),
				'slow'     => Search_Log_Report::rows( Search_Log_Store::slow( $start, $end ) ),
			)
		);
	}

	/**
	 * DELETE: every logged search.
	 *
	 * @return \WP_REST_Response
	 */
	public function clear(): \WP_REST_Response {
		return rest_ensure_response( array( 'deleted' => Search_Log_Store::clear() ) );
	}

	/**
	 * GET dismissals: every dismissed term scope, newest first.
	 *
	 * @return \WP_REST_Response
	 */
	public function dismissals(): \WP_REST_Response {
		$names = array();
		$out   = array();

		foreach ( Search_Log_Dismissals::recent() as $row ) {
			$user_id = (int) $row['user_id'];
			if ( ! isset( $names[ $user_id ] ) ) {
				$user              = $user_id > 0 ? get_userdata( $user_id ) : false;
				$names[ $user_id ] = $user ? $user->display_name : '';
			}

			$out[] = array(
				'term'         => (string) $row['term'],
				'scope'        => (string) $row['scope'],
				// Site time, for display.
				'dismissed_at' => get_date_from_gmt( (string) $row['dismissed_at'], 'Y-m-d H:i' ),
				'by'           => $names[ $user_id ],
			);
		}

		return rest_ensure_response( $out );
	}

	/**
	 * POST dismissals: dismiss a term in each of the given scopes.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dismiss( \WP_REST_Request $request ) {
		$term   = (string) $request->get_param( 'term' );
		$scopes = array_unique( array_map( 'strval', (array) $request->get_param( 'scopes' ) ) );
		$done   = 0;

		foreach ( $scopes as $scope ) {
			if ( Search_Log_Dismissals::dismiss( $term, $scope, get_current_user_id() ) ) {
				++$done;
			}
		}

		if ( 0 === $done ) {
			return new \WP_Error( 'lwtv_search_dismiss_failed', __( 'Could not dismiss that search.', 'lwtv-underscores' ), array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'dismissed' => $done ) );
	}

	/**
	 * DELETE dismissals: undo one term scope's dismissal.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function undo( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response(
			array( 'undone' => Search_Log_Dismissals::undo( (string) $request->get_param( 'term' ), (string) $request->get_param( 'scope' ) ) )
		);
	}
}
