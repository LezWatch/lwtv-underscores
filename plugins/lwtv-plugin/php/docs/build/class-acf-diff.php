<?php
/**
 * The Data Architecture changelog: what changed in the ACF field groups
 * between two versions of acf-json.
 *
 * Fields are matched across all groups, so a field that moved to another
 * group or tab shows as Changed, not as Removed plus New. Matching goes:
 *
 * 1. Same ACF field key. ACF keeps the key when a field is renamed in its UI,
 *    so a key whose meta key changed is a strong rename candidate.
 * 2. Same meta key in the same group and parent. Covers a field re-created
 *    with a new key but the same name.
 * 3. Within one group and parent, exactly one removed and one new field of the
 *    same type: a weak rename candidate.
 *
 * A changed meta key changes where the data is stored, so no rename is ever
 * reported as fact. Candidates go to a person, who confirms a rename (and
 * that the data was migrated) or splits it back into Removed + New.
 *
 * Pure: arrays in, arrays out. See docs/operations/data-architecture-docs.md.
 *
 * @package LWTV
 */

namespace LWTV\Docs\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Acf_Diff {

	/**
	 * Rename candidate: same ACF field key, different meta key.
	 */
	const MATCH_KEY = 'key';

	/**
	 * Rename candidate: the only removed and only new field of one type in a spot.
	 */
	const MATCH_SHAPE = 'shape';

	/**
	 * Diff two sets of decoded acf-json field groups.
	 *
	 * @param array $old_groups Field groups at the earlier version.
	 * @param array $new_groups Field groups now.
	 *
	 * @return array {
	 *     @type array $new               Entries (kind group|field).
	 *     @type array $changed           Field entries, each with `details`.
	 *     @type array $removed           Entries (kind group|field).
	 *     @type array $rename_candidates [ from, to, match, details ].
	 * }
	 */
	public static function diff( array $old_groups, array $new_groups ): array {
		$old_titles = self::titles( $old_groups );
		$new_titles = self::titles( $new_groups );
		$old_fields = self::fields( $old_groups );
		$new_fields = self::fields( $new_groups );

		$changed    = array();
		$candidates = array();

		// 1. Same ACF key.
		foreach ( $old_fields as $o => $old ) {
			if ( '' === $old['key'] ) {
				continue;
			}
			foreach ( $new_fields as $n => $new ) {
				if ( $new['key'] !== $old['key'] ) {
					continue;
				}
				self::pair( $old, $new, self::MATCH_KEY, $changed, $candidates );
				unset( $old_fields[ $o ], $new_fields[ $n ] );
				break;
			}
		}

		// 2. Same name in the same spot.
		foreach ( $old_fields as $o => $old ) {
			foreach ( $new_fields as $n => $new ) {
				if ( $new['spot'] !== $old['spot'] || $new['name'] !== $old['name'] ) {
					continue;
				}
				self::pair( $old, $new, self::MATCH_KEY, $changed, $candidates );
				unset( $old_fields[ $o ], $new_fields[ $n ] );
				break;
			}
		}

		// 3. The only removed and only new field of one type in a spot.
		$buckets = array();
		foreach ( $old_fields as $o => $old ) {
			$buckets[ $old['spot'] . '|' . $old['type'] ]['old'][] = $o;
		}
		foreach ( $new_fields as $n => $new ) {
			$buckets[ $new['spot'] . '|' . $new['type'] ]['new'][] = $n;
		}
		foreach ( $buckets as $bucket ) {
			if ( 1 !== count( $bucket['old'] ?? array() ) || 1 !== count( $bucket['new'] ?? array() ) ) {
				continue;
			}
			$o            = $bucket['old'][0];
			$n            = $bucket['new'][0];
			$candidates[] = array(
				'from'    => self::entry( $old_fields[ $o ] ),
				'to'      => self::entry( $new_fields[ $n ] ),
				'match'   => self::MATCH_SHAPE,
				'details' => self::changes( $old_fields[ $o ], $new_fields[ $n ] ),
			);
			unset( $old_fields[ $o ], $new_fields[ $n ] );
		}

		return array(
			'new'               => self::with_groups( $new_fields, $new_titles, $old_titles ),
			'changed'           => $changed,
			'removed'           => self::with_groups( $old_fields, $old_titles, $new_titles ),
			'rename_candidates' => $candidates,
		);
	}

	/**
	 * Record a matched pair as a rename candidate or a change.
	 *
	 * @param array  $before     Old field.
	 * @param array  $after      New field.
	 * @param string $how        How they matched.
	 * @param array  $changed    Changed entries, appended to.
	 * @param array  $candidates Rename candidates, appended to.
	 */
	private static function pair( array $before, array $after, string $how, array &$changed, array &$candidates ): void {
		$details = self::changes( $before, $after );

		if ( $before['name'] !== $after['name'] ) {
			$candidates[] = array(
				'from'    => self::entry( $before ),
				'to'      => self::entry( $after ),
				'match'   => $how,
				'details' => $details,
			);
			return;
		}

		if ( ! empty( $details ) ) {
			$changed[] = self::entry( $after ) + array( 'details' => $details );
		}
	}

	/**
	 * What differs between two versions of one field, as sentences.
	 *
	 * Instructions are left out on purpose: they are help text, and editing
	 * one isn't a data change.
	 *
	 * @param array $before Old field.
	 * @param array $after  New field.
	 *
	 * @return array
	 */
	private static function changes( array $before, array $after ): array {
		$out = array();

		if ( $before['group'] !== $after['group'] ) {
			$out[] = sprintf( 'Moved from %s to %s.', $before['group'], $after['group'] );
		}
		if ( $before['parent'] !== $after['parent'] ) {
			$out[] = sprintf( 'Parent: %s → %s.', self::show( $before['parent'] ), self::show( $after['parent'] ) );
		}
		if ( $before['tab'] !== $after['tab'] ) {
			$out[] = sprintf( 'Tab: %s → %s.', self::show( $before['tab'] ), self::show( $after['tab'] ) );
		}

		$labels = array(
			'label'      => 'Label',
			'type'       => 'Type',
			'taxonomy'   => 'Taxonomy',
			'appearance' => 'Appearance',
		);
		foreach ( $labels as $setting => $label ) {
			if ( $before[ $setting ] !== $after[ $setting ] ) {
				$out[] = sprintf( '%s: %s → %s.', $label, self::show( $before[ $setting ] ), self::show( $after[ $setting ] ) );
			}
		}

		if ( $before['post_types'] !== $after['post_types'] ) {
			$out[] = sprintf( 'Links to: %s → %s.', self::show( implode( ', ', $before['post_types'] ) ), self::show( implode( ', ', $after['post_types'] ) ) );
		}
		if ( $before['required'] !== $after['required'] ) {
			$out[] = $after['required'] ? 'Now required.' : 'No longer required.';
		}
		if ( $before['multiple'] !== $after['multiple'] ) {
			$out[] = $after['multiple'] ? 'Now allows multiple values.' : 'Now a single value.';
		}
		foreach ( array(
			'min' => 'Minimum',
			'max' => 'Maximum',
		) as $setting => $label ) {
			if ( $before[ $setting ] !== $after[ $setting ] ) {
				$out[] = sprintf( '%s: %s → %s.', $label, self::show( (string) $before[ $setting ] ), self::show( (string) $after[ $setting ] ) );
			}
		}

		$added   = array_diff( array_map( 'strval', array_keys( $after['choices'] ) ), array_map( 'strval', array_keys( $before['choices'] ) ) );
		$removed = array_diff( array_map( 'strval', array_keys( $before['choices'] ) ), array_map( 'strval', array_keys( $after['choices'] ) ) );
		if ( ! empty( $added ) ) {
			$out[] = sprintf( 'Choices added: %s.', implode( ', ', $added ) );
		}
		if ( ! empty( $removed ) ) {
			$out[] = sprintf( 'Choices removed: %s.', implode( ', ', $removed ) );
		}

		return $out;
	}

	/**
	 * Unmatched fields as entries, with a whole new or removed group folded
	 * into one group entry instead of a line per field.
	 *
	 * @param array $fields        Unmatched fields on this side.
	 * @param array $titles        Group titles on this side.
	 * @param array $other_titles  Group titles on the other side.
	 *
	 * @return array
	 */
	private static function with_groups( array $fields, array $titles, array $other_titles ): array {
		$out     = array();
		$folded  = array();
		$missing = array_diff_key( $titles, $other_titles );

		foreach ( $missing as $key => $title ) {
			$folded[ $key ] = array();
		}
		foreach ( $fields as $field ) {
			if ( isset( $folded[ $field['group'] ] ) ) {
				if ( '' === $field['parent'] ) {
					$folded[ $field['group'] ][] = $field['name'];
				}
				continue;
			}
			$out[] = self::entry( $field );
		}

		$groups = array();
		foreach ( $folded as $key => $names ) {
			$groups[] = array(
				'kind'    => 'group',
				'group'   => $key,
				'title'   => $missing[ $key ],
				'name'    => $key,
				'label'   => $missing[ $key ],
				'path'    => $key,
				'type'    => '',
				'tab'     => '',
				'details' => empty( $names ) ? array() : array( sprintf( 'Fields: %s.', implode( ', ', $names ) ) ),
			);
		}

		return array_merge( $groups, $out );
	}

	/**
	 * The public shape of one field entry.
	 *
	 * @param array $field Flattened field.
	 *
	 * @return array
	 */
	private static function entry( array $field ): array {
		return array(
			'kind'  => 'field',
			'group' => $field['group'],
			'title' => $field['title'],
			'name'  => $field['name'],
			'label' => $field['label'],
			'path'  => $field['path'],
			'type'  => $field['type'],
			'tab'   => $field['tab'],
		);
	}

	/**
	 * Group key => title.
	 *
	 * @param array $groups Field groups.
	 *
	 * @return array
	 */
	private static function titles( array $groups ): array {
		$out = array();
		foreach ( $groups as $group ) {
			if ( is_array( $group ) && ! empty( $group['key'] ) ) {
				$out[ (string) $group['key'] ] = (string) ( $group['title'] ?? $group['key'] );
			}
		}
		return $out;
	}

	/**
	 * Every field, sub-fields included, flattened with where it sits.
	 *
	 * @param array $groups Field groups.
	 *
	 * @return array
	 */
	private static function fields( array $groups ): array {
		$out = array();
		foreach ( $groups as $group ) {
			if ( ! is_array( $group ) || empty( $group['key'] ) ) {
				continue;
			}
			$built = Acf_Schema::group( $group );
			foreach ( $built['tabs'] as $tab ) {
				foreach ( $tab['fields'] as $field ) {
					self::flatten_into( $out, $field, $built, $tab['label'], array() );
				}
			}
		}
		return $out;
	}

	/**
	 * Add one field and its sub-fields to the flat list.
	 *
	 * @param array  $out     Flat list, appended to.
	 * @param array  $field   Field from Acf_Schema::field().
	 * @param array  $group   Group from Acf_Schema::group().
	 * @param string $tab     Tab label.
	 * @param array  $parents Parent field names, outermost first.
	 */
	private static function flatten_into( array &$out, array $field, array $group, string $tab, array $parents ): void {
		$parent = implode( ' > ', $parents );
		$out[]  = $field + array(
			'group'  => $group['key'],
			'title'  => $group['title'],
			'tab'    => $tab,
			'parent' => $parent,
			'path'   => implode( ' > ', array_merge( $parents, array( $field['name'] ) ) ),
			'spot'   => $group['key'] . '|' . $parent,
		);
		foreach ( $field['sub_fields'] as $sub_field ) {
			self::flatten_into( $out, $sub_field, $group, $tab, array_merge( $parents, array( $field['name'] ) ) );
		}
	}

	/**
	 * A value for a sentence: `(none)` when empty.
	 *
	 * @param string $value Value.
	 *
	 * @return string
	 */
	private static function show( string $value ): string {
		return '' === $value ? '(none)' : $value;
	}
}
