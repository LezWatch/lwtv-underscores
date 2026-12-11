<?php
/**
 * Unit tests for turning ACF JSON field groups into the Data Architecture model.
 *
 * The inline fixtures pin each rule; the last tests read the committed
 * acf-json files, so a field group change that breaks the model shows up here.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Docs;

use PHPUnit\Framework\TestCase;
use LWTV\Docs\Build\Acf_Schema;

class AcfSchemaTest extends TestCase {

	/**
	 * One field group, in the shape ACF exports.
	 *
	 * @param string $key      Group key.
	 * @param array  $location ACF location rules (OR sets of AND rules).
	 * @param array  $fields   Fields.
	 *
	 * @return array
	 */
	private function group( string $key, array $location, array $fields ): array {
		return array(
			'key'        => $key,
			'title'      => ucfirst( $key ),
			'menu_order' => 0,
			'active'     => true,
			'location'   => $location,
			'fields'     => $fields,
		);
	}

	/**
	 * A location rule set matching one value.
	 *
	 * @param string $param Location param.
	 * @param string $value Location value.
	 *
	 * @return array
	 */
	private function at( string $param, string $value ): array {
		return array(
			array(
				array(
					'param'    => $param,
					'operator' => '==',
					'value'    => $value,
				),
			),
		);
	}

	public function test_fields_are_grouped_under_their_tabs(): void {
		$model = Acf_Schema::model(
			array(
				$this->group(
					'group_a',
					$this->at( 'post_type', 'post_type_shows' ),
					array(
						array(
							'type'  => 'text',
							'name'  => 'before_tabs',
							'label' => 'Before',
						),
						array(
							'type'  => 'tab',
							'name'  => '',
							'label' => 'First',
						),
						array(
							'type'  => 'text',
							'name'  => 'one',
							'label' => 'One',
						),
						array(
							'type'  => 'tab',
							'name'  => '',
							'label' => 'Second',
						),
						array(
							'type'  => 'number',
							'name'  => 'two',
							'label' => 'Two',
						),
					),
				),
			)
		);

		$group = $model['post_types']['post_type_shows'][0];
		$this->assertSame( 'group_a', $group['key'] );
		$this->assertSame( array( '', 'First', 'Second' ), array_column( $group['tabs'], 'label' ) );
		$this->assertSame( array( 'before_tabs' ), array_column( $group['tabs'][0]['fields'], 'name' ) );
		$this->assertSame( array( 'one' ), array_column( $group['tabs'][1]['fields'], 'name' ) );
		$this->assertSame( 'number', $group['tabs'][2]['fields'][0]['type'] );
	}

	public function test_a_group_with_no_tabs_has_one_unlabelled_tab(): void {
		$model = Acf_Schema::model(
			array(
				$this->group(
					'group_b',
					$this->at( 'post_type', 'post_type_tvmaze' ),
					array(
						array(
							'type'  => 'post_object',
							'name'  => 'leztvmaze_our_show',
							'label' => 'TV Show',
						),
					),
				),
			)
		);

		$tabs = $model['post_types']['post_type_tvmaze'][0]['tabs'];
		$this->assertCount( 1, $tabs );
		$this->assertSame( '', $tabs[0]['label'] );
	}

	public function test_field_details_are_normalised(): void {
		$model = Acf_Schema::model(
			array(
				$this->group(
					'group_c',
					$this->at( 'post_type', 'post_type_characters' ),
					array(
						array(
							'type'         => 'taxonomy',
							'name'         => 'lezchars_gender',
							'label'        => 'Gender',
							'key'          => 'field_gender',
							'taxonomy'     => 'lez_gender',
							'field_type'   => 'select',
							'save_terms'   => 1,
							'required'     => 1,
							'instructions' => 'Gender <strong>identity</strong>',
						),
						array(
							'type'      => 'relationship',
							'name'      => 'lezchars_actor',
							'label'     => 'Actor',
							'post_type' => array( 'post_type_actors' ),
							'min'       => 1,
							'max'       => '',
						),
						array(
							'type'    => 'select',
							'name'    => 'type',
							'label'   => 'Type',
							'choices' => array(
								'regular' => 'Regular',
								'guest'   => 'Guest',
							),
						),
					),
				),
			)
		);

		$fields = $model['post_types']['post_type_characters'][0]['tabs'][0]['fields'];

		$this->assertSame(
			array(
				'name'         => 'lezchars_gender',
				'label'        => 'Gender',
				'type'         => 'taxonomy',
				'key'          => 'field_gender',
				'required'     => true,
				'instructions' => 'Gender identity',
				'taxonomy'     => 'lez_gender',
				'appearance'   => 'select',
				'saves_terms'  => true,
				'post_types'   => array(),
				'multiple'     => false,
				'min'          => null,
				'max'          => null,
				'choices'      => array(),
				'sub_fields'   => array(),
			),
			$fields[0]
		);
		$this->assertSame( array( 'post_type_actors' ), $fields[1]['post_types'] );
		$this->assertSame( 1, $fields[1]['min'] );
		$this->assertNull( $fields[1]['max'] );
		$this->assertSame(
			array(
				'regular' => 'Regular',
				'guest'   => 'Guest',
			),
			$fields[2]['choices']
		);
	}

	public function test_repeater_and_group_sub_fields_nest(): void {
		$model = Acf_Schema::model(
			array(
				$this->group(
					'group_d',
					$this->at( 'options_page', 'lwtv-debugging' ),
					array(
						array(
							'type'       => 'group',
							'name'       => 'logging',
							'label'      => 'Logging',
							'sub_fields' => array(
								array(
									'type'  => 'true_false',
									'name'  => 'debug_mode',
									'label' => 'Toggle',
								),
							),
						),
					),
				),
			)
		);

		$field = $model['options_pages']['lwtv-debugging'][0]['tabs'][0]['fields'][0];
		$this->assertSame( 'debug_mode', $field['sub_fields'][0]['name'] );
		$this->assertSame( array(), $field['sub_fields'][0]['sub_fields'] );
	}

	public function test_groups_are_placed_by_location(): void {
		$model = Acf_Schema::model(
			array(
				$this->group(
					'group_terms',
					array_merge(
						$this->at( 'taxonomy', 'lez_tropes' ),
						$this->at( 'taxonomy', 'lez_genres' )
					),
					array()
				),
				$this->group( 'group_user', $this->at( 'user_form', 'all' ), array() ),
				$this->group( 'group_odd', $this->at( 'nav_menu', 'primary' ), array() ),
			)
		);

		$this->assertSame( 'group_terms', $model['term_groups'][0]['key'] );
		$this->assertSame( array( 'lez_tropes', 'lez_genres' ), $model['term_groups'][0]['taxonomies'] );
		$this->assertSame( 'group_user', $model['user_groups'][0]['key'] );
		$this->assertSame( 'group_odd', $model['other_groups'][0]['key'] );
	}

	public function test_inactive_groups_are_skipped(): void {
		$inactive           = $this->group( 'group_off', $this->at( 'post_type', 'post_type_shows' ), array() );
		$inactive['active'] = false;

		$this->assertSame( array(), Acf_Schema::model( array( $inactive ) )['post_types'] );
	}

	public function test_groups_on_one_post_type_follow_menu_order(): void {
		$late               = $this->group( 'group_late', $this->at( 'post_type', 'post_type_shows' ), array() );
		$late['menu_order'] = 20;
		$early              = $this->group( 'group_early', $this->at( 'post_type', 'post_type_shows' ), array() );

		$model = Acf_Schema::model( array( $late, $early ) );

		$this->assertSame( array( 'group_early', 'group_late' ), array_column( $model['post_types']['post_type_shows'], 'key' ) );
	}

	public function test_taxonomy_reference_flags_custom_icons_and_saving_fields(): void {
		$model = Acf_Schema::model(
			array(
				$this->group(
					'group_icons',
					$this->at( 'taxonomy', 'lez_tropes' ),
					array(
						array(
							'type'  => 'select',
							'name'  => Acf_Schema::ICON_FIELD,
							'label' => 'Icon',
						),
					),
				),
				$this->group(
					'group_show',
					$this->at( 'post_type', 'post_type_shows' ),
					array(
						array(
							'type'     => 'taxonomy',
							'name'     => 'lezshows_tropes',
							'label'    => 'Tropes',
							'taxonomy' => 'lez_tropes',
						),
					),
				),
			),
			array(
				'lez_tropes' => array(
					'label'      => 'Tropes',
					'post_types' => array( 'post_type_shows' ),
				),
				'lez_stars'  => array(
					'label'      => 'Stars',
					'post_types' => array( 'post_type_shows' ),
				),
			)
		);

		$this->assertSame(
			array(
				'lez_tropes' => array(
					'label'        => 'Tropes',
					'post_types'   => array( 'post_type_shows' ),
					'custom_icons' => true,
					'fields'       => array( 'lezshows_tropes' ),
					'deprecated'   => false,
				),
				'lez_stars'  => array(
					'label'        => 'Stars',
					'post_types'   => array( 'post_type_shows' ),
					'custom_icons' => false,
					'fields'       => array(),
					'deprecated'   => false,
				),
			),
			$model['taxonomies']
		);
	}

	public function test_deprecated_taxonomies_are_flagged(): void {
		$model = Acf_Schema::model(
			array(),
			array(
				'shadow_tax_characters' => array(
					'label'      => 'SHADOW Characters',
					'post_types' => array( 'post_type_characters' ),
					'deprecated' => true,
				),
			)
		);

		$this->assertTrue( $model['taxonomies']['shadow_tax_characters']['deprecated'] );
	}

	/**
	 * The committed field groups, decoded.
	 *
	 * @return array
	 */
	private function committed_groups(): array {
		$groups = array();
		foreach ( glob( __DIR__ . '/../../../plugins/lwtv-plugin/acf-json/*.json' ) as $file ) {
			$groups[] = json_decode( file_get_contents( $file ), true );
		}
		return $groups;
	}

	public function test_committed_groups_have_one_group_per_main_post_type(): void {
		$model = Acf_Schema::model( $this->committed_groups() );

		foreach ( array( 'post_type_shows', 'post_type_characters', 'post_type_actors', 'post_type_tvmaze' ) as $post_type ) {
			$this->assertCount( 1, $model['post_types'][ $post_type ], $post_type );
		}
		$this->assertSame(
			array( 'Gender/Sexuality', 'Life Details', 'Verified Sources', 'Social Media', 'Administrative' ),
			array_column( $model['post_types']['post_type_actors'][0]['tabs'], 'label' )
		);
		$this->assertArrayHasKey( 'lwtv-auto-posting', $model['options_pages'] );
		$this->assertArrayHasKey( 'lwtv-debugging', $model['options_pages'] );
		$this->assertCount( 4, $model['term_groups'] );
		$this->assertCount( 1, $model['user_groups'] );
		$this->assertSame( array(), $model['other_groups'] );
	}
}
