<?php
/**
 * The Data Architecture page as Markdown, in the layout of the hand-written
 * versions on docs.lezwatchtv.com: Notes, then post types, options pages,
 * taxonomies, user profile and cross-CPT data, with a field table per tab.
 *
 * Pure: the model from Build\Acf_Schema (and optionally a Build\Acf_Diff
 * changelog) in, a string out. This is a docs file, not a WordPress screen, so
 * nothing here goes through translation.
 *
 * @package LWTV
 */

namespace LWTV\Docs\Format;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Markdown {

	/**
	 * Field table header.
	 */
	const FIELD_HEADER = array( 'Data', 'ACF Type', 'Name', 'Notes' );

	/**
	 * How a taxonomy field's `field_type` reads in Notes.
	 */
	const APPEARANCES = array(
		'select'       => 'single select',
		'multi_select' => 'multi-select',
		'checkbox'     => 'checkbox (multi)',
		'radio'        => 'radio (single)',
	);

	/**
	 * Most choices listed inline; more than this and Notes gives a count.
	 */
	const MAX_INLINE_CHOICES = 8;

	/**
	 * Render the page.
	 *
	 * @param array $model Model from Acf_Schema::model().
	 * @param array $page  {
	 *     @type string     $version    Page title, e.g. v26.
	 *     @type string     $date       Line under the title.
	 *     @type string     $source     Optional provenance line.
	 *     @type string     $since      Ref the changelog compares against.
	 *     @type array|null $changelog  From Acf_Diff::diff(), or null for none.
	 *     @type array      $post_types post type slug => heading, in page order.
	 *     @type array      $auto_meta  Rows: key, post_type, label, description, writer.
	 *     @type array      $cross_cpt  Rows: data, type, used_by, name, notes.
	 * }
	 *
	 * @return string
	 */
	public static function render( array $model, array $page ): string {
		$out   = array();
		$out[] = '# ' . ( $page['version'] ?? '' );
		$out[] = (string) ( $page['date'] ?? '' );
		if ( ! empty( $page['source'] ) ) {
			$out[] = '> ' . $page['source'];
		}

		$out[] = '## Notes';
		$out   = array_merge( $out, self::notes( $page['changelog'] ?? null, (string) ( $page['since'] ?? '' ), (array) ( $page['skipped'] ?? array() ) ) );

		$out[] = '## ACF Field Groups';
		$out[] = 'Fields are managed in ACF field groups, saved as JSON in `plugins/lwtv-plugin/acf-json/`. Each post type has one group, split into tabs. Taxonomy fields save their terms to the post.';

		$labels = self::post_type_labels( $model, (array) ( $page['post_types'] ?? array() ) );
		$out[]  = '## Custom Post Types';
		$list   = array();
		foreach ( $labels as $slug => $label ) {
			$list[] = sprintf( '- %s: `%s`', $label, $slug );
		}
		$out[] = implode( "\n", $list );

		$auto = array();
		foreach ( (array) ( $page['auto_meta'] ?? array() ) as $row ) {
			$auto[ $row['post_type'] ?? '' ][] = $row;
		}

		foreach ( $labels as $slug => $label ) {
			$out[] = '### ' . $label;
			foreach ( $model['post_types'][ $slug ] ?? array() as $group ) {
				$out = array_merge( $out, self::group( $group, 4 ) );
			}
			if ( ! empty( $auto[ $slug ] ) ) {
				$out[] = '##### Auto-populated (server-side, not editable in ACF)';
				$out[] = self::table(
					array( 'Data', 'Name', 'Notes', 'Written By' ),
					array_map(
						function ( $row ) {
							return array( $row['label'] ?? '', self::code( $row['key'] ?? '' ), $row['description'] ?? '', $row['writer'] ?? '' );
						},
						$auto[ $slug ]
					)
				);
			}
		}

		if ( ! empty( $model['options_pages'] ) ) {
			$out[] = '## Options Pages';
			foreach ( $model['options_pages'] as $slug => $groups ) {
				foreach ( $groups as $group ) {
					$out[] = sprintf( '### %s %s', $group['title'], self::code( $group['key'] ) );
					$out[] = sprintf( 'Options page: %s. Values are stored as options, not post meta.', self::code( $slug ) );
					$out   = array_merge( $out, self::tabs( $group, 4 ) );
				}
			}
		}

		$out[] = '## Taxonomies';
		if ( ! empty( $model['term_groups'] ) ) {
			$out[] = '### Term Field Groups';
			foreach ( $model['term_groups'] as $group ) {
				$out[] = sprintf( '#### Group: %s %s', $group['title'], self::code( $group['key'] ) );
				$out[] = 'Applies to: ' . self::codes( $group['taxonomies'] );
				$out   = array_merge( $out, self::tabs( $group, 5 ) );
			}
		}
		if ( ! empty( $model['taxonomies'] ) ) {
			$out[] = '### Taxonomy Reference';
			$rows  = array();
			foreach ( $model['taxonomies'] as $slug => $taxonomy ) {
				$rows[] = array(
					$taxonomy['label'] . ( $taxonomy['deprecated'] ? ' (deprecated)' : '' ),
					self::code( $slug ),
					$taxonomy['custom_icons'] ? 'Yes' : 'No',
					self::codes( $taxonomy['post_types'] ),
					self::codes( $taxonomy['fields'] ),
				);
			}
			$out[] = self::table( array( 'Data', 'Name', 'Custom Icons', 'Used By', 'Fields' ), $rows );
		}

		if ( ! empty( $model['user_groups'] ) ) {
			$out[] = '## User Profile';
			foreach ( $model['user_groups'] as $group ) {
				$out = array_merge( $out, self::group( $group, 4 ) );
			}
		}

		if ( ! empty( $model['other_groups'] ) ) {
			$out[] = '## Other Field Groups';
			foreach ( $model['other_groups'] as $group ) {
				$out = array_merge( $out, self::group( $group, 4 ) );
			}
		}

		$other = array();
		foreach ( $auto as $post_type => $rows ) {
			if ( ! isset( $labels[ $post_type ] ) ) {
				foreach ( $rows as $row ) {
					$other[] = array( $row['label'] ?? '', self::code( (string) $post_type ), self::code( $row['key'] ?? '' ), $row['description'] ?? '', $row['writer'] ?? '' );
				}
			}
		}
		if ( ! empty( $other ) ) {
			$out[] = '## Other Auto-populated Meta';
			$out[] = self::table( array( 'Data', 'Post Type', 'Name', 'Notes', 'Written By' ), $other );
		}

		if ( ! empty( $page['cross_cpt'] ) ) {
			$out[] = '## Cross CPT Data';
			$out[] = self::table(
				array( 'Data', 'Type', 'Used By', 'Name', 'Notes' ),
				array_map(
					function ( $row ) {
						return array( $row['data'] ?? '', $row['type'] ?? '', $row['used_by'] ?? '', $row['name'] ?? '', $row['notes'] ?? '' );
					},
					$page['cross_cpt']
				)
			);
		}

		return implode(
			"\n\n",
			array_filter(
				$out,
				function ( $block ) {
					return '' !== $block;
				}
			)
		) . "\n";
	}

	/**
	 * The Notes section: the changelog, or a line saying there is none.
	 *
	 * @param array|null $changelog From Acf_Diff::diff().
	 * @param string     $since     Ref compared against.
	 * @param array      $skipped   Files at the ref that weren't valid JSON.
	 *
	 * @return array Blocks.
	 */
	private static function notes( ?array $changelog, string $since, array $skipped ): array {
		if ( null === $changelog ) {
			return array( 'No changelog: run with `--since=<ref>` to compare against a release.' );
		}

		$out   = array();
		$out[] = sprintf( 'Changes since %s.', self::code( $since ) );
		if ( ! empty( $skipped ) ) {
			$out[] = sprintf(
				'> Not valid JSON at %s, so left out of the comparison: %s. Its fields may show as New instead of Changed.',
				self::code( $since ),
				self::codes( $skipped )
			);
		}

		foreach ( array(
			'new'     => 'New',
			'changed' => 'Changed',
			'removed' => 'Removed',
		) as $section => $heading ) {
			$out[] = '### ' . $heading;
			$items = array();
			foreach ( $changelog[ $section ] ?? array() as $entry ) {
				$items[] = '- ' . self::entry( $entry, 'changed' === $section );
			}
			$out[] = empty( $items ) ? '- None.' : implode( "\n", $items );
		}

		if ( ! empty( $changelog['rename_candidates'] ) ) {
			$out[] = '### Possible renames (confirm before publishing)';
			$out[] = 'A rename changes the meta key, so existing data stays under the old key unless it was migrated. Confirm each one, or list it as Removed plus New.';
			$items = array();
			foreach ( $changelog['rename_candidates'] as $candidate ) {
				$why     = 'shape' === $candidate['match']
					? 'the only removed and only new field of this type here'
					: 'same ACF field key';
				$details = empty( $candidate['details'] ) ? '' : ' ' . implode( ' ', $candidate['details'] );
				$items[] = sprintf( '- %s → %s: %s.%s', self::code( $candidate['from']['path'] ), self::code( $candidate['to']['path'] ), $why, $details );
			}
			$out[] = implode( "\n", $items );
		}

		return $out;
	}

	/**
	 * One changelog line.
	 *
	 * @param array $entry   Entry from Acf_Diff.
	 * @param bool  $changed Whether this is a Changed entry.
	 *
	 * @return string
	 */
	private static function entry( array $entry, bool $changed ): string {
		$details = implode( ' ', $entry['details'] ?? array() );

		if ( 'group' === ( $entry['kind'] ?? '' ) ) {
			return trim( sprintf( 'Field group %s (%s). %s', self::code( $entry['group'] ), $entry['title'], $details ) );
		}

		$name = sprintf( '%s (%s)', self::code( $entry['path'] ), $entry['label'] );
		if ( $changed ) {
			return $name . ': ' . $details;
		}

		$where = $entry['title'] . ( '' === $entry['tab'] ? '' : ' › ' . $entry['tab'] );
		return sprintf( '%s, %s, in %s.', $name, $entry['type'], $where );
	}

	/**
	 * A group: heading, then its tabs.
	 *
	 * @param array $group Group from the model.
	 * @param int   $level Heading level of the group.
	 *
	 * @return array Blocks.
	 */
	private static function group( array $group, int $level ): array {
		return array_merge(
			array( sprintf( '%s Group: %s %s', str_repeat( '#', $level ), $group['title'], self::code( $group['key'] ) ) ),
			self::tabs( $group, $level + 1 )
		);
	}

	/**
	 * A group's tabs: heading (unless the group has no tabs) and field table,
	 * then a sub-field table for each repeater or group field.
	 *
	 * @param array $group Group from the model.
	 * @param int   $level Heading level of a tab.
	 *
	 * @return array Blocks.
	 */
	private static function tabs( array $group, int $level ): array {
		$out = array();
		foreach ( $group['tabs'] as $tab ) {
			if ( '' !== $tab['label'] ) {
				$out[] = sprintf( '%s Tab: %s', str_repeat( '#', $level ), $tab['label'] );
			}
			$out = array_merge( $out, self::fields( $tab['fields'], min( 6, $level + 1 ) ) );
		}
		return $out;
	}

	/**
	 * A field table, followed by a table per field that has sub-fields.
	 *
	 * @param array $fields Fields.
	 * @param int   $level  Heading level for sub-field tables.
	 *
	 * @return array Blocks.
	 */
	private static function fields( array $fields, int $level ): array {
		if ( empty( $fields ) ) {
			return array();
		}

		$rows   = array();
		$nested = array();
		foreach ( $fields as $field ) {
			$rows[] = array( $field['label'], $field['type'], self::code( $field['name'] ), self::field_notes( $field ) );
			if ( ! empty( $field['sub_fields'] ) ) {
				$nested[] = $field;
			}
		}

		$out = array( self::table( self::FIELD_HEADER, $rows ) );
		foreach ( $nested as $field ) {
			$out[] = sprintf( '%s Sub-fields: %s (%s)', str_repeat( '#', $level ), $field['label'], self::code( $field['name'] ) );
			$out   = array_merge( $out, self::fields( $field['sub_fields'], $level ) );
		}
		return $out;
	}

	/**
	 * The Notes cell for one field: storage facts first, then the field's own
	 * instructions from ACF.
	 *
	 * @param array $field Field from the model.
	 *
	 * @return string
	 */
	public static function field_notes( array $field ): string {
		$notes = array();

		switch ( $field['type'] ) {
			case 'taxonomy':
				$notes[] = trim( self::code( $field['taxonomy'] ) . ', ' . ( self::APPEARANCES[ $field['appearance'] ] ?? $field['appearance'] ), ', ' ) . '.';
				break;
			case 'relationship':
			case 'post_object':
			case 'page_link':
				if ( ! empty( $field['post_types'] ) ) {
					$notes[] = sprintf( 'Links to %s.', implode( ' or ', array_map( array( self::class, 'code' ), $field['post_types'] ) ) );
				}
				break;
			case 'date_picker':
				$notes[] = 'Stored as Ymd.';
				break;
			case 'repeater':
			case 'group':
			case 'flexible_content':
				if ( ! empty( $field['sub_fields'] ) ) {
					$notes[] = 'Sub-fields below.';
				}
				break;
		}

		if ( in_array( $field['type'], array( 'select', 'checkbox', 'radio', 'button_group' ), true ) ) {
			$count = count( $field['choices'] );
			if ( 0 === $count ) {
				$notes[] = 'Options filled in by code.';
			} elseif ( $count <= self::MAX_INLINE_CHOICES ) {
				$notes[] = 'Options: ' . implode( ' / ', array_map( 'strval', $field['choices'] ) ) . '.';
			} else {
				$notes[] = sprintf( '%d options.', $count );
			}
		}

		if ( $field['multiple'] ) {
			$notes[] = 'Multiple.';
		}
		if ( null !== $field['min'] ) {
			$notes[] = sprintf( 'Min %d.', $field['min'] );
		}
		if ( null !== $field['max'] ) {
			$notes[] = sprintf( 'Max %d.', $field['max'] );
		}
		if ( $field['required'] ) {
			$notes[] = 'Required.';
		}
		if ( '' !== $field['instructions'] ) {
			$notes[] = $field['instructions'];
		}

		return implode( ' ', $notes );
	}

	/**
	 * Post types in page order: the ones named first, then any others the
	 * model has, labelled by slug.
	 *
	 * @param array $model  Model.
	 * @param array $labels post type => heading.
	 *
	 * @return array
	 */
	private static function post_type_labels( array $model, array $labels ): array {
		foreach ( array_keys( $model['post_types'] ) as $slug ) {
			if ( ! isset( $labels[ $slug ] ) ) {
				$labels[ $slug ] = $slug;
			}
		}
		return $labels;
	}

	/**
	 * A Markdown table.
	 *
	 * @param array $header Column names.
	 * @param array $rows   Rows of cells.
	 *
	 * @return string
	 */
	private static function table( array $header, array $rows ): string {
		$lines = array(
			'| ' . implode( ' | ', $header ) . ' |',
			'|' . str_repeat( '---|', count( $header ) ),
		);
		foreach ( $rows as $row ) {
			$lines[] = '| ' . implode( ' | ', array_map( array( self::class, 'cell' ), $row ) ) . ' |';
		}
		return implode( "\n", $lines );
	}

	/**
	 * A table cell: one line, pipes escaped.
	 *
	 * @param mixed $value Cell value.
	 *
	 * @return string
	 */
	private static function cell( $value ): string {
		$value = trim( preg_replace( '/\s+/', ' ', (string) $value ) );
		return str_replace( '|', '\|', $value );
	}

	/**
	 * Inline code, or empty for an empty value.
	 *
	 * @param string $value Value.
	 *
	 * @return string
	 */
	private static function code( string $value ): string {
		return '' === $value ? '' : '`' . $value . '`';
	}

	/**
	 * A comma-separated list of inline code, or a dash for none.
	 *
	 * @param array $values Values.
	 *
	 * @return string
	 */
	private static function codes( array $values ): string {
		return empty( $values ) ? '—' : implode( ', ', array_map( array( self::class, 'code' ), $values ) );
	}
}
