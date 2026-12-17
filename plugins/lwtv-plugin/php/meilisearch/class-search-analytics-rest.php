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
 * - GET    lwtv/v1/meili-analytics/alias?term=     the Add as alias form (#880): {term, problem, groups, conflicts}
 * - POST   lwtv/v1/meili-analytics/alias           add {term, taxonomy, term_id} to the term's Other Names: {added, ...}
 * - DELETE lwtv/v1/meili-analytics/alias           undo: take {term} off that term's Other Names: {removed}
 *
 * The alias routes are admins only too, like every other worklist write,
 * and also check edit_term on the term itself. Saving or undoing flushes
 * Term_Lookup in this (web) request, so the Redis object cache drops it.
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
use LWTV\Meilisearch\Build\Search_Log_Mask;
use LWTV\Meilisearch\Build\Search_Log_Range;
use LWTV\Meilisearch\Build\Search_Log_Report;
use LWTV\Meilisearch\Build\Search_Log_Worklist;
use LWTV\Meilisearch\Build\Term_Alias;
use LWTV\Meilisearch\Build\Term_Groups;
use LWTV\Meilisearch\Build\Term_Match;
use LWTV\Rest_API\Schemas\Admin_Schema;

class Search_Analytics_Rest {

	const ROUTE            = '/meili-analytics';
	const DISMISSALS_ROUTE = '/meili-analytics/dismissals';
	const ALIAS_ROUTE      = '/meili-analytics/alias';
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

		$target = array(
			'term'     => $term,
			'taxonomy' => array(
				'type'        => 'string',
				'description' => __( 'The term\'s taxonomy: one Term_Groups::all() covers.', 'lwtv-underscores' ),
				'required'    => true,
				'enum'        => array_keys( Term_Groups::all() ),
			),
			'term_id'  => array(
				'type'        => 'integer',
				'description' => __( 'The term to add the alias to, or take it off.', 'lwtv-underscores' ),
				'required'    => true,
				'minimum'     => 1,
			),
		);

		register_rest_route(
			Meilisearch::API_VERSION,
			self::ALIAS_ROUTE,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'alias_form' ),
					'permission_callback' => $can_manage,
					'show_in_index'       => false,
					'args'                => array( 'term' => $term ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_alias' ),
					'permission_callback' => $can_manage,
					'show_in_index'       => false,
					'args'                => $target,
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_alias' ),
					'permission_callback' => $can_manage,
					'show_in_index'       => false,
					'args'                => $target,
				),
				'schema' => array( Admin_Schema::class, 'alias' ),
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

	/**
	 * GET alias: everything the Add as alias form needs for one search, so
	 * it is a single request: whether the search can be an alias at all,
	 * every taxonomy term search covers with every term (no posts yet
	 * included, placeholders such as "unknown" left out), the warnings that
	 * depend on the taxonomy (leading words, trigger phrases), and the
	 * terms it already finds by name, slug or alias.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function alias_form( \WP_REST_Request $request ): \WP_REST_Response {
		$search  = Term_Alias::clean( (string) $request->get_param( 'term' ) );
		$problem = $this->alias_problem( (string) $request->get_param( 'term' ) );
		$terms   = $this->all_terms();
		$groups  = array();

		if ( '' === $problem ) {
			foreach ( Term_Groups::all() as $taxonomy => $group ) {
				if ( empty( $terms[ $taxonomy ] ) ) {
					continue;
				}
				$groups[] = array(
					'taxonomy' => $taxonomy,
					'label'    => $this->taxonomy_label( $taxonomy, (string) ( $group['tab'] ?? '' ) ),
					'leading'  => Term_Alias::leading( $search, $group, 'remove_accents' ),
					'phrased'  => Term_Alias::phrased( $search, $group ),
					'terms'    => array_map(
						static fn( $t ) => array(
							'id'    => $t['id'],
							'name'  => $t['name'],
							'count' => $t['count'],
						),
						$terms[ $taxonomy ]
					),
				);
			}
		}

		return rest_ensure_response(
			array(
				'term'      => $search,
				'problem'   => $problem,
				'groups'    => $groups,
				'conflicts' => '' === $problem ? Term_Alias::conflicts( $search, $terms, 'remove_accents' ) : array(),
			)
		);
	}

	/**
	 * POST alias: add the search to the term's Other Names and drop the
	 * term lookup, so search finds it on the next request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_alias( \WP_REST_Request $request ) {
		$raw_term = (string) $request->get_param( 'term' );
		$problem  = $this->alias_problem( $raw_term );
		if ( '' !== $problem ) {
			return new \WP_Error( 'lwtv_alias_' . $problem, $this->problem_message( $problem ), array( 'status' => 400 ) );
		}

		$target = $this->alias_target( $request );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$alias = Term_Alias::clean( $raw_term );
		$field = (string) get_term_meta( $target->term_id, Term_Lookup::FIELD, true );
		if ( Term_Alias::has( $field, $alias, 'remove_accents' ) ) {
			return new \WP_Error( 'lwtv_alias_exists', __( 'That term already has this alias.', 'lwtv-underscores' ), array( 'status' => 409 ) );
		}

		update_term_meta( $target->term_id, Term_Lookup::FIELD, Term_Alias::append( $field, $alias ) );
		Term_Lookup::flush();

		return rest_ensure_response(
			array(
				'added'    => true,
				'alias'    => $alias,
				'taxonomy' => $target->taxonomy,
				'term_id'  => $target->term_id,
				'name'     => html_entity_decode( $target->name, ENT_QUOTES, 'UTF-8' ),
				'edit_url' => (string) get_edit_term_link( $target, $target->taxonomy ),
			)
		);
	}

	/**
	 * DELETE alias: the undo. Takes the search off the term's Other Names,
	 * wherever it is in the field, and drops the term lookup.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_alias( \WP_REST_Request $request ) {
		$target = $this->alias_target( $request );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$alias   = (string) $request->get_param( 'term' );
		$field   = (string) get_term_meta( $target->term_id, Term_Lookup::FIELD, true );
		$removed = Term_Alias::has( $field, $alias, 'remove_accents' );
		if ( $removed ) {
			update_term_meta( $target->term_id, Term_Lookup::FIELD, Term_Alias::remove( $field, $alias, 'remove_accents' ) );
			Term_Lookup::flush();
		}

		return rest_ensure_response( array( 'removed' => $removed ) );
	}

	/**
	 * Why a search can't be an alias ('' when it can). Besides Term_Alias's
	 * own reasons, an actor's other name (a dead name) is 'hidden': aliases
	 * are public in lwtv/v1/search-terms. Fails closed: if the masked-name
	 * list can't be read, nothing can be added.
	 *
	 * @param string $term Search term.
	 * @return string
	 */
	private function alias_problem( string $term ): string {
		$problem = Term_Alias::problem( $term, 'remove_accents' );
		if ( '' !== $problem ) {
			return $problem;
		}

		$names = Search_Log_Masks::names();
		if ( null === $names ) {
			return 'unchecked';
		}
		[ $one, $two ] = Search_Log_Masks::typo_sizes();

		return Search_Log_Mask::masked( Term_Alias::clean( $term ), $names, 'remove_accents', $one, $two ) ? 'hidden' : '';
	}

	/**
	 * The error text for a problem code.
	 *
	 * @param string $problem From alias_problem().
	 * @return string
	 */
	private function problem_message( string $problem ): string {
		switch ( $problem ) {
			case 'hidden':
				return __( 'A hidden name can never be an alias.', 'lwtv-underscores' );
			case 'separator':
				return __( 'An alias can\'t contain a comma or a line break.', 'lwtv-underscores' );
			case 'short':
				return __( 'That search is too short to be an alias.', 'lwtv-underscores' );
			case 'unchecked':
				return __( 'Could not check the search against hidden names. Try again later.', 'lwtv-underscores' );
			default:
				return __( 'There is no search to add.', 'lwtv-underscores' );
		}
	}

	/**
	 * The term an alias request names, if it is in that taxonomy and the
	 * user may edit it.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_Term|\WP_Error
	 */
	private function alias_target( \WP_REST_Request $request ) {
		$taxonomy = (string) $request->get_param( 'taxonomy' );
		$term_id  = (int) $request->get_param( 'term_id' );
		$term     = array_key_exists( $taxonomy, Term_Groups::all() ) ? get_term( $term_id, $taxonomy ) : null;

		if ( ! $term instanceof \WP_Term ) {
			return new \WP_Error( 'lwtv_alias_no_term', __( 'That term does not exist.', 'lwtv-underscores' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_term', $term->term_id ) ) {
			return new \WP_Error( 'lwtv_alias_forbidden', __( 'You can\'t edit that term.', 'lwtv-underscores' ), array( 'status' => 403 ) );
		}

		return $term;
	}

	/**
	 * Every term in each taxonomy term search covers, posts or not, minus
	 * the group's placeholders (which never match).
	 *
	 * @return array<string, array<int, array{id: int, name: string, slug: string, count: int, aliases: string[]}>>
	 */
	private function all_terms(): array {
		$out = array();
		foreach ( Term_Groups::all() as $taxonomy => $group ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'orderby'    => 'name',
				)
			);
			if ( ! is_array( $terms ) ) {
				continue;
			}
			$exclude = array_map( 'strval', (array) ( $group['exclude'] ?? array() ) );
			foreach ( $terms as $term ) {
				if ( ! $term instanceof \WP_Term || in_array( $term->slug, $exclude, true ) ) {
					continue;
				}
				$out[ $taxonomy ][] = array(
					'id'      => $term->term_id,
					'name'    => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
					'slug'    => $term->slug,
					'count'   => (int) $term->count,
					'aliases' => Term_Match::aliases( (string) get_term_meta( $term->term_id, Term_Lookup::FIELD, true ) ),
				);
			}
		}

		return $out;
	}

	/**
	 * A taxonomy's name for the dropdown, with its results tab, because the
	 * character and actor identities share names ("Sexuality (characters)").
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $tab      Results tab: shows, characters, actors.
	 * @return string
	 */
	private function taxonomy_label( string $taxonomy, string $tab ): string {
		$object = get_taxonomy( $taxonomy );
		$name   = $object ? (string) $object->labels->singular_name : $taxonomy;
		$tabs   = array(
			'shows'      => __( 'shows', 'lwtv-underscores' ),
			'characters' => __( 'characters', 'lwtv-underscores' ),
			'actors'     => __( 'actors', 'lwtv-underscores' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			return $name;
		}

		/* translators: 1: taxonomy name, e.g. "Sexuality", 2: what it describes: shows, characters or actors. */
		return sprintf( __( '%1$s (%2$s)', 'lwtv-underscores' ), $name, $tabs[ $tab ] );
	}
}
