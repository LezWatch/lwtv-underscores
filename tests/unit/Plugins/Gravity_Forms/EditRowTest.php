<?php
/**
 * Unit tests for the To Add row written for a page edit suggestion.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Plugins\Gravity_Forms;

use PHPUnit\Framework\TestCase;
use LWTV\Plugins\Gravity_Forms\Build\Edit_Diff;
use LWTV\Plugins\Gravity_Forms\Build\Edit_Row;

class EditRowTest extends TestCase {

	private const MAP = array(
		'Status'         => 0,
		'Queerness'      => 1,
		'Name'           => 2,
		'Actor'          => 3,
		'Show'           => 4,
		'Cliches'        => 5,
		'Sexuality'      => 6,
		'Gender'         => 7,
		'Description'    => 8,
		'Image'          => 9,
		'Form Entry'     => 10,
		'Already Exists' => 11,
	);

	private function context( string $type, array $over = array() ): array {
		return array_merge(
			array(
				'post_type' => $type,
				'post_id'   => 123,
				'title'     => 'Edith Chalmers',
				'permalink' => 'https://lezwatchtv.com/character/edith-chalmers/',
				'shows'     => array(),
				'actors'    => array(),
			),
			$over
		);
	}

	private function diff( array $over = array() ): array {
		return array_merge(
			Edit_Diff::empty_diff(),
			array(
				'summary' => 'Edith became a main character in season 3.',
				'changes' => array(
					array(
						'field'     => 'sexuality',
						'label'     => 'Sexuality',
						'current'   => 'Bisexual',
						'suggested' => 'Lesbian',
						'note'      => '',
					),
					array(
						'field'     => 'other',
						'label'     => 'Other',
						'current'   => '',
						'suggested' => 'Main character in seasons 3 and 5.',
						'note'      => 'Not a field we track directly.',
					),
				),
			),
			$over
		);
	}

	public function test_character_row_layout(): void {
		$row = Edit_Row::new_row(
			self::MAP,
			$this->context(
				'characters',
				array(
					'shows'  => array( 'Bump', 'Bump: A Christmas Film' ),
					'actors' => array( 'Anita Hegh' ),
				)
			),
			$this->diff(),
			'She is a lesbian.',
			'Darius M.',
			4700
		);

		$this->assertCount( 12, $row );
		$this->assertSame( 'Needs Verification', $row[0] );
		$this->assertSame( '', $row[1] );
		$this->assertSame( 'Edith Chalmers', $row[2] );
		$this->assertSame( 'Anita Hegh', $row[3] );
		$this->assertSame( 'Bump, Bump: A Christmas Film', $row[4] );
		$this->assertSame( '', $row[5] );
		// Controlled cells are never filled from a suggestion; the diff is in Description.
		$this->assertSame( '', $row[6] );
		$this->assertSame( '', $row[7] );
		$this->assertSame( '', $row[9] );
		$this->assertSame( '4700', $row[10] );
		$this->assertSame( 'Yes', $row[11] );
	}

	public function test_show_row_puts_the_title_in_show(): void {
		$row = Edit_Row::new_row( self::MAP, $this->context( 'shows', array( 'title' => 'Bump' ) ), $this->diff(), 'x', 'D', 1 );

		$this->assertSame( '', $row[2] );
		$this->assertSame( '', $row[3] );
		$this->assertSame( 'Bump', $row[4] );
		$this->assertSame( 'Yes', $row[11] );
	}

	public function test_actor_row_puts_the_title_in_actor(): void {
		$row = Edit_Row::new_row( self::MAP, $this->context( 'actors', array( 'title' => 'Anita Hegh' ) ), $this->diff(), 'x', 'D', 1 );

		$this->assertSame( '', $row[2] );
		$this->assertSame( 'Anita Hegh', $row[3] );
		$this->assertSame( '', $row[4] );
	}

	public function test_row_without_already_exists_column_keeps_eleven_cells(): void {
		$map = self::MAP;
		unset( $map['Already Exists'] );

		$this->assertCount( 11, Edit_Row::new_row( $map, $this->context( 'shows' ), $this->diff(), 'x', 'D', 1 ) );
	}

	public function test_description_lists_link_summary_changes_submitter_and_text(): void {
		$text = Edit_Row::description( $this->context( 'characters' ), $this->diff(), 'She is a lesbian.', 'Darius M.' );

		$this->assertSame(
			"Suggested edit for character \"Edith Chalmers\" (post 123): https://lezwatchtv.com/character/edith-chalmers/\n"
			. "Summary: Edith became a main character in season 3.\n"
			. "Proposed changes:\n"
			. "- Sexuality: Bisexual → Lesbian\n"
			. "- Other: (blank) → Main character in seasons 3 and 5. (Not a field we track directly.)\n"
			. "Suggested by: Darius M.\n"
			. "— Submitted text —\n"
			. 'She is a lesbian.',
			$text
		);
	}

	public function test_description_flags_spam_first(): void {
		$text = Edit_Row::description(
			$this->context( 'actors' ),
			$this->diff(
				array(
					'spam'        => true,
					'spam_reason' => 'Advertising.',
				)
			),
			'x',
			'D'
		);

		$this->assertStringContainsString( "\nPossible spam (AI): Advertising.\n", $text );
		$this->assertStringStartsWith( 'Suggested edit for actor', $text );
	}

	public function test_description_with_no_changes_and_dropped_items(): void {
		$text = Edit_Row::description(
			$this->context( 'shows' ),
			$this->diff(
				array(
					'changes' => array(),
					'dropped' => 2,
				)
			),
			'x',
			'D'
		);

		$this->assertStringContainsString( "Proposed changes: none found.\n", $text );
		$this->assertStringContainsString( "2 AI suggestions about sexuality, gender, romantic orientation, pronouns or actors were left out because the text does not state them.\n", $text );
	}

	public function test_description_when_the_ai_step_failed(): void {
		$text = Edit_Row::description( $this->context( 'shows' ), Edit_Diff::empty_diff(), 'x', 'D', 'HTTP 503' );

		$this->assertStringContainsString( "AI review unavailable (HTTP 503).\n", $text );
		$this->assertStringNotContainsString( 'Proposed changes', $text );
	}

	public function test_description_for_an_unknown_post(): void {
		$text = Edit_Row::description(
			$this->context(
				'',
				array(
					'post_id'   => 0,
					'title'     => 'Some Page',
					'permalink' => 'https://lezwatchtv.com/whatever/',
				)
			),
			Edit_Diff::empty_diff(),
			'x',
			''
		);

		$this->assertStringStartsWith( "Suggested edit for page \"Some Page\": https://lezwatchtv.com/whatever/\n", $text );
		$this->assertStringNotContainsString( 'Suggested by', $text );
	}

	public function test_written_row_finds_this_entry(): void {
		$rows = array(
			array(
				'row'   => 5,
				'cells' => array( 'Form Entry' => '4521, 4700' ),
			),
		);

		$this->assertSame( 5, Edit_Row::written_row( $rows, 4700 ) );
		$this->assertSame( 0, Edit_Row::written_row( $rows, 470 ) );
	}
}
