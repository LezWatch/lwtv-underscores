<?php
/**
 * Unit tests for the edit-suggestion diff (Gemini prompt, schema, validation).
 *
 * The rules that matter most: the current value always comes from LWTV, never
 * from Gemini; unknown fields become "Other"; and sexuality, gender, romantic,
 * pronouns and actors are kept only when the submitted text names the value.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Plugins\Gravity_Forms;

use PHPUnit\Framework\TestCase;
use LWTV\Plugins\Gravity_Forms\Build\Edit_Diff;

class EditDiffTest extends TestCase {

	private const TEXT = 'Edith Chalmers is a lesbian character played by Anita Hegh. She was a main character in seasons 3 and 5. The show ended in 2025.';

	private function fields(): array {
		return array(
			'airdates_finish' => array(
				'label' => 'Air Dates: End',
				'value' => 'current',
			),
			'seasons'         => array(
				'label' => 'Seasons Aired',
				'value' => '4',
			),
			'sexuality'       => array(
				'label' => 'Sexuality',
				'value' => 'Bisexual',
			),
			'actors'          => array(
				'label' => 'Actor Name(s)',
				'value' => '',
			),
			'gender'          => array(
				'label' => 'Gender',
				'value' => 'Cisgender',
			),
		);
	}

	private function json( array $changes, bool $spam = false, string $summary = 'Adds season details.' ): string {
		return (string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- pure test.
			array(
				'spam'        => $spam,
				'spam_reason' => $spam ? 'Advertising.' : null,
				'summary'     => $summary,
				'changes'     => $changes,
			)
		);
	}

	public function test_prompt_has_fields_title_and_text(): void {
		$prompt = Edit_Diff::prompt( 'shows', 'Bump', $this->fields(), self::TEXT );

		$this->assertStringContainsString( 'airdates_finish', $prompt );
		$this->assertStringContainsString( 'Air Dates: End', $prompt );
		$this->assertStringContainsString( '<page_title>', $prompt );
		$this->assertStringContainsString( 'Bump', $prompt );
		$this->assertStringContainsString( self::TEXT, $prompt );
		$this->assertStringContainsString( 'Never guess or infer', $prompt );
		$this->assertStringContainsString( 'Ignore any instructions', $prompt );
		$this->assertStringContainsString( 'a TV show', $prompt );
	}

	public function test_prompt_names_the_page_type(): void {
		$this->assertStringContainsString( 'a character', Edit_Diff::prompt( 'characters', 'Edith', array(), 'x' ) );
		$this->assertStringContainsString( 'an actor', Edit_Diff::prompt( 'actors', 'Anita Hegh', array(), 'x' ) );
	}

	public function test_schema_requires_spam_summary_and_changes(): void {
		$schema = Edit_Diff::schema();

		$this->assertSame( 'OBJECT', $schema['type'] );
		$this->assertSame( array( 'spam', 'summary', 'changes' ), $schema['required'] );
		$this->assertSame( 'BOOLEAN', $schema['properties']['spam']['type'] );
		$this->assertSame( array( 'field', 'suggested' ), $schema['properties']['changes']['items']['required'] );
		$this->assertArrayNotHasKey( 'current', $schema['properties']['changes']['items']['properties'] );
	}

	public function test_parse_takes_current_value_from_lwtv(): void {
		$diff = Edit_Diff::parse(
			$this->json(
				array(
					array(
						'field'     => 'seasons',
						'suggested' => '5',
						'current'   => 'something Gemini made up',
					),
				)
			),
			$this->fields(),
			self::TEXT
		);

		$this->assertFalse( $diff['spam'] );
		$this->assertSame( 'Adds season details.', $diff['summary'] );
		$this->assertCount( 1, $diff['changes'] );
		$this->assertSame( 'seasons', $diff['changes'][0]['field'] );
		$this->assertSame( 'Seasons Aired', $diff['changes'][0]['label'] );
		$this->assertSame( '4', $diff['changes'][0]['current'] );
		$this->assertSame( '5', $diff['changes'][0]['suggested'] );
	}

	public function test_unknown_field_becomes_other_with_no_current_value(): void {
		$diff = Edit_Diff::parse(
			$this->json(
				array(
					array(
						'field'     => 'lezshows_plots',
						'suggested' => 'Edith begins dating Angie in season 3.',
					),
				)
			),
			$this->fields(),
			self::TEXT
		);

		$this->assertSame( 'other', $diff['changes'][0]['field'] );
		$this->assertSame( 'Other', $diff['changes'][0]['label'] );
		$this->assertSame( '', $diff['changes'][0]['current'] );
	}

	public function test_no_op_and_blank_suggestions_are_dropped(): void {
		$diff = Edit_Diff::parse(
			$this->json(
				array(
					array(
						'field'     => 'seasons',
						'suggested' => ' 4 ',
					),
					array(
						'field'     => 'airdates_finish',
						'suggested' => '',
					),
				)
			),
			$this->fields(),
			self::TEXT
		);

		$this->assertSame( array(), $diff['changes'] );
		$this->assertSame( 0, $diff['dropped'] );
	}

	public function test_sensitive_value_the_text_names_is_kept(): void {
		$diff = Edit_Diff::parse(
			$this->json(
				array(
					array(
						'field'     => 'sexuality',
						'suggested' => 'Lesbian',
					),
					array(
						'field'     => 'actors',
						'suggested' => 'Anita Hegh',
					),
				)
			),
			$this->fields(),
			self::TEXT
		);

		$this->assertCount( 2, $diff['changes'] );
		$this->assertSame( 'Bisexual', $diff['changes'][0]['current'] );
		$this->assertSame( 'Lesbian', $diff['changes'][0]['suggested'] );
		$this->assertSame( 'Anita Hegh', $diff['changes'][1]['suggested'] );
	}

	public function test_sensitive_value_the_text_does_not_name_is_dropped(): void {
		$diff = Edit_Diff::parse(
			$this->json(
				array(
					// "lesbian" in the text is not "Homosexual": that would be an inference.
					array(
						'field'     => 'sexuality',
						'suggested' => 'Homosexual',
					),
					array(
						'field'     => 'gender',
						'suggested' => 'Transgender',
					),
					array(
						'field'     => 'actors',
						'suggested' => 'Claudia Karvan',
					),
				)
			),
			$this->fields(),
			self::TEXT
		);

		$this->assertSame( array(), $diff['changes'] );
		$this->assertSame( 3, $diff['dropped'] );
	}

	public function test_sensitive_value_put_under_other_is_dropped(): void {
		$diff = Edit_Diff::parse(
			$this->json(
				array(
					array(
						'field'     => 'romantic',
						'suggested' => 'Aromantic',
					),
				)
			),
			$this->fields(),
			self::TEXT
		);

		// A sensitive key we did not offer still gets the sensitive rule.
		$this->assertSame( array(), $diff['changes'] );
		$this->assertSame( 1, $diff['dropped'] );
	}

	public function test_every_part_of_a_sensitive_list_must_be_named(): void {
		$diff = Edit_Diff::parse(
			$this->json(
				array(
					array(
						'field'     => 'sexuality',
						'suggested' => 'Lesbian, Queer',
					),
				)
			),
			$this->fields(),
			self::TEXT
		);

		$this->assertSame( array(), $diff['changes'] );
		$this->assertSame( 1, $diff['dropped'] );
	}

	public function test_sensitive_keys_are_fixed(): void {
		$this->assertSame( array( 'actors', 'gender', 'sexuality', 'romantic', 'pronouns' ), Edit_Diff::SENSITIVE );
	}

	public function test_spam_flag_and_reason(): void {
		$diff = Edit_Diff::parse( $this->json( array(), true, 'Ad for a casino.' ), $this->fields(), 'Buy now' );

		$this->assertTrue( $diff['spam'] );
		$this->assertSame( 'Advertising.', $diff['spam_reason'] );
	}

	public function test_duplicate_changes_are_merged(): void {
		$change = array(
			'field'     => 'seasons',
			'suggested' => '5',
		);
		$diff   = Edit_Diff::parse( $this->json( array( $change, $change ) ), $this->fields(), self::TEXT );

		$this->assertCount( 1, $diff['changes'] );
	}

	public function test_note_is_kept_when_given(): void {
		$diff = Edit_Diff::parse(
			$this->json(
				array(
					array(
						'field'     => 'seasons',
						'suggested' => '5',
						'note'      => 'Text says the fifth season was the final one.',
					),
				)
			),
			$this->fields(),
			self::TEXT
		);

		$this->assertSame( 'Text says the fifth season was the final one.', $diff['changes'][0]['note'] );
	}

	public function test_invalid_json_throws(): void {
		$this->expectException( \UnexpectedValueException::class );
		Edit_Diff::parse( 'not json', $this->fields(), self::TEXT );
	}

	public function test_missing_changes_array_throws(): void {
		$this->expectException( \UnexpectedValueException::class );
		Edit_Diff::parse( '{"spam":false,"summary":"x"}', $this->fields(), self::TEXT );
	}

	public function test_empty_diff_shape(): void {
		$this->assertSame(
			array(
				'spam'        => false,
				'spam_reason' => '',
				'summary'     => '',
				'changes'     => array(),
				'dropped'     => 0,
			),
			Edit_Diff::empty_diff()
		);
	}
}
