<?php
/**
 * Main Scheduler Component
 *
 * Handles all deferred operations to improve save performance
 *
 * @package lwtv-plugin
 */

namespace LWTV\_Components;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Schedulers\TMDB_Task;
use LWTV\Schedulers\TMDB_Batch_Task;
use LWTV\Schedulers\Cache_Queue;
use LWTV\Schedulers\Calculation_Task;
use LWTV\Schedulers\Trope_Rescore_Task;
use LWTV\Schedulers\Cache_Batch_Task;
use LWTV\Schedulers\FixCharShows_Task;
use LWTV\Schedulers\Facet_Reindex_Task;
use LWTV\Schedulers\Statistics_Cache_Warming;
use LWTV\Schedulers\BYQ_Task;
use LWTV\Schedulers\Imdb_Verify_Task;
use LWTV\Schedulers\Watch_URLs_Task;
use LWTV\Schedulers\Watch_Providers_Task;
use LWTV\Schedulers\Viewer_Score_Task;
use LWTV\Schedulers\Wikidata_Qid_Task;
use LWTV\Schedulers\Sheet_Triage_Task;

/**
 * Class Scheduler
 */
class Scheduler implements Component, Templater {

	/**
	 * Constructor
	 */
	public function init() {
		// Initialize task handlers with lazy loading
		$this->initialize_task_handlers();

		// Register the main cron hook
		add_action( 'lwtv_process_deferred_tasks', array( $this, 'process_deferred_tasks' ) );
	}

	/**
	 * Initialize task handlers with lazy loading
	 *
	 * @return void
	 */
	private function initialize_task_handlers(): void {
		try {
			// Always initialize these. TMDB_Task and Cache_Queue are the
			// no-Action-Scheduler fallbacks for the TMDB and cache batches.
			new TMDB_Task();
			new Cache_Queue();
			new Calculation_Task();
			new Trope_Rescore_Task();
			new FixCharShows_Task();
			new Facet_Reindex_Task();
			new Statistics_Cache_Warming();

			// Only initialize Action Scheduler-dependent tasks if AS is available
			if ( $this->is_action_scheduler_available() ) {
				new TMDB_Batch_Task();
				new Cache_Batch_Task();
				new BYQ_Task();
				new Imdb_Verify_Task();
				new Watch_URLs_Task();
				new Watch_Providers_Task();
				new Viewer_Score_Task();
				new Wikidata_Qid_Task();
				new Sheet_Triage_Task();
			} else {
				lwtv_plugin()->debug_log( 'scheduler', 'Action Scheduler not available, skipping AS-dependent task handlers' );
			}
		} catch ( \Exception $e ) {
			lwtv_plugin()->error_log( 'scheduler', 'Error initializing task handlers: ' . $e->getMessage() );
		}
	}

	/**
	 * Gets tags to expose as methods accessible through `lwtv_plugin()`.
	 *
	 * @return array Associative array of $method_name => $callback_info pairs. Each $callback_info must either be
	 *               a callable or an array with key 'callable'. This approach is used to reserve the possibility of
	 *               adding support for further arguments in the future.
	 */
	public function get_template_tags(): array {
		return array(
			'schedule_task'                 => array( $this, 'schedule_task' ),
			'cache_queue'                   => array( $this, 'cache_queue' ),
			'is_action_scheduler_available' => array( $this, 'is_action_scheduler_available' ),
			'get_scheduler_status'          => array( $this, 'get_scheduler_status' ),
			'queue_tmdb_batch'              => array( $this, 'queue_tmdb_batch' ),
			'get_tmdb_batch_status'         => array( $this, 'get_tmdb_batch_status' ),
			'queue_cache_batch'             => array( $this, 'queue_cache_batch' ),
			'get_cache_batch_status'        => array( $this, 'get_cache_batch_status' ),
			'queue_imdb_verify'             => array( $this, 'queue_imdb_verify' ),
			'get_imdb_verify_status'        => array( $this, 'get_imdb_verify_status' ),
			'queue_wikidata_qid'            => array( $this, 'queue_wikidata_qid' ),
			'get_wikidata_qid_status'       => array( $this, 'get_wikidata_qid_status' ),
		);
	}

	/**
	 * Schedule a deferred task
	 *
	 * @param string $task_type The type of task to schedule
	 * @param int    $post_id  The post ID to process
	 * @param int    $priority The priority of the task (default: 0)
	 * @param int    $delay    Delay in seconds (default: 30)
	 * @param string $group    The group to schedule the task in (default: 'lwtv')
	 * @param bool   $unique   Skip if this task is already pending for this post (default: true)
	 * @return bool  Whether the task is scheduled (including already pending)
	 */
	public function schedule_task( string $task_type, int $post_id, int $priority = 0, int $delay = 30, string $group = 'lwtv', bool $unique = true ): bool {
		$task_name = 'lwtv_' . $task_type . '_task';
		$args      = array( $post_id );

		// Both paths use the same hook the task class listens on, with the post
		// ID in the args.
		if ( $this->is_action_scheduler_available() ) {
			// Uniqueness is checked here, per post. Action Scheduler's own $unique
			// ignores args before 4.0.0, so one pending task would silently drop
			// every other post's. See docs/architecture/scheduling.md#schedule_task.
			if ( $unique && function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $task_name, $args, $group ) ) {
				lwtv_plugin()->debug_log( 'scheduler', "{$task_type} task already pending for post ID: {$post_id}" );
				return true;
			}

			$scheduled = (bool) as_schedule_single_action( time() + $delay, $task_name, $args, $group, false, $priority );
			lwtv_plugin()->debug_log( 'scheduler', "Scheduled {$task_type} task via Action Scheduler for post ID: {$post_id} with {$delay}s delay" );
		} else {
			// WordPress itself refuses a duplicate hook + args within ten minutes.
			$scheduled = (bool) wp_schedule_single_event( time() + $delay, $task_name, $args );
			lwtv_plugin()->debug_log( 'scheduler', "Scheduled {$task_type} task via WordPress cron for post ID: {$post_id} with {$delay}s delay" );
		}

		if ( ! $scheduled ) {
			lwtv_plugin()->debug_log( 'scheduler', "Failed to schedule {$task_type} task for post ID: {$post_id}" );
		}

		return $scheduled;
	}

	/**
	 * Queue a post for cache invalidation
	 *
	 * @param int $post_id The post ID to queue
	 * @return void
	 */
	public function cache_queue( int $post_id ): void {
		// Use Action Scheduler-based cache batch processing if available
		if ( $this->is_action_scheduler_available() ) {
			$success = $this->queue_cache_batch( $post_id );
			if ( $success ) {
				return; // Successfully queued with Action Scheduler
			}
		}

		// Fallback to shutdown-based processing
		Cache_Queue::queue( $post_id );
	}

	/**
	 * Process deferred tasks (main cron handler)
	 *
	 * @return void
	 */
	public function process_deferred_tasks(): void {
		lwtv_plugin()->debug_log( 'scheduler', 'Processing deferred tasks' );

		// This method can be expanded to handle task queuing and prioritization
		// For now, individual task classes handle their own processing
	}

	/**
	 * Check if Action Scheduler is available
	 *
	 * @return bool Whether Action Scheduler is available
	 */
	public function is_action_scheduler_available(): bool {
		// Simple check: if the function exists, Action Scheduler is available
		return function_exists( 'as_schedule_single_action' );
	}

	/**
	 * Get scheduler status information
	 *
	 * @return array Status information about the scheduler
	 */
	public function get_scheduler_status(): array {
		return array(
			'action_scheduler_available' => $this->is_action_scheduler_available(),
			'wordpress_cron_enabled'     => ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON,
			'current_scheduler'          => $this->is_action_scheduler_available() ? 'Action Scheduler' : 'WordPress Cron',
		);
	}

	/**
	 * Queue a post for TMDB batch processing
	 *
	 * Without Action Scheduler, falls back to a per-post TMDB_Task on WP-Cron.
	 *
	 * @param int $post_id The post ID to queue
	 * @return bool Whether the post was queued successfully
	 */
	public function queue_tmdb_batch( int $post_id ): bool {
		if ( ! $this->is_action_scheduler_available() ) {
			return $this->schedule_task( 'tmdb', $post_id );
		}

		$batch_task = new TMDB_Batch_Task();
		return $batch_task->queue_post( $post_id );
	}

	/**
	 * Get TMDB batch processing status
	 *
	 * @return array Status information about TMDB batch processing
	 */
	public function get_tmdb_batch_status(): array {
		$batch_task = new TMDB_Batch_Task();
		return $batch_task->get_batch_status();
	}

	/**
	 * Queue a post for IMDb staleness verification.
	 *
	 * Cheap and synchronous-safe: it reads a couple of meta values and appends to
	 * the queue. All HTTP happens later, on Action Scheduler; without it, nothing
	 * is queued.
	 *
	 * @param int $post_id The post ID to queue
	 * @return bool Whether the post was queued successfully
	 */
	public function queue_imdb_verify( int $post_id ): bool {
		if ( ! $this->is_action_scheduler_available() ) {
			return false;
		}

		$task = new Imdb_Verify_Task();
		return $task->queue_post( $post_id );
	}

	/**
	 * Get IMDb verification queue status
	 *
	 * @return array Status information about the IMDb verification queue
	 */
	public function get_imdb_verify_status(): array {
		$task = new Imdb_Verify_Task();
		return $task->get_status();
	}

	/**
	 * Queue an actor for WikiData QID resolution.
	 *
	 * Cheap and synchronous-safe: it reads a few meta values and appends to the
	 * queue. All HTTP happens later, on Action Scheduler.
	 *
	 * @param int $post_id The post ID to queue
	 * @return bool Whether the post was queued successfully
	 */
	public function queue_wikidata_qid( int $post_id ): bool {
		if ( ! $this->is_action_scheduler_available() ) {
			return false;
		}

		$task = new Wikidata_Qid_Task();
		return $task->queue_post( $post_id );
	}

	/**
	 * Get WikiData QID queue status
	 *
	 * @return array Status information about the QID resolution queue
	 */
	public function get_wikidata_qid_status(): array {
		if ( ! $this->is_action_scheduler_available() ) {
			// Same keys as Wikidata_Qid_Task::get_status(), so a caller reading
			// 'retrying' does not have to know whether Action Scheduler is up.
			return array(
				'queued'         => 0,
				'retrying'       => 0,
				'worst_attempts' => 0,
				'next_scheduled' => false,
			);
		}

		$task = new Wikidata_Qid_Task();
		return $task->get_status();
	}

	/**
	 * Queue a post for cache batch processing
	 *
	 * @param int $post_id The post ID to queue
	 * @return bool True if successfully queued, false otherwise (including when
	 *              Action Scheduler is unavailable; cache_queue() then falls back)
	 */
	public function queue_cache_batch( int $post_id ): bool {
		if ( ! $this->is_action_scheduler_available() ) {
			return false;
		}

		$cache_batch_task = new Cache_Batch_Task();
		return $cache_batch_task->queue_post( $post_id );
	}

	/**
	 * Get cache batch processing status
	 *
	 * @return array Status information
	 */
	public function get_cache_batch_status(): array {
		$cache_batch_task = new Cache_Batch_Task();
		return $cache_batch_task->get_batch_status();
	}
}
