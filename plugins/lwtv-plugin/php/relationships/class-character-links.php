<?php
/**
 * Name: Character Links
 * Description: The one place that answers "which characters link to what".
 *
 * Every reader of character ↔ show/actor/character links goes through this
 * class. It reads the lwtv_char_links table (Store), which returns published
 * posts only.
 *
 * @package LWTV
 */

namespace LWTV\Relationships;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Character_Links {

	/**
	 * Characters that list a show.
	 *
	 * @param int $show_id Show post ID.
	 *
	 * @return int[] Character post IDs.
	 */
	public function characters_for_show( int $show_id ): array {
		return Store::characters_for_object( $show_id, 'show' );
	}

	/**
	 * Characters that list an actor.
	 *
	 * @param int $actor_id Actor post ID.
	 *
	 * @return int[] Character post IDs.
	 */
	public function characters_for_actor( int $actor_id ): array {
		return Store::characters_for_object( $actor_id, 'actor' );
	}

	/**
	 * Shows a character is linked to.
	 *
	 * @param int $character_id Character post ID.
	 *
	 * @return int[] Show post IDs.
	 */
	public function shows_for_character( int $character_id ): array {
		return Store::objects_for_character( $character_id, 'show' );
	}

	/**
	 * Actors a character is linked to.
	 *
	 * @param int $character_id Character post ID.
	 *
	 * @return int[] Actor post IDs.
	 */
	public function actors_for_character( int $character_id ): array {
		return Store::objects_for_character( $character_id, 'actor' );
	}

	/**
	 * Characters linked to a character in either direction.
	 *
	 * The character itself is never included.
	 *
	 * @param int $character_id Character post ID.
	 *
	 * @return int[] Character post IDs, sorted.
	 */
	public function characters_referencing( int $character_id ): array {
		return Store::characters_linked_to_character( $character_id );
	}
}
