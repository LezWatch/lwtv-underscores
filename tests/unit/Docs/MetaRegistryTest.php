<?php
/**
 * Unit tests for the auto-populated meta registry, and the drift check that
 * keeps it honest: every meta key the plugin writes by literal name has to be
 * an ACF field, a documented registry entry, or a listed internal key.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Docs;

use PHPUnit\Framework\TestCase;
use LWTV\Docs\Build\Acf_Schema;
use LWTV\Docs\Build\Meta_Registry;

class MetaRegistryTest extends TestCase {

	/**
	 * The plugin's PHP directory.
	 */
	const PHP_DIR = __DIR__ . '/../../../plugins/lwtv-plugin/php';

	public function test_literal_keys_are_found_in_every_call_shape(): void {
		$source = <<<'PHP'
			update_post_meta( $post_id, 'one_key', $value );
			add_post_meta( $post->ID, 'two_key', 1, true );
			update_term_meta( $term_id, 'three_key', '1' );
			update_post_meta( $one_data['id'], 'four_key', $one_data );
			update_post_meta(
				$post_id,
				'five_key',
				array()
			);
			update_post_meta( (int) $id, "six_key", 1 );
			PHP;

		$this->assertSame(
			array( 'one_key', 'two_key', 'three_key', 'four_key', 'five_key', 'six_key' ),
			Meta_Registry::literal_keys( $source )
		);
	}

	public function test_constant_and_built_keys_are_not_literal(): void {
		$source = <<<'PHP'
			update_post_meta( $id, self::META_CHECKED, time() );
			update_post_meta( $id, 'lezshows_char_' . $title, $data );
			update_post_meta( $id, "lezchars_show_group_{$count}_show", $show );
			update_post_meta( $id, $type['meta_tmdb'], $tmdb );
			// update_post_meta() unslashes, which would eat the backslashes.
			PHP;

		$this->assertSame( array(), Meta_Registry::literal_keys( $source ) );
	}

	/**
	 * Literal meta keys written anywhere in the plugin, key => first file.
	 *
	 * @return array
	 */
	private function written_keys(): array {
		$found = array();
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::PHP_DIR, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$path = $file->getPathname();
			if ( 'php' !== $file->getExtension() || str_contains( $path, '/vendor/' ) || str_contains( $path, '/node_modules/' ) ) {
				continue;
			}
			foreach ( Meta_Registry::literal_keys( (string) file_get_contents( $path ) ) as $key ) {
				$found[ $key ] = $found[ $key ] ?? substr( $path, strlen( self::PHP_DIR ) + 1 );
			}
		}
		return $found;
	}

	/**
	 * Every ACF field name in the committed field groups, sub-fields included.
	 *
	 * @return array
	 */
	private function acf_names(): array {
		$names = array();
		$walk  = function ( array $fields ) use ( &$walk, &$names ) {
			foreach ( $fields as $field ) {
				if ( '' !== $field['name'] ) {
					$names[] = $field['name'];
				}
				$walk( $field['sub_fields'] );
			}
		};
		foreach ( glob( self::PHP_DIR . '/../acf-json/*.json' ) as $file ) {
			$group = Acf_Schema::group( json_decode( (string) file_get_contents( $file ), true ) );
			$walk( Acf_Schema::flatten( $group ) );
		}
		return array_values( array_unique( $names ) );
	}

	public function test_every_written_meta_key_is_accounted_for(): void {
		$acf     = $this->acf_names();
		$missing = array();

		foreach ( $this->written_keys() as $key => $file ) {
			// ACF stores a `_name` reference row next to every field value.
			$field = str_starts_with( $key, '_' ) ? substr( $key, 1 ) : $key;
			if ( in_array( $field, $acf, true ) || Meta_Registry::knows( $key ) ) {
				continue;
			}
			$missing[] = sprintf( '%s (written in %s)', $key, $file );
		}

		$this->assertSame(
			array(),
			$missing,
			'Add these to LWTV\Docs\Build\Meta_Registry: KEYS to document them on the Data Architecture page, or INTERNAL for bookkeeping. See docs/operations/data-architecture-docs.md.'
		);
	}

	public function test_registry_keys_are_not_acf_fields(): void {
		$both = array_intersect( array_merge( array_keys( Meta_Registry::KEYS ), array_keys( Meta_Registry::INTERNAL ) ), $this->acf_names() );

		$this->assertSame( array(), array_values( $both ), 'ACF fields are documented from acf-json already.' );
	}

	public function test_no_key_is_both_documented_and_internal(): void {
		$this->assertSame( array(), array_keys( array_intersect_key( Meta_Registry::KEYS, Meta_Registry::INTERNAL ) ) );
	}

	public function test_every_entry_is_complete(): void {
		foreach ( Meta_Registry::KEYS as $key => $entry ) {
			$this->assertNotEmpty( $entry['post_types'], $key );
			foreach ( array( 'label', 'description', 'writer' ) as $part ) {
				$this->assertNotSame( '', trim( (string) ( $entry[ $part ] ?? '' ) ), "$key $part" );
			}
		}
		foreach ( Meta_Registry::INTERNAL as $key => $why ) {
			$this->assertNotSame( '', trim( $why ), $key );
		}
	}

	public function test_rows_repeat_a_shared_key_per_post_type(): void {
		$rows = array_values(
			array_filter(
				Meta_Registry::rows(),
				function ( $row ) {
					return 'lwtv_has_new_char' === $row['key'];
				}
			)
		);

		$this->assertSame( array( 'post_type_shows', 'post_type_actors' ), array_column( $rows, 'post_type' ) );
		$this->assertSame( array( 'key', 'post_type', 'label', 'description', 'writer' ), array_keys( $rows[0] ) );
	}
}
