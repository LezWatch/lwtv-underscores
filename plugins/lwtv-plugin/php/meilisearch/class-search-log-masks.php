<?php
/**
 * Name: Search Log Masks
 * Description: The folded list of every actor's other names, which the search
 * log replaces with a placeholder before storing a term.
 *
 * Built from every actor with other names, in any status but auto-draft
 * (trash included: an actor unpublished for privacy is the case that
 * matters). Kept in an option with autoload off, rebuilt on actor save,
 * status change and delete, and built lazily when missing.
 *
 * The names can be dead names: never print or log them.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

use LWTV\CPTs\Actors;
use LWTV\Meilisearch\Build\Actor_Document;
use LWTV\Meilisearch\Build\Index_Defaults;
use LWTV\Meilisearch\Build\Search_Log_Mask;
use LWTV\Meilisearch\Build\Typo_Tolerance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Search_Log_Masks {

	/**
	 * Option holding the folded names.
	 */
	const OPTION = 'lwtv_search_log_masks';

	/**
	 * Register the rebuild hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		// After ACF has written the repeater.
		add_action( 'acf/save_post', array( self::class, 'on_acf_save' ), 20 );
		add_action( 'transition_post_status', array( self::class, 'on_transition' ), 10, 3 );
		add_action( 'deleted_post', array( self::class, 'on_deleted' ), 10, 2 );
	}

	/**
	 * The folded name list, built when the option is missing.
	 *
	 * Fails closed: null when the option is missing and the list can't be
	 * built on this request, so callers drop the entry instead of storing it
	 * unmasked.
	 *
	 * @return string[]|null
	 */
	public static function names(): ?array {
		$names = get_option( self::OPTION, null );
		if ( ! is_array( $names ) ) {
			self::rebuild();
			$names = get_option( self::OPTION, null );
		}

		return is_array( $names ) ? array_values( array_filter( $names, 'is_string' ) ) : null;
	}

	/**
	 * The typo word lengths the actors index matches other names with, so a
	 * misspelt other name is masked whenever Meilisearch would still find
	 * the actor. Read from the saved Typo tab block, else its defaults.
	 *
	 * @return array{0: int, 1: int} One-typo and two-typo lengths; 0, 0 for none.
	 */
	public static function typo_sizes(): array {
		$stored = ( new Typo_Store( new Index_Settings_Store() ) )->stored( 'actors' );
		$typo   = Typo_Tolerance::effective( 'actors', $stored, Index_Defaults::ACTORS['searchableAttributes'] );

		return Search_Log_Mask::typo_sizes( $typo['values'] );
	}

	/**
	 * Build and save the list; mask old log rows when it gained a name.
	 *
	 * @return void
	 */
	public static function rebuild(): void {
		$names = self::build();
		if ( null === $names ) {
			return;
		}

		$old = get_option( self::OPTION, null );
		$old = is_array( $old ) ? $old : array();

		// The serialised names are in this statement's SQL; a failure must not print it.
		Search_Log_Store::quietly( fn() => update_option( self::OPTION, $names, false ) );

		if ( ! empty( array_diff( $names, $old ) ) ) {
			Search_Log_Store::mask_existing( $names );
		}
	}

	/**
	 * Fold every actor's other names.
	 *
	 * @return string[]|null Null when ACF isn't loaded or the query failed
	 *                       (nothing is saved then).
	 */
	private static function build(): ?array {
		if ( ! function_exists( 'get_field' ) ) {
			return null;
		}

		global $wpdb;

		// Joined to posts: revisions carry ACF meta too.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One read per actor save; the result is cached in an option.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.post_id
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s
					AND CAST( pm.meta_value AS UNSIGNED ) > 0
					AND p.post_type = %s
					AND p.post_status <> %s",
				'lezactors_other_names',
				Actors::SLUG,
				'auto-draft'
			)
		);

		// A failed read isn't "no names": don't cache an empty list.
		if ( ! is_array( $ids ) || '' !== $wpdb->last_error ) {
			return null;
		}

		$ids = array_map( 'intval', $ids );

		// One query each for the posts and their meta, instead of two per actor.
		_prime_post_caches( $ids, false, true );

		$raw = array();
		foreach ( $ids as $id ) {
			$title = html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			foreach ( Actor_Document::other_names( get_field( 'lezactors_other_names', $id, false ), $title ) as $name ) {
				$raw[] = $name;
			}
		}

		return Search_Log_Mask::names( $raw, 'remove_accents' );
	}

	/**
	 * ACF save: rebuild after an actor's fields are written.
	 *
	 * @param int|string $post_id ACF's post ID ('options', 'term_12', ... are skipped).
	 * @return void
	 */
	public static function on_acf_save( $post_id ): void {
		if ( ! is_numeric( $post_id ) ) {
			return;
		}

		$post_id = (int) $post_id;
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( Actors::SLUG === get_post_type( $post_id ) ) {
			self::rebuild();
		}
	}

	/**
	 * Status change: an actor moving in or out of trash, or to auto-draft.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       The post.
	 * @return void
	 */
	public static function on_transition( $new_status, $old_status, $post ): void {
		if ( $new_status === $old_status || ! $post instanceof \WP_Post || Actors::SLUG !== $post->post_type ) {
			return;
		}

		self::rebuild();
	}

	/**
	 * Delete: drop the actor's names.
	 *
	 * @param int           $post_id Post ID.
	 * @param \WP_Post|null $post    The deleted post.
	 * @return void
	 */
	public static function on_deleted( $post_id, $post = null ): void {
		if ( ! $post instanceof \WP_Post || Actors::SLUG !== $post->post_type ) {
			return;
		}

		self::rebuild();
	}
}
