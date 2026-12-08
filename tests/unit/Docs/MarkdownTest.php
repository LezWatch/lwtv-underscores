<?php
/**
 * Unit tests for rendering the Data Architecture model as Markdown in the
 * layout of the hand-written docs pages (v25 and earlier).
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Docs;

use PHPUnit\Framework\TestCase;
use LWTV\Docs\Build\Acf_Schema;
use LWTV\Docs\Format\Markdown;

class MarkdownTest extends TestCase {

	/**
	 * A characters group with two tabs and a repeater.
	 *
	 * @return array
	 */
	private function model(): array {
		return Acf_Schema::model(
			array(
				array(
					'key'      => 'group_lwtv_chars_details',
					'title'    => 'Character Details',
					'location' => array(
						array(
							array(
								'param'    => 'post_type',
								'operator' => '==',
								'value'    => 'post_type_characters',
							),
						),
					),
					'fields'   => array(
						array(
							'type'  => 'tab',
							'label' => 'Queerness',
						),
						array(
							'type'         => 'taxonomy',
							'name'         => 'lezchars_gender',
							'label'        => 'Gender',
							'taxonomy'     => 'lez_gender',
							'field_type'   => 'select',
							'required'     => 1,
							'instructions' => 'Gender | identity',
						),
						array(
							'type'  => 'tab',
							'label' => 'Appearances',
						),
						array(
							'type'       => 'repeater',
							'name'       => 'lezchars_show_group',
							'label'      => 'Show Appearances',
							'sub_fields' => array(
								array(
									'type'      => 'post_object',
									'name'      => 'show',
									'label'     => 'TV Show',
									'post_type' => array( 'post_type_shows' ),
								),
								array(
									'type'    => 'select',
									'name'    => 'appears',
									'label'   => 'Years Appears',
									'choices' => array(),
								),
							),
						),
						array(
							'type'  => 'date_picker',
							'name'  => 'lezchars_birth',
							'label' => 'Birth',
						),
					),
				),
			),
			array(
				'lez_gender'            => array(
					'label'      => 'Gender',
					'post_types' => array( 'post_type_characters' ),
				),
				'shadow_tax_characters' => array(
					'label'      => 'SHADOW Characters',
					'post_types' => array( 'post_type_characters' ),
					'deprecated' => true,
				),
			)
		);
	}

	/**
	 * Render with defaults.
	 *
	 * @param array $page Page settings.
	 *
	 * @return string
	 */
	private function render( array $page = array() ): string {
		return Markdown::render(
			$this->model(),
			$page + array(
				'version'    => 'v26',
				'date'       => 'December 2026',
				'post_types' => array( 'post_type_characters' => 'Characters' ),
			)
		);
	}

	public function test_page_opens_with_version_and_date(): void {
		$this->assertStringStartsWith( "# v26\n\nDecember 2026\n", $this->render() );
	}

	public function test_groups_and_tabs_are_headings_with_a_field_table(): void {
		$out = $this->render();

		$this->assertStringContainsString( "### Characters\n", $out );
		$this->assertStringContainsString( "#### Group: Character Details `group_lwtv_chars_details`\n", $out );
		$this->assertStringContainsString( "##### Tab: Queerness\n", $out );
		$this->assertStringContainsString( "| Data | ACF Type | Name | Notes |\n|---|---|---|---|\n", $out );
	}

	public function test_taxonomy_notes_name_the_taxonomy_and_escape_pipes(): void {
		$this->assertStringContainsString(
			'| Gender | taxonomy | `lezchars_gender` | `lez_gender`, single select. Required. Gender \| identity |',
			$this->render()
		);
	}

	public function test_repeater_sub_fields_get_their_own_table(): void {
		$out = $this->render();

		$this->assertStringContainsString( '| Show Appearances | repeater | `lezchars_show_group` | Sub-fields below. |', $out );
		$this->assertStringContainsString( "###### Sub-fields: Show Appearances (`lezchars_show_group`)\n", $out );
		$this->assertStringContainsString( '| TV Show | post_object | `show` | Links to `post_type_shows`. |', $out );
		$this->assertStringContainsString( '| Years Appears | select | `appears` | Options filled in by code. |', $out );
	}

	public function test_date_pickers_note_the_raw_storage_format(): void {
		$this->assertStringContainsString( '| Birth | date_picker | `lezchars_birth` | Stored as Ymd. |', $this->render() );
	}

	public function test_taxonomy_reference_marks_deprecated_taxonomies(): void {
		$out = $this->render();

		$this->assertStringContainsString( "| Data | Name | Custom Icons | Used By | Fields |\n", $out );
		$this->assertStringContainsString( '| Gender | `lez_gender` | No | `post_type_characters` | `lezchars_gender` |', $out );
		$this->assertStringContainsString( '| SHADOW Characters (deprecated) | `shadow_tax_characters` | No | `post_type_characters` | — |', $out );
	}

	public function test_no_changelog_says_so(): void {
		$this->assertStringContainsString( "## Notes\n\nNo changelog: run with `--since=<ref>` to compare against a release.\n", $this->render() );
	}

	public function test_changelog_sections_and_rename_candidates(): void {
		$out = $this->render(
			array(
				'since'     => 'release/8.1.4',
				'changelog' => array(
					'new'               => array(
						array(
							'kind'  => 'field',
							'group' => 'group_a',
							'title' => 'Show Details',
							'name'  => 'lezshows_no_chars',
							'label' => 'No Known Characters',
							'path'  => 'lezshows_no_chars',
							'type'  => 'true_false',
							'tab'   => 'Editorial',
						),
						array(
							'kind'    => 'group',
							'group'   => 'group_b',
							'title'   => 'New Group',
							'name'    => 'group_b',
							'label'   => 'New Group',
							'path'    => 'group_b',
							'type'    => '',
							'tab'     => '',
							'details' => array( 'Fields: one, two.' ),
						),
					),
					'changed'           => array(
						array(
							'kind'    => 'field',
							'group'   => 'group_a',
							'title'   => 'Show Details',
							'name'    => 'lezshows_quality_rating',
							'label'   => 'Quality Rating',
							'path'    => 'lezshows_quality_rating',
							'type'    => 'number_slider',
							'tab'     => 'Ratings',
							'details' => array( 'Type: radio → number_slider.' ),
						),
					),
					'removed'           => array(),
					'rename_candidates' => array(
						array(
							'from'    => array(
								'name' => 'lezchars_years',
								'path' => 'lezchars_show_group > lezchars_years',
							),
							'to'      => array(
								'name' => 'appears',
								'path' => 'lezchars_show_group > appears',
							),
							'match'   => 'shape',
							'details' => array(),
						),
					),
				),
			)
		);

		$this->assertStringContainsString( "Changes since `release/8.1.4`.\n", $out );
		$this->assertStringContainsString( "### New\n\n- `lezshows_no_chars` (No Known Characters), true_false, in Show Details › Editorial.\n- Field group `group_b` (New Group). Fields: one, two.\n", $out );
		$this->assertStringContainsString( "### Changed\n\n- `lezshows_quality_rating` (Quality Rating): Type: radio → number_slider.\n", $out );
		$this->assertStringContainsString( "### Removed\n\n- None.\n", $out );
		$this->assertStringContainsString( '### Possible renames (confirm before publishing)', $out );
		$this->assertStringContainsString( '- `lezchars_show_group > lezchars_years` → `lezchars_show_group > appears`: the only removed and only new field of this type here.', $out );
	}

	public function test_unreadable_files_at_the_ref_are_named_in_the_notes(): void {
		$out = $this->render(
			array(
				'since'     => 'd983f7a0',
				'skipped'   => array( 'group_lwtv_chars_general.json' ),
				'changelog' => array(
					'new'               => array(),
					'changed'           => array(),
					'removed'           => array(),
					'rename_candidates' => array(),
				),
			)
		);

		$this->assertStringContainsString(
			"Changes since `d983f7a0`.\n\n> Not valid JSON at `d983f7a0`, so left out of the comparison: `group_lwtv_chars_general.json`. Its fields may show as New instead of Changed.\n",
			$out
		);
	}

	public function test_auto_populated_meta_on_other_post_types_gets_its_own_section(): void {
		$out = $this->render(
			array(
				'auto_meta' => array(
					array(
						'key'         => 'lwtv_attribution',
						'post_type'   => 'attachment',
						'label'       => 'Attribution',
						'description' => 'Image credit',
						'writer'      => '_Components\\Features',
					),
				),
			)
		);

		$this->assertStringContainsString( "## Other Auto-populated Meta\n\n| Data | Post Type | Name | Notes | Written By |\n|---|---|---|---|---|\n| Attribution | `attachment` | `lwtv_attribution` | Image credit | _Components\\Features |\n", $out );
		$this->assertStringNotContainsString( '### attachment', $out );
	}

	public function test_auto_populated_meta_renders_under_its_post_type(): void {
		$out = $this->render(
			array(
				'auto_meta' => array(
					array(
						'key'         => 'lezchars_last_death',
						'post_type'   => 'post_type_characters',
						'label'       => 'Last Death',
						'description' => 'Most recent death date',
						'writer'      => 'Characters\\Calculations',
					),
				),
			)
		);

		$this->assertStringContainsString( "##### Auto-populated (server-side, not editable in ACF)\n\n| Data | Name | Notes | Written By |\n|---|---|---|---|\n| Last Death | `lezchars_last_death` | Most recent death date | Characters\\Calculations |\n", $out );
	}
}
