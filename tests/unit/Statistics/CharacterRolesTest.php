<?php
/**
 * Unit tests for the Characters → Roles transform (#874): each character
 * counted once, by their biggest role (Regular > Recurring > Guest), plus
 * the characters who've had more than one role type.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Statistics;

use PHPUnit\Framework\TestCase;
use LWTV\Statistics\Build\Character_Roles;

class CharacterRolesTest extends TestCase {

	private static function row( int $id, string $type ): array {
		return array(
			'id'   => $id,
			'type' => $type,
		);
	}

	public function test_each_character_counts_once_by_their_biggest_role(): void {
		$out = Character_Roles::tally(
			array(
				self::row( 1, 'guest' ),
				self::row( 1, 'regular' ),   // Guest on one show, regular on another: regular.
				self::row( 2, 'recurring' ),
				self::row( 2, 'guest' ),     // Recurring beats guest.
				self::row( 3, 'guest' ),
				self::row( 4, 'regular' ),
				self::row( 4, 'regular' ),   // Regular on two shows: still one character.
			)
		);

		$this->assertSame(
			array(
				'regular'   => 2,
				'recurring' => 1,
				'guest'     => 1,
			),
			$out['counts']
		);
		$this->assertSame( 4, $out['characters'] );
	}

	public function test_counts_are_in_display_order_and_present_when_zero(): void {
		$out = Character_Roles::tally( array( self::row( 9, 'guest' ) ) );

		$this->assertSame( array( 'regular', 'recurring', 'guest' ), array_keys( $out['counts'] ) );
		$this->assertSame( 0, $out['counts']['regular'] );
		$this->assertSame( 1, $out['counts']['guest'] );
	}

	public function test_multi_role_characters_and_their_mixes(): void {
		$out = Character_Roles::tally(
			array(
				self::row( 1, 'guest' ),
				self::row( 1, 'regular' ),
				self::row( 2, 'regular' ),
				self::row( 2, 'guest' ),
				self::row( 3, 'recurring' ),
				self::row( 3, 'regular' ),
				self::row( 4, 'guest' ),
				self::row( 4, 'recurring' ),
				self::row( 4, 'regular' ),
				self::row( 5, 'regular' ),
				self::row( 5, 'regular' ),   // Same type twice is not a mix.
			)
		);

		$this->assertSame( 4, $out['multi'] );
		// Mixes keyed by their role types in display order, biggest first.
		$this->assertSame(
			array(
				'regular+guest'           => 2,
				'regular+recurring'       => 1,
				'regular+recurring+guest' => 1,
			),
			$out['mixes']
		);
	}

	public function test_mixes_sort_by_count_then_display_order(): void {
		$out = Character_Roles::tally(
			array(
				self::row( 1, 'recurring' ),
				self::row( 1, 'guest' ),
				self::row( 2, 'recurring' ),
				self::row( 2, 'guest' ),
				self::row( 3, 'regular' ),
				self::row( 3, 'guest' ),
				self::row( 4, 'regular' ),
				self::row( 4, 'recurring' ),
			)
		);

		$this->assertSame( array( 'recurring+guest', 'regular+recurring', 'regular+guest' ), array_keys( $out['mixes'] ) );
	}

	public function test_untagged_and_unknown_types_are_ignored(): void {
		$out = Character_Roles::tally(
			array(
				self::row( 1, '' ),
				self::row( 2, 'cameo' ),
				self::row( 3, 'Guest' ),     // Stored values are lowercase; anything else isn't a role.
				self::row( 4, 'recurring' ),
				self::row( 4, '' ),          // A blank row beside a real one changes nothing.
				array( 'type' => 'regular' ), // No id: skipped.
			)
		);

		$this->assertSame( 1, $out['characters'] );
		$this->assertSame( 1, $out['counts']['recurring'] );
		$this->assertSame( 0, $out['multi'] );
		$this->assertSame( array(), $out['mixes'] );
	}

	public function test_ids_from_the_database_arrive_as_strings(): void {
		$out = Character_Roles::tally(
			array(
				array(
					'id'   => '12',
					'type' => 'guest',
				),
				array(
					'id'   => 12,
					'type' => 'regular',
				),
			)
		);

		$this->assertSame( 1, $out['characters'] );
		$this->assertSame( 1, $out['counts']['regular'] );
		$this->assertSame( 1, $out['multi'] );
	}

	public function test_empty_input(): void {
		$out = Character_Roles::tally( array() );

		$this->assertSame( 0, $out['characters'] );
		$this->assertSame( 0, $out['multi'] );
		$this->assertSame( array(), $out['mixes'] );
		$this->assertSame( 0, array_sum( $out['counts'] ) );
	}
}
