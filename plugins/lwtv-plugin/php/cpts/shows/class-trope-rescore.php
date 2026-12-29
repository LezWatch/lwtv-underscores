<?php
/**
 * Name: Trope Rescore
 * Description: When a trope's effective category changes, queue a rescore of
 * every show that uses it (#909). Watches every write to the category meta
 * (ACF saves, `wp lwtv migrate tropecategories`, `wp term meta`), so no path
 * can change a category without the scores following. The fan-out itself
 * runs in the background: Schedulers\Trope_Rescore_Task.
 *
 * @package LWTV
 */

namespace LWTV\CPTs\Shows;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\CPTs\Shows\Scoring\Trope_Categories;

class Trope_Rescore {

	/**
	 * Scheduler task type; the hook is lwtv_trope_rescore_task.
	 */
	const TASK = 'trope_rescore';

	/**
	 * Per-user transient holding the notice to show after a save.
	 */
	const NOTICE_PREFIX = 'lwtv_trope_rescore_notice_';

	/**
	 * Register the meta write watchers and the notice.
	 */
	public function __construct() {
		add_filter( 'add_term_metadata', array( $this, 'on_write' ), 10, 4 );
		add_filter( 'update_term_metadata', array( $this, 'on_write' ), 10, 4 );
		add_filter( 'delete_term_metadata', array( $this, 'on_delete' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'show_notice' ) );
	}

	/**
	 * Before a category is added or updated.
	 *
	 * Runs ahead of the write, so the stored value is still the old one.
	 * Always returns $check untouched: this never blocks a write.
	 *
	 * @param mixed  $check      Null unless another filter short-circuits.
	 * @param int    $term_id    Term id.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value The value being written.
	 * @return mixed
	 */
	public function on_write( $check, $term_id, $meta_key, $meta_value ) {
		if ( Trope_Categories::META_KEY === $meta_key && null === $check ) {
			$this->maybe_queue( (int) $term_id, (string) $meta_value );
		}
		return $check;
	}

	/**
	 * Before a category is deleted: the trope falls back to its seed.
	 *
	 * @param mixed  $check    Null unless another filter short-circuits.
	 * @param int    $term_id  Term id.
	 * @param string $meta_key Meta key.
	 * @return mixed
	 */
	public function on_delete( $check, $term_id, $meta_key ) {
		if ( Trope_Categories::META_KEY === $meta_key && null === $check ) {
			$this->maybe_queue( (int) $term_id, null );
		}
		return $check;
	}

	/**
	 * Queue the fan-out when the effective category changes.
	 *
	 * @param int         $term_id   Term id.
	 * @param string|null $new_value Value being written, or null for a delete.
	 */
	private function maybe_queue( int $term_id, ?string $new_value ): void {
		$term = get_term( $term_id, 'lez_tropes' );
		if ( ! $term instanceof \WP_Term ) {
			return;
		}

		$old = metadata_exists( 'term', $term_id, Trope_Categories::META_KEY )
			? (string) get_term_meta( $term_id, Trope_Categories::META_KEY, true )
			: null;

		if ( ! Trope_Categories::changed( $term->slug, $old, $new_value ) ) {
			return;
		}

		lwtv_plugin()->schedule_task( self::TASK, $term_id );

		$count = (int) $term->count;

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::log( sprintf( 'Trope "%s" changed category: %d shows queued for rescoring.', $term->name, $count ) );
		} elseif ( get_current_user_id() ) {
			set_transient( self::NOTICE_PREFIX . get_current_user_id(), $count, 5 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Show the queued-rescore notice once, on the trope screens.
	 */
	public function show_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'lez_tropes' !== $screen->taxonomy ) {
			return;
		}

		$key   = self::NOTICE_PREFIX . get_current_user_id();
		$count = get_transient( $key );
		if ( false === $count ) {
			return;
		}
		delete_transient( $key );

		printf(
			'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of shows queued for rescoring. */
					_n( 'Category changed: %d show queued for rescoring.', 'Category changed: %d shows queued for rescoring.', (int) $count, 'lwtv-underscores' ),
					(int) $count
				)
			)
		);
	}
}
