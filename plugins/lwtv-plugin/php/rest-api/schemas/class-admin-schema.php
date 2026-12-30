<?php
/**
 * Name: Admin Schema
 * Description: Args and response schemas for the admin lwtv/v1 routes:
 * the Meilisearch settings pages, the search-log beacon and the actor
 * name check. Most need manage_options; search analytics reads are open
 * to editors, and the name check needs edit_actors.
 *
 * These routes are hidden from the public REST index (show_in_index false)
 * and only appear in `wp lwtv api-docs --include-private`. Hiding changes
 * discovery, not access: permissions are unchanged.
 *
 * Body args here are documented-only and never `required`: the callbacks
 * read get_json_params() and answer their own 400 with field errors, and a
 * core `required` would answer rest_missing_callback_param first instead.
 *
 * Response schemas describe the top-level keys; the admin React apps are
 * the only clients.
 *
 * Pure: no WordPress calls, so it is unit-tested.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Schemas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Media\Build\Ai_Answer;
use LWTV\Meilisearch\Build\Index_Defaults;
use LWTV\Meilisearch\Build\Index_Job;
use LWTV\Meilisearch\Build\Search_Log_Entry;
use LWTV\Meilisearch\Build\Search_Settings;
use LWTV\Rest_API\Build\Route_Args;
use LWTV\Rest_API\Build\Schema;

class Admin_Schema {

	/**
	 * Description shared by every `type` naming a Meilisearch index.
	 *
	 * @return string
	 */
	private static function index_type(): string {
		return __( 'Index type, e.g. shows, characters, actors, content. Unknown types answer 400 with errors.type.', 'lwtv-underscores' );
	}

	/**
	 * A required-in-practice body field.
	 *
	 * @param string|array $type        JSON type.
	 * @param string       $description Description.
	 * @param array        $extra       More keywords.
	 * @return array
	 */
	private static function body( $type, string $description, array $extra = array() ): array {
		return Route_Args::documented( $type, $description, $extra );
	}

	/**
	 * Mark an existing (enforced) arg with a description, keeping its
	 * validation exactly as registered.
	 *
	 * @param array  $arg         Registered arg.
	 * @param string $description Description.
	 * @return array
	 */
	public static function describe( array $arg, string $description ): array {
		return array( 'description' => $description ) + $arg;
	}

	/**
	 * POST /meili-settings body.
	 *
	 * @return array
	 */
	public static function settings_args(): array {
		return array(
			'switch'     => self::body( 'string', __( 'Who gets Meilisearch search.', 'lwtv-underscores' ), array( 'enum' => Search_Settings::SWITCHES ) ),
			'timeout_ms' => self::body( 'integer', __( 'Search timeout in milliseconds, within the limits GET returns.', 'lwtv-underscores' ) ),
			'url'        => self::body( 'string', __( 'Meilisearch server URL (https). Refused with 409 when set in wp-config.', 'lwtv-underscores' ) ),
			'prefix'     => self::body( 'string', __( 'Index name prefix: letters, digits, _ and -, at most 40.', 'lwtv-underscores' ) ),
		);
	}

	/**
	 * /meili-settings response.
	 *
	 * @return array
	 */
	public static function settings(): array {
		return Schema::route(
			__( 'Search settings', 'lwtv-underscores' ),
			__( 'Read or save the Meilisearch switch, timeout and connection. POST answers the same shape (plus connection_busy or health when the connection changed); 400 lwtv_meili_settings_invalid, 409 lwtv_meili_settings_busy or lwtv_meili_settings_locked on failure.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'settings'        => Schema::scalar( 'object', __( 'switch, timeout_ms, url, prefix.', 'lwtv-underscores' ) ),
					'connection'      => Schema::scalar( 'object' ),
					'effective'       => Schema::scalar( 'object' ),
					'constant'        => Schema::scalar( 'object', __( 'Values fixed in wp-config.', 'lwtv-underscores' ) ),
					'limits'          => Schema::scalar( 'object', __( 'timeout_min, timeout_max, timeout_step.', 'lwtv-underscores' ) ),
					'seeded'          => Schema::scalar( 'boolean' ),
					'blocked'         => Schema::scalar( array( 'string', 'null' ), __( 'unconfigured, search_key_is_index_key, or null.', 'lwtv-underscores' ) ),
					'connection_busy' => Schema::scalar( 'string', __( 'POST only: why a connection change was held back.', 'lwtv-underscores' ) ),
					'health'          => Schema::scalar( 'object', __( 'POST only, when the connection changed: ok, message, access, prefix.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /meili-settings/status response.
	 *
	 * @return array
	 */
	public static function status(): array {
		return Schema::route(
			__( 'Search status', 'lwtv-underscores' ),
			__( 'Server health, keys, Action Scheduler state and every index.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'server'           => Schema::scalar( 'object', __( 'ok, message.', 'lwtv-underscores' ) ),
					'host'             => Schema::scalar( 'string' ),
					'host_source'      => Schema::scalar( 'string' ),
					'prefix'           => Schema::scalar( 'string' ),
					'prefix_source'    => Schema::scalar( 'string' ),
					'keys'             => Schema::scalar( 'object' ),
					'action_scheduler' => Schema::scalar( array( 'object', 'boolean', 'string' ) ),
					'switch'           => Schema::scalar( 'object', __( 'mode, source (option or constant), raw.', 'lwtv-underscores' ) ),
					'timeout_ms'       => Schema::scalar( 'integer' ),
					'indexes'          => Schema::list_of( Schema::scalar( 'object' ), __( 'type, uid, label, state, documents, count (expected, actual, gap, allowed, drifted), indexing, drift and match flags, job.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /meili-settings/tasks response.
	 *
	 * @return array
	 */
	public static function tasks(): array {
		return Schema::route(
			__( 'Search tasks', 'lwtv-underscores' ),
			__( 'Recent Meilisearch tasks.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'tasks' => Schema::list_of( Schema::scalar( 'object' ) ),
					'error' => Schema::scalar( 'string', __( 'Empty when the tasks loaded.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * Describe the registered POST /meili-settings/jobs args.
	 *
	 * @param array $args Registered args (type, kind).
	 * @return array
	 */
	public static function jobs_args( array $args ): array {
		$args['type'] = self::describe( $args['type'], self::index_type() );
		$args['kind'] = self::describe(
			$args['kind'],
			sprintf(
				/* translators: %s: comma-separated job kinds. */
				__( 'Job kind: %s. Anything else answers 400 lwtv_meili_job_invalid.', 'lwtv-underscores' ),
				implode( ', ', Index_Job::KINDS )
			)
		);
		return $args;
	}

	/**
	 * DELETE /meili-settings/jobs/{type} args.
	 *
	 * @return array
	 */
	public static function job_cancel_args(): array {
		return array(
			'type' => Route_Args::path( 'string', self::index_type() ),
		);
	}

	/**
	 * /meili-settings/jobs response.
	 *
	 * @return array
	 */
	public static function jobs(): array {
		return Schema::route(
			__( 'Index jobs', 'lwtv-underscores' ),
			__( 'Start (POST, 201) or cancel (DELETE) an apply, setup or reindex job. 400 lwtv_meili_job_invalid or lwtv_meili_job_type, 409 lwtv_meili_job_refused, 404 lwtv_meili_job_none.', 'lwtv-underscores' ),
			Schema::obj( array( 'job' => Schema::scalar( array( 'object', 'null' ) ) ) )
		);
	}

	/**
	 * Body for typo and index-settings saves.
	 *
	 * @param string $settings Description of `settings`.
	 * @return array
	 */
	public static function index_settings_args( string $settings ): array {
		return array(
			'type'     => self::body( 'string', self::index_type() ),
			'settings' => self::body( 'object', $settings ),
		);
	}

	/**
	 * Body for typo reset.
	 *
	 * @return array
	 */
	public static function type_only_args(): array {
		return array(
			'type' => self::body( 'string', self::index_type() ),
		);
	}

	/**
	 * Body for index-settings reset and keep.
	 *
	 * @param bool $key_required Keep needs a key; reset doesn't.
	 * @return array
	 */
	public static function index_key_args( bool $key_required ): array {
		$key = $key_required
			? __( 'The setting to keep. Required.', 'lwtv-underscores' )
			: __( 'One setting to reset. Leave it out to reset them all.', 'lwtv-underscores' );
		return array(
			'type' => self::body( 'string', self::index_type() ),
			'key'  => self::body( 'string', $key, array( 'enum' => Index_Defaults::EDITABLE ) ),
		);
	}

	/**
	 * /meili-settings/typo response.
	 *
	 * @return array
	 */
	public static function typo(): array {
		return Schema::route(
			__( 'Typo tolerance', 'lwtv-underscores' ),
			__( 'Typo tolerance per index. GET answers every index; POST and /reset answer the changed one. 400 lwtv_meili_typo_invalid with field errors.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'indexes' => Schema::list_of( Schema::scalar( 'object' ), __( 'GET only.', 'lwtv-underscores' ) ),
					'limits'  => Schema::scalar( 'object', __( 'GET only.', 'lwtv-underscores' ) ),
					'index'   => Schema::scalar( 'object', __( 'POST only.', 'lwtv-underscores' ) ),
					'applied' => Schema::scalar( array( 'boolean', 'object', 'null' ), __( 'POST only.', 'lwtv-underscores' ) ),
					'reason'  => Schema::scalar( array( 'string', 'null' ), __( 'POST only.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /meili-settings/index-settings response.
	 *
	 * @return array
	 */
	public static function index_settings(): array {
		return Schema::route(
			__( 'Index settings', 'lwtv-underscores' ),
			__( 'Searchable, ranking, filterable, sortable and stop-word settings per index. GET answers every index; POST, /reset and /keep answer the changed one. 400 lwtv_meili_index_settings_invalid with field errors.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'indexes'  => Schema::list_of( Schema::scalar( 'object' ), __( 'GET only.', 'lwtv-underscores' ) ),
					'limits'   => Schema::scalar( 'object', __( 'GET only.', 'lwtv-underscores' ) ),
					'built_in' => Schema::scalar( array( 'object', 'array' ), __( 'GET only.', 'lwtv-underscores' ) ),
					'index'    => Schema::scalar( 'object', __( 'POST only.', 'lwtv-underscores' ) ),
					'applied'  => Schema::scalar( array( 'boolean', 'object', 'null' ), __( 'POST only.', 'lwtv-underscores' ) ),
					'reason'   => Schema::scalar( array( 'string', 'null' ), __( 'POST only.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /meili-settings/dictionary response.
	 *
	 * @return array
	 */
	public static function dictionary(): array {
		return Schema::route(
			__( 'Search dictionary', 'lwtv-underscores' ),
			__( 'Words Meilisearch keeps whole. POST answers the same shape; 400 lwtv_meili_dictionary_invalid with errors and warnings.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'terms'    => Schema::list_of( Schema::scalar( 'string' ) ),
					'warnings' => Schema::list_of( Schema::scalar( 'string' ) ),
					'limits'   => Schema::scalar( 'object', __( 'max_terms, max_length.', 'lwtv-underscores' ) ),
					'indexes'  => Schema::list_of( Schema::scalar( 'object' ) ),
					'applied'  => Schema::scalar( array( 'object', 'array' ), __( 'Keyed by index type.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /meili-rules response.
	 *
	 * @return array
	 */
	public static function rules(): array {
		return Schema::route(
			__( 'Search rules', 'lwtv-underscores' ),
			__( 'Synonyms. GET answers rules, applied state, warnings, export, stop words and indexes; POST and /import answer rules, export, applied, errors and warnings (400 lwtv_meili_rules_invalid or lwtv_meili_import_invalid); /apply answers applied.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'rules'      => Schema::scalar( 'object', __( 'synonyms.', 'lwtv-underscores' ) ),
					'applied'    => Schema::scalar( array( 'object', 'array', 'boolean', 'null' ) ),
					'warnings'   => Schema::list_of( Schema::scalar( array( 'string', 'object' ) ) ),
					'errors'     => Schema::list_of( Schema::scalar( array( 'string', 'object' ) ) ),
					'export'     => Schema::scalar( array( 'object', 'string' ) ),
					'stop_words' => Schema::scalar( array( 'object', 'array' ) ),
					'indexes'    => Schema::list_of( Schema::scalar( 'object' ) ),
					'starter'    => Schema::scalar( array( 'object', 'array', 'null' ), __( 'Suggested rules, only while the list is empty.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /meili-rules/test response.
	 *
	 * @return array
	 */
	public static function rules_test(): array {
		return Schema::route(
			__( 'Test search rules', 'lwtv-underscores' ),
			__( 'The top three hits per index for a query. 502 lwtv_meili_rules_test when Meilisearch fails.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'results' => Schema::list_of( Schema::scalar( 'object' ), __( 'type, label, hits[{id, title}].', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /meili-compare response.
	 *
	 * @return array
	 */
	public static function compare(): array {
		return Schema::route(
			__( 'Search comparison', 'lwtv-underscores' ),
			__( 'Results from WordPress search for a query, to compare against Meilisearch.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'hits' => Schema::list_of( Schema::scalar( 'object' ) ),
					'ms'   => Schema::scalar( array( 'integer', 'number' ), __( 'Time taken, in milliseconds.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /meili-analytics response.
	 *
	 * @return array
	 */
	public static function analytics(): array {
		return Schema::route(
			__( 'Search analytics', 'lwtv-underscores' ),
			__( 'GET (editors and up): the search report for a range. DELETE (admins): clear the log, answering {deleted}.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'days'     => Schema::scalar( 'integer' ),
					'start'    => Schema::scalar( 'string' ),
					'end'      => Schema::scalar( 'string' ),
					'summary'  => Schema::scalar( 'object' ),
					'change'   => Schema::scalar( array( 'object', 'null' ) ),
					'daily'    => Schema::scalar( 'object', __( 'unit (day or week) and points[{start, end, total, zero_rate}].', 'lwtv-underscores' ) ),
					'worklist' => Schema::scalar( 'object', __( 'items (at most 500), total.', 'lwtv-underscores' ) ),
					'zero'     => Schema::list_of( Schema::scalar( 'object' ) ),
					'top'      => Schema::list_of( Schema::scalar( 'object' ) ),
					'slow'     => Schema::list_of( Schema::scalar( 'object' ) ),
					'deleted'  => Schema::scalar( 'integer', __( 'DELETE only.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * /meili-analytics/dismissals response.
	 *
	 * @return array
	 */
	public static function dismissals(): array {
		return Schema::route(
			__( 'Dismissed searches', 'lwtv-underscores' ),
			__( 'Searches hidden from the worklist. GET (editors and up) lists them; POST (admins) dismisses a term (400 lwtv_search_dismiss_failed when nothing was); DELETE (admins) undoes one scope.', 'lwtv-underscores' ),
			Schema::variants(
				array(
					'GET'    => Schema::list_of(
						Schema::obj(
							array(
								'term'         => Schema::scalar( 'string' ),
								'scope'        => Schema::scalar( 'string', '', array( 'enum' => Search_Log_Entry::SCOPES ) ),
								'dismissed_at' => Schema::scalar( 'string', __( 'Y-m-d H:i, site time.', 'lwtv-underscores' ) ),
								'by'           => Schema::scalar( array( 'string', 'integer', 'null' ) ),
							)
						)
					),
					'POST'   => Schema::obj( array( 'dismissed' => Schema::scalar( 'integer' ) ) ),
					'DELETE' => Schema::obj( array( 'undone' => Schema::scalar( array( 'integer', 'boolean' ) ) ) ),
				)
			)
		);
	}

	/**
	 * /meili-analytics/alias response (#880).
	 *
	 * @return array
	 */
	public static function alias(): array {
		$conflict = Schema::obj(
			array(
				'taxonomy' => Schema::scalar( 'string' ),
				'term_id'  => Schema::scalar( 'integer' ),
				'name'     => Schema::scalar( 'string' ),
				'kind'     => Schema::scalar( 'string', '', array( 'enum' => array( 'name', 'slug', 'alias' ) ) ),
			)
		);

		return Schema::route(
			__( 'Search alias', 'lwtv-underscores' ),
			__( 'Admins only: add a failed search to a term\'s Other Names from Search → Analytics. GET ?term= gives the form (problem: \'\' or empty, hidden, separator, short, unchecked; groups with every term, posts or not, and the leading words and trigger phrases for each; conflicts: terms the search already matches by name, slug or alias). POST {term, taxonomy, term_id} adds it (400 lwtv_alias_<problem>, 404 lwtv_alias_no_term, 403 lwtv_alias_forbidden, 409 lwtv_alias_exists). DELETE with the same body takes it off again. Both flush the public lwtv/v1/search-terms lookup.', 'lwtv-underscores' ),
			Schema::variants(
				array(
					'GET'    => Schema::obj(
						array(
							'term'      => Schema::scalar( 'string' ),
							'problem'   => Schema::scalar( 'string' ),
							'groups'    => Schema::list_of(
								Schema::obj(
									array(
										'taxonomy' => Schema::scalar( 'string' ),
										'label'    => Schema::scalar( 'string' ),
										'leading'  => Schema::list_of( Schema::scalar( 'string' ) ),
										'phrased'  => Schema::list_of( Schema::scalar( 'string' ) ),
										'terms'    => Schema::list_of( Schema::scalar( 'object', __( 'id, name, count.', 'lwtv-underscores' ) ) ),
									)
								)
							),
							'conflicts' => Schema::list_of( $conflict ),
						)
					),
					'POST'   => Schema::obj(
						array(
							'added'    => Schema::scalar( 'boolean' ),
							'alias'    => Schema::scalar( 'string' ),
							'taxonomy' => Schema::scalar( 'string' ),
							'term_id'  => Schema::scalar( 'integer' ),
							'name'     => Schema::scalar( 'string' ),
							'edit_url' => Schema::scalar( 'string' ),
						)
					),
					'DELETE' => Schema::obj( array( 'removed' => Schema::scalar( 'boolean' ) ) ),
				)
			)
		);
	}

	/**
	 * POST /search-log body.
	 *
	 * @return array
	 */
	public static function search_log_args(): array {
		return array(
			'q'        => self::body( 'string', __( 'The search, 1 to 191 characters after whitespace is collapsed.', 'lwtv-underscores' ) ),
			'scope'    => self::body( 'string', __( 'Which search box.', 'lwtv-underscores' ), array( 'enum' => Search_Log_Entry::SCOPES ) ),
			'hits'     => self::body( 'integer', __( 'Results shown, 0 to 10,000,000.', 'lwtv-underscores' ) ),
			'ms'       => self::body( 'integer', __( 'Time taken, 0 to 60,000.', 'lwtv-underscores' ) ),
			'fallback' => self::body( array( 'boolean', 'integer' ), __( 'Whether the WordPress fallback answered.', 'lwtv-underscores' ) ),
			'token'    => self::body( 'string', __( 'The page token: 32 lowercase hex characters.', 'lwtv-underscores' ) ),
		);
	}

	/**
	 * /search-log response.
	 *
	 * @return array
	 */
	public static function search_log(): array {
		return Schema::route(
			__( 'Search log beacon', 'lwtv-underscores' ),
			__( 'Records one search from the site search box. Always answers 204 with no body, valid or not, so the beacon never reports errors. Requests must come from the site (Origin or Referer), and searches by users who can edit posts are dropped.', 'lwtv-underscores' ),
			array_merge( Schema::scalar( 'null' ), array( 'x-lwtv-status' => 204 ) )
		);
	}

	/**
	 * /search-terms response.
	 *
	 * @return array
	 */
	public static function search_terms(): array {
		return Schema::route(
			__( 'Search term lookup', 'lwtv-underscores' ),
			__( 'The taxonomy term matches for the search modal and sidebar (networks and streaming services, tropes, genres, formats, intersections, trigger warning levels, genders, sexualities, romantic orientations and clichés, plus fixed links to set pages such as the Death statistics and This Year): terms (taxonomy, name, slug, count (0 for a fixed link), url, stats, and year_name on This Year rows), keys (each a compact search term mapped to term positions, best first), groups (each taxonomy\'s results tab, icon and label, with a placeholder for the term name, and years (min, max, url) on This Year) and limit (rows per search). Public and cacheable; built by LWTV\\Meilisearch\\Build\\Term_Match::lookup().', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'terms'  => Schema::list_of( Schema::scalar( 'object' ) ),
					'keys'   => Schema::scalar( 'object', __( 'Compact term => term positions.', 'lwtv-underscores' ) ),
					'groups' => Schema::scalar( 'object', __( 'Taxonomy => tab, icon and label.', 'lwtv-underscores' ) ),
					'limit'  => Schema::scalar( 'integer', __( 'Rows per search, across every taxonomy.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * Describe the registered /actors/name-check args.
	 *
	 * @param array $args Registered args (name, exclude).
	 * @return array
	 */
	public static function name_check_args( array $args ): array {
		$args['name']    = self::describe( $args['name'], __( 'The actor name to check for duplicates.', 'lwtv-underscores' ) );
		$args['exclude'] = self::describe( $args['exclude'], __( 'The actor being edited, left out of the matches.', 'lwtv-underscores' ) );
		return $args;
	}

	/**
	 * /actors/name-check response.
	 *
	 * @return array
	 */
	public static function name_check(): array {
		return Schema::route(
			__( 'Actor name check', 'lwtv-underscores' ),
			__( 'Actors whose name or other names match, for the duplicate warning in the actor editor. Needs permission to edit actors.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'name'    => Schema::scalar( 'string' ),
					'matches' => Schema::list_of( Schema::scalar( 'object' ), __( 'Candidate actors, each with an edit_url.', 'lwtv-underscores' ) ),
				)
			)
		);
	}

	/**
	 * POST /media-ai/{id} body.
	 *
	 * @return array
	 */
	public static function ai_answer_args(): array {
		return array(
			'answer'      => self::body( 'string', __( 'The editor\'s answer to "Is this image AI-generated?".', 'lwtv-underscores' ), array( 'enum' => Ai_Answer::ANSWERS ) ),
			'attribution' => self::body( 'string', __( 'Where the image came from. Left alone when absent.', 'lwtv-underscores' ) ),
		);
	}

	/**
	 * /media-ai/{id} response.
	 *
	 * @return array
	 */
	public static function ai_answer(): array {
		return Schema::route(
			__( 'AI image answer', 'lwtv-underscores' ),
			__( 'What the after-upload pop-up shows for one image, and the answer to save. Needs permission to edit the attachment; POST answers 400 lwtv_ai_answer_invalid with errors.', 'lwtv-underscores' ),
			Schema::obj(
				array(
					'id'          => Schema::scalar( 'integer' ),
					'title'       => Schema::scalar( 'string' ),
					'filename'    => Schema::scalar( 'string' ),
					'thumb'       => Schema::scalar( 'string', __( 'Thumbnail URL.', 'lwtv-underscores' ) ),
					'warning'     => Schema::scalar( 'string', __( 'What the file\'s metadata says, or empty.', 'lwtv-underscores' ) ),
					'answer'      => Schema::scalar( 'string', '', array( 'enum' => array_merge( Ai_Answer::ANSWERS, array( '' ) ) ) ),
					'attribution' => Schema::scalar( 'string' ),
				)
			)
		);
	}
}
