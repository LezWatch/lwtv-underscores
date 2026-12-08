<?php
/**
 * Unit tests for the Data Architecture changelog: New / Changed / Removed
 * between two sets of ACF field groups, with renames held back for a person.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Docs;

use PHPUnit\Framework\TestCase;
use LWTV\Docs\Build\Acf_Diff;

class AcfDiffTest extends TestCase {

	/**
	 * A post-type field group.
	 *
	 * @param string $key    Group key.
	 * @param array  $fields Fields.
	 * @param string $title  Group title.
	 *
	 * @return array
	 */
	private function group( string $key, array $fields, string $title = '' ): array {
		return array(
			'key'      => $key,
			'title'    => '' === $title ? $key : $title,
			'location' => array(
				array(
					array(
						'param'    => 'post_type',
						'operator' => '==',
						'value'    => 'post_type_shows',
					),
				),
			),
			'fields'   => $fields,
		);
	}

	/**
	 * A field.
	 *
	 * @param string $key   ACF field key.
	 * @param string $name  Meta key.
	 * @param string $type  ACF type.
	 * @param array  $extra Other settings.
	 *
	 * @return array
	 */
	private function field( string $key, string $name, string $type = 'text', array $extra = array() ): array {
		return array_merge(
			array(
				'key'   => $key,
				'name'  => $name,
				'label' => ucfirst( $name ),
				'type'  => $type,
			),
			$extra
		);
	}

	/**
	 * The `name` of each entry in one section.
	 *
	 * @param array  $diff    A diff.
	 * @param string $section Section.
	 *
	 * @return array
	 */
	private function names( array $diff, string $section ): array {
		return array_column( $diff[ $section ], 'name' );
	}

	public function test_no_change_is_empty(): void {
		$groups = array( $this->group( 'group_a', array( $this->field( 'field_1', 'one' ) ) ) );

		$this->assertSame(
			array(
				'new'               => array(),
				'changed'           => array(),
				'removed'           => array(),
				'rename_candidates' => array(),
			),
			Acf_Diff::diff( $groups, $groups )
		);
	}

	public function test_added_and_removed_fields(): void {
		$old = array( $this->group( 'group_a', array( $this->field( 'field_1', 'one' ), $this->field( 'field_2', 'two', 'number' ) ) ) );
		$new = array( $this->group( 'group_a', array( $this->field( 'field_1', 'one' ), $this->field( 'field_3', 'three', 'url' ) ) ) );

		$diff = Acf_Diff::diff( $old, $new );

		$this->assertSame( array( 'three' ), $this->names( $diff, 'new' ) );
		$this->assertSame( array( 'two' ), $this->names( $diff, 'removed' ) );
		$this->assertSame( 'field', $diff['new'][0]['kind'] );
		$this->assertSame( 'group_a', $diff['new'][0]['group'] );
		$this->assertSame( array(), $diff['rename_candidates'] );
	}

	public function test_changed_settings_are_described(): void {
		$old = array(
			$this->group(
				'group_a',
				array(
					$this->field(
						'field_1',
						'rating',
						'radio',
						array(
							'choices' => array(
								'1' => 'One',
								'2' => 'Two',
							),
						)
					),
				)
			),
		);
		$new = array(
			$this->group(
				'group_a',
				array(
					$this->field(
						'field_1',
						'rating',
						'number_slider',
						array(
							'label'    => 'Quality',
							'required' => 1,
							'choices'  => array(
								'2' => 'Two',
								'3' => 'Three',
							),
						)
					),
				)
			),
		);

		$diff = Acf_Diff::diff( $old, $new );

		$this->assertSame( array( 'rating' ), $this->names( $diff, 'changed' ) );
		$this->assertSame(
			array(
				'Label: Rating → Quality.',
				'Type: radio → number_slider.',
				'Now required.',
				'Choices added: 3.',
				'Choices removed: 1.',
			),
			$diff['changed'][0]['details']
		);
	}

	public function test_instruction_edits_are_not_changes(): void {
		$old = array( $this->group( 'group_a', array( $this->field( 'field_1', 'one', 'text', array( 'instructions' => 'Old' ) ) ) ) );
		$new = array( $this->group( 'group_a', array( $this->field( 'field_1', 'one', 'text', array( 'instructions' => 'New' ) ) ) ) );

		$this->assertSame( array(), Acf_Diff::diff( $old, $new )['changed'] );
	}

	public function test_same_key_new_name_is_a_rename_candidate(): void {
		$old = array( $this->group( 'group_a', array( $this->field( 'field_1', 'lezshows_affiliate' ) ) ) );
		$new = array( $this->group( 'group_a', array( $this->field( 'field_1', 'lezshows_waystowatch', 'repeater' ) ) ) );

		$diff = Acf_Diff::diff( $old, $new );

		$this->assertSame( array(), $diff['new'] );
		$this->assertSame( array(), $diff['removed'] );
		$this->assertCount( 1, $diff['rename_candidates'] );
		$candidate = $diff['rename_candidates'][0];
		$this->assertSame( 'lezshows_affiliate', $candidate['from']['name'] );
		$this->assertSame( 'lezshows_waystowatch', $candidate['to']['name'] );
		$this->assertSame( Acf_Diff::MATCH_KEY, $candidate['match'] );
		$this->assertSame( array( 'Label: Lezshows_affiliate → Lezshows_waystowatch.', 'Type: text → repeater.' ), $candidate['details'] );
	}

	public function test_one_removed_and_one_added_of_the_same_type_is_a_weak_candidate(): void {
		$old = array( $this->group( 'group_a', array( $this->field( 'field_old', 'lezchars_years', 'select' ) ) ) );
		$new = array( $this->group( 'group_a', array( $this->field( 'field_new', 'appears', 'select' ) ) ) );

		$diff = Acf_Diff::diff( $old, $new );

		$this->assertSame( array(), $diff['new'] );
		$this->assertSame( array(), $diff['removed'] );
		$this->assertSame( Acf_Diff::MATCH_SHAPE, $diff['rename_candidates'][0]['match'] );
	}

	public function test_ambiguous_pairs_are_not_guessed(): void {
		$old = array( $this->group( 'group_a', array( $this->field( 'field_a', 'a' ), $this->field( 'field_b', 'b' ) ) ) );
		$new = array( $this->group( 'group_a', array( $this->field( 'field_c', 'c' ), $this->field( 'field_d', 'd' ) ) ) );

		$diff = Acf_Diff::diff( $old, $new );

		$this->assertSame( array( 'c', 'd' ), $this->names( $diff, 'new' ) );
		$this->assertSame( array( 'a', 'b' ), $this->names( $diff, 'removed' ) );
		$this->assertSame( array(), $diff['rename_candidates'] );
	}

	public function test_a_new_key_on_the_same_name_is_the_same_field(): void {
		$old = array( $this->group( 'group_a', array( $this->field( 'field_6a33', 'one' ) ) ) );
		$new = array( $this->group( 'group_a', array( $this->field( 'field_lwtv_one', 'one' ) ) ) );

		$this->assertSame(
			array(
				'new'               => array(),
				'changed'           => array(),
				'removed'           => array(),
				'rename_candidates' => array(),
			),
			Acf_Diff::diff( $old, $new )
		);
	}

	public function test_fields_moved_into_a_merged_group_and_tab(): void {
		$old = array(
			$this->group( 'group_lwtv_shows_ratings', array( $this->field( 'field_q', 'lezshows_quality_rating' ) ) ),
		);
		$new = array(
			$this->group(
				'group_lwtv_shows_details',
				array(
					array(
						'type'  => 'tab',
						'name'  => '',
						'label' => 'Ratings',
						'key'   => 'field_tab',
					),
					$this->field( 'field_q', 'lezshows_quality_rating' ),
				),
				'Show Details'
			),
		);

		$diff = Acf_Diff::diff( $old, $new );

		$this->assertSame( array( 'group_lwtv_shows_details' ), $this->names( $diff, 'new' ) );
		$this->assertSame( 'group', $diff['new'][0]['kind'] );
		$this->assertSame( array( 'group_lwtv_shows_ratings' ), $this->names( $diff, 'removed' ) );
		$this->assertSame( array( 'lezshows_quality_rating' ), $this->names( $diff, 'changed' ) );
		$this->assertSame(
			array(
				'Moved from group_lwtv_shows_ratings to group_lwtv_shows_details.',
				'Tab: (none) → Ratings.',
			),
			$diff['changed'][0]['details']
		);
	}

	public function test_fields_of_a_new_group_fold_into_the_group_entry(): void {
		$new = array( $this->group( 'group_new', array( $this->field( 'field_1', 'one' ), $this->field( 'field_2', 'two' ) ) ) );

		$diff = Acf_Diff::diff( array(), $new );

		$this->assertSame( array( 'group_new' ), $this->names( $diff, 'new' ) );
		$this->assertSame( array( 'Fields: one, two.' ), $diff['new'][0]['details'] );
	}

	public function test_sub_fields_carry_their_parent_path(): void {
		$old = array(
			$this->group(
				'group_a',
				array( $this->field( 'field_r', 'lezchars_show_group', 'repeater', array( 'sub_fields' => array() ) ) )
			),
		);
		$new = array(
			$this->group(
				'group_a',
				array(
					$this->field(
						'field_r',
						'lezchars_show_group',
						'repeater',
						array( 'sub_fields' => array( $this->field( 'field_s', 'show', 'post_object' ) ) )
					),
				)
			),
		);

		$diff = Acf_Diff::diff( $old, $new );

		$this->assertSame( array( 'show' ), $this->names( $diff, 'new' ) );
		$this->assertSame( 'lezchars_show_group > show', $diff['new'][0]['path'] );
	}
}
