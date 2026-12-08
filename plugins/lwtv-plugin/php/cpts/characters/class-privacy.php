<?php
/*
 * Name: Character Privacy
 * Desc: The private-actor note on a character page.
 *
 * Registers no hooks, so it is safe to create on every call. Building a
 * `Characters` object to get here re-registered that class's hooks each time
 * (#822, the same leak fixed for actors in #815).
 */

namespace LWTV\CPTs\Characters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Privacy {

	/**
	 * Echo the private-actor note for a character, for logged-in users.
	 *
	 * @param  int  $post_id     Character post ID.
	 * @param  bool $return_echo False to build nothing and print nothing.
	 * @return void
	 */
	public function get_warning( $post_id, $return_echo = true ): void {
		// Logged-out visitors never see the note.
		if ( ! is_user_logged_in() || ! $return_echo ) {
			return;
		}

		$actor_notes = self::notes(
			lwtv_plugin()->get_character_data( $post_id, 'actors' ),
			static fn( $actor ) => 'private' === get_post_status( $actor ),
			'get_post_permalink',
			'get_the_title'
		);

		if ( empty( $actor_notes ) ) {
			return;
		}

		echo '<div class="maybe-private-note alert theme-danger" role="alert">';

		foreach ( $actor_notes as $note ) {
			echo '<p>&nbsp;' . wp_kses_post( $note ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * One note per private actor, keyed by actor ID, in actor order.
	 *
	 * Pure: the WordPress lookups are passed in. Escaping happens when the
	 * note is printed.
	 *
	 * @param mixed    $actors     Actor IDs. Anything but an array means none.
	 * @param callable $is_private Actor ID => whether the actor is private.
	 * @param callable $link_for   Actor ID => permalink.
	 * @param callable $title_for  Actor ID => title.
	 *
	 * @return array<int, string>
	 */
	public static function notes( $actors, callable $is_private, callable $link_for, callable $title_for ): array {
		if ( ! is_array( $actors ) ) {
			return array();
		}

		$notes = array();
		foreach ( $actors as $actor ) {
			if ( $is_private( $actor ) ) {
				$notes[ $actor ] = '<a href="' . $link_for( $actor ) . '"><em>' . $title_for( $actor ) . '</em></a> has requested that all of their personal information be hidden from public view.';
			}
		}

		return $notes;
	}
}
