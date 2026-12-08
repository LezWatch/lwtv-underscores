<?php
/**
 * Unit tests for the character page's private-actor notes.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\CPTs;

use PHPUnit\Framework\TestCase;
use LWTV\CPTs\Characters\Privacy;

class CharacterPrivacyTest extends TestCase {

	/**
	 * Build notes with stand-ins for the WordPress lookups.
	 *
	 * @param array      $actors      Actor IDs.
	 * @param array<int> $private_ids IDs whose post status is private.
	 *
	 * @return array
	 */
	private function notes( array $actors, array $private_ids ): array {
		return Privacy::notes(
			$actors,
			static fn( $id ) => in_array( $id, $private_ids, true ),
			static fn( $id ) => 'https://example.test/actor/' . $id . '/',
			static fn( $id ) => 'Actor ' . $id
		);
	}

	public function test_only_private_actors_get_a_note(): void {
		$notes = $this->notes( array( 1, 2, 3 ), array( 2 ) );

		$this->assertSame(
			array(
				2 => '<a href="https://example.test/actor/2/"><em>Actor 2</em></a> has requested that all of their personal information be hidden from public view.',
			),
			$notes
		);
	}

	public function test_keeps_actor_order_and_keys_by_actor_id(): void {
		$this->assertSame( array( 9, 4 ), array_keys( $this->notes( array( 9, 5, 4 ), array( 4, 9 ) ) ) );
	}

	public function test_no_actors_or_no_private_actors_means_no_notes(): void {
		$this->assertSame( array(), $this->notes( array(), array( 1 ) ) );
		$this->assertSame( array(), $this->notes( array( 1, 2 ), array() ) );
	}

	public function test_non_array_actor_data_means_no_notes(): void {
		// get_character_data() can return false or '' for a character with no actors.
		foreach ( array( false, '', null ) as $empty ) {
			$this->assertSame(
				array(),
				Privacy::notes( $empty, static fn() => true, static fn() => '', static fn() => '' )
			);
		}
	}
}
