<?php
/**
 * Name: Search Analytics REST
 * Description: The REST API behind Search → Analytics.
 *
 * Admins only (manage_options), with the standard REST nonce. Reads the
 * search log through Search_Log_Store and shapes it with Build\Search_Log_Report.
 *
 * - GET    lwtv/v1/meili-analytics?range=7|30|90  {days, start, end, summary, zero, top, slow}
 * - DELETE lwtv/v1/meili-analytics                 delete every logged search: {deleted}
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\_Components\Meilisearch;
use LWTV\Meilisearch\Build\Search_Log_Range;
use LWTV\Meilisearch\Build\Search_Log_Report;

class Search_Analytics_Rest {

	const ROUTE      = '/meili-analytics';
	const CAPABILITY = 'manage_options';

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
		$allowed = array( $this, 'allowed' );

		register_rest_route(
			Meilisearch::API_VERSION,
			self::ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read' ),
					'permission_callback' => $allowed,
					'args'                => array(
						// Anything but 7/30/90 becomes 7 (Search_Log_Range::days()), so no enum.
						'range' => array(
							'type' => 'string',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'clear' ),
					'permission_callback' => $allowed,
				),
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
	 * GET: the cards and the three tables for a range.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function read( \WP_REST_Request $request ): \WP_REST_Response {
		$days   = Search_Log_Range::days( $request->get_param( 'range' ) );
		$bounds = Search_Log_Range::bounds( $days, time(), wp_timezone() );
		$start  = $bounds['start'];
		$end    = $bounds['end'];

		return rest_ensure_response(
			array(
				'days'    => $days,
				'start'   => $start,
				'end'     => $end,
				'summary' => Search_Log_Report::summary( Search_Log_Store::summary( $start, $end ) ),
				'zero'    => Search_Log_Report::rows( Search_Log_Store::zero( $start, $end ) ),
				'top'     => Search_Log_Report::rows( Search_Log_Store::top( $start, $end ) ),
				'slow'    => Search_Log_Report::rows( Search_Log_Store::slow( $start, $end ) ),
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
}
