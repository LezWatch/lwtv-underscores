<?php
/**
 * ACF field groups, as exported to acf-json, turned into the Data Architecture model.
 *
 * The model is what the docs page documents: for each post type, options page,
 * taxonomy and user form, the field groups on it, their tabs, and each field's
 * meta key, label, type and storage details. Taxonomy registrations come in
 * separately, because they live in PHP, not ACF.
 *
 * Pure: arrays in, arrays out. See docs/operations/data-architecture-docs.md.
 *
 * @package LWTV
 */

namespace LWTV\Docs\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Acf_Schema {

	/**
	 * The term field that gives a taxonomy custom icons.
	 */
	const ICON_FIELD = 'lez_termsmeta_icon';

	/**
	 * Location params, and the model section a group on each one goes to.
	 */
	const SECTIONS = array(
		'post_type'    => 'post_types',
		'options_page' => 'options_pages',
		'taxonomy'     => 'term_groups',
		'user_form'    => 'user_groups',
	);

	/**
	 * Build the doc model.
	 *
	 * @param array $groups     Decoded acf-json field groups.
	 * @param array $taxonomies Registered taxonomies: slug => [ label, post_types, deprecated? ].
	 *
	 * @return array {
	 *     @type array $post_types    post type => list of groups.
	 *     @type array $options_pages options page slug => list of groups.
	 *     @type array $term_groups   list of groups, each with a `taxonomies` list.
	 *     @type array $user_groups   list of groups.
	 *     @type array $other_groups  list of groups on any other location.
	 *     @type array $taxonomies    slug => [ label, post_types, custom_icons, fields, deprecated ].
	 * }
	 */
	public static function model( array $groups, array $taxonomies = array() ): array {
		$model = array(
			'post_types'    => array(),
			'options_pages' => array(),
			'term_groups'   => array(),
			'user_groups'   => array(),
			'other_groups'  => array(),
		);

		$groups = array_values(
			array_filter(
				$groups,
				function ( $group ) {
					return is_array( $group ) && ( ! array_key_exists( 'active', $group ) || ! empty( $group['active'] ) );
				}
			)
		);

		usort(
			$groups,
			function ( $a, $b ) {
				return array( (int) ( $a['menu_order'] ?? 0 ), (string) ( $a['key'] ?? '' ) )
					<=> array( (int) ( $b['menu_order'] ?? 0 ), (string) ( $b['key'] ?? '' ) );
			}
		);

		foreach ( $groups as $group ) {
			$built     = self::group( $group );
			$locations = self::locations( $group['location'] ?? array() );

			if ( empty( $locations ) ) {
				$model['other_groups'][] = $built;
				continue;
			}

			foreach ( $locations as $param => $values ) {
				$section = self::SECTIONS[ $param ] ?? 'other_groups';

				if ( 'post_types' === $section || 'options_pages' === $section ) {
					foreach ( $values as $value ) {
						$model[ $section ][ $value ][] = $built;
					}
				} elseif ( 'term_groups' === $section ) {
					$model[ $section ][] = $built + array( 'taxonomies' => $values );
				} else {
					$model[ $section ][] = $built;
				}
			}
		}

		$model['taxonomies'] = self::taxonomies( $taxonomies, $model );

		return $model;
	}

	/**
	 * One field group: key, title, and its fields split into tabs.
	 *
	 * @param array $group Decoded field group.
	 *
	 * @return array
	 */
	public static function group( array $group ): array {
		$tabs    = array();
		$current = array(
			'label'  => '',
			'fields' => array(),
		);

		foreach ( $group['fields'] ?? array() as $field ) {
			if ( 'tab' === ( $field['type'] ?? '' ) ) {
				if ( ! empty( $current['fields'] ) || '' !== $current['label'] ) {
					$tabs[] = $current;
				}
				$current = array(
					'label'  => (string) ( $field['label'] ?? '' ),
					'fields' => array(),
				);
				continue;
			}
			$current['fields'][] = self::field( $field );
		}
		$tabs[] = $current;

		return array(
			'key'   => (string) ( $group['key'] ?? '' ),
			'title' => (string) ( $group['title'] ?? '' ),
			'tabs'  => $tabs,
		);
	}

	/**
	 * One field, reduced to what the docs page shows.
	 *
	 * @param array $field Decoded ACF field.
	 *
	 * @return array
	 */
	public static function field( array $field ): array {
		$post_types = $field['post_type'] ?? array();

		return array(
			'name'         => (string) ( $field['name'] ?? '' ),
			'label'        => (string) ( $field['label'] ?? '' ),
			'type'         => (string) ( $field['type'] ?? '' ),
			'key'          => (string) ( $field['key'] ?? '' ),
			'required'     => ! empty( $field['required'] ),
			'instructions' => trim( strip_tags( (string) ( $field['instructions'] ?? '' ) ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- pure class; wp_strip_all_tags() needs WordPress.
			'taxonomy'     => (string) ( $field['taxonomy'] ?? '' ),
			'appearance'   => (string) ( $field['field_type'] ?? '' ),
			'saves_terms'  => ! empty( $field['save_terms'] ),
			'post_types'   => array_values(
				array_filter(
					(array) $post_types,
					function ( $value ) {
						return is_string( $value ) && '' !== $value;
					}
				)
			),
			'multiple'     => ! empty( $field['multiple'] ),
			'min'          => self::limit( $field['min'] ?? null ),
			'max'          => self::limit( $field['max'] ?? null ),
			'choices'      => is_array( $field['choices'] ?? null ) ? $field['choices'] : array(),
			'sub_fields'   => array_map( array( self::class, 'field' ), $field['sub_fields'] ?? array() ),
		);
	}

	/**
	 * A min/max as an int, or null when ACF stored it blank or zero (no limit).
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int|null
	 */
	private static function limit( $value ): ?int {
		if ( ! is_numeric( $value ) || 0 === (int) $value ) {
			return null;
		}
		return (int) $value;
	}

	/**
	 * The `==` location values of a group, by param, in first-seen order.
	 *
	 * ACF locations are OR sets of AND rules. Every `==` rule is a place the
	 * group appears, which is all the docs need; `!=` rules only narrow one.
	 *
	 * @param array $location ACF location rules.
	 *
	 * @return array param => list of values.
	 */
	private static function locations( array $location ): array {
		$found = array();
		foreach ( $location as $rules ) {
			foreach ( (array) $rules as $rule ) {
				if ( '==' !== ( $rule['operator'] ?? '' ) || empty( $rule['param'] ) ) {
					continue;
				}
				$param = (string) $rule['param'];
				$value = (string) ( $rule['value'] ?? '' );
				if ( ! in_array( $value, $found[ $param ] ?? array(), true ) ) {
					$found[ $param ][] = $value;
				}
			}
		}
		return $found;
	}

	/**
	 * The taxonomy reference: registrations, plus which fields save to each
	 * taxonomy and whether its terms take a custom icon.
	 *
	 * @param array $taxonomies Registered taxonomies.
	 * @param array $model      The model built so far.
	 *
	 * @return array
	 */
	private static function taxonomies( array $taxonomies, array $model ): array {
		$icons = array();
		foreach ( $model['term_groups'] as $group ) {
			foreach ( self::flatten( $group ) as $field ) {
				if ( self::ICON_FIELD === $field['name'] ) {
					$icons = array_merge( $icons, $group['taxonomies'] );
				}
			}
		}

		$fields = array();
		foreach ( $model['post_types'] as $groups ) {
			foreach ( $groups as $group ) {
				foreach ( self::flatten( $group ) as $field ) {
					if ( 'taxonomy' === $field['type'] && '' !== $field['taxonomy'] ) {
						$fields[ $field['taxonomy'] ][] = $field['name'];
					}
				}
			}
		}

		$out = array();
		foreach ( $taxonomies as $slug => $taxonomy ) {
			$out[ $slug ] = array(
				'label'        => (string) ( $taxonomy['label'] ?? $slug ),
				'post_types'   => array_values( (array) ( $taxonomy['post_types'] ?? array() ) ),
				'custom_icons' => in_array( $slug, $icons, true ),
				'fields'       => array_values( array_unique( $fields[ $slug ] ?? array() ) ),
				'deprecated'   => ! empty( $taxonomy['deprecated'] ),
			);
		}
		return $out;
	}

	/**
	 * Every field of a built group, top level only, across its tabs.
	 *
	 * @param array $group A group from group().
	 *
	 * @return array
	 */
	public static function flatten( array $group ): array {
		$fields = array();
		foreach ( $group['tabs'] as $tab ) {
			foreach ( $tab['fields'] as $field ) {
				$fields[] = $field;
			}
		}
		return $fields;
	}
}
