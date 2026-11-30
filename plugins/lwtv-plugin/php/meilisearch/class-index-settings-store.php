<?php
/**
 * Name: Index Settings Store
 * Description: The lwtv_meili_index_settings option: per-index overrides of the editable Meilisearch settings.
 *
 * { version: 1, indexes: { <type>: { <key>: { value, base } } } }, not
 * autoloaded. Only settings that differ from the defaults are stored, each
 * stamped with the fingerprint of the default it replaced (base), so a later
 * change to the default can be flagged. The option is deleted when nothing is
 * left. Build\Index_Overrides checks and shapes every value.
 *
 * @package LWTV
 */

namespace LWTV\Meilisearch;

use LWTV\Meilisearch\Build\Index_Defaults;
use LWTV\Meilisearch\Build\Index_Overrides;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Index_Settings_Store {

	const OPTION  = 'lwtv_meili_index_settings';
	const VERSION = 1;

	/**
	 * An index's built-in defaults.
	 *
	 * @param Index $index Index.
	 * @return array
	 * @throws \InvalidArgumentException For an unknown index type.
	 */
	public function defaults( Index $index ): array {
		return Index_Defaults::for( $index->type() );
	}

	/**
	 * Everything about one index's settings, from a single read of the option.
	 *
	 * `settings` is the defaults with every valid override laid over them,
	 * plus the fixed settings no admin can change (Index_Defaults::fixed()).
	 * `stale` is limited to keys that are stored and valid.
	 *
	 * @param Index $index Index.
	 * @return array{settings: array, overrides: array<string, string[]>, customised: string[], stale: string[], invalid: string[]}
	 * @throws \InvalidArgumentException For an unknown index type.
	 */
	public function state( Index $index ): array {
		$type     = $index->type();
		$defaults = Index_Defaults::for( $type );
		$stored   = $this->indexes()[ $type ] ?? null;
		$read     = Index_Overrides::effective( $type, $stored, Index_Defaults::fields( $type ), $defaults );

		return array(
			'settings'   => Index_Overrides::merge( $defaults, $read['overrides'] ) + Index_Defaults::fixed( $type ),
			'overrides'  => $read['overrides'],
			'customised' => Index_Overrides::customised( $defaults, $read['overrides'] ),
			'stale'      => Index_Overrides::stale( $defaults, $read['stored'] ),
			'invalid'    => $read['invalid'],
		);
	}

	/**
	 * The settings in effect: the defaults plus the saved overrides and the fixed settings.
	 *
	 * @param Index $index Index.
	 * @return array
	 * @throws \InvalidArgumentException For an unknown index type.
	 */
	public function settings( Index $index ): array {
		return $this->state( $index )['settings'];
	}

	/**
	 * Validate and save the settings sent for one index. Values equal to the
	 * defaults drop their stored override; keys that aren't sent keep theirs.
	 *
	 * @param Index $index Index.
	 * @param mixed $input Raw settings, key to list.
	 * @return array{values: array, errors: array<string, string>}
	 * @throws \InvalidArgumentException For an unknown index type.
	 */
	public function save( Index $index, mixed $input ): array {
		$type     = $index->type();
		$defaults = Index_Defaults::for( $type );
		$checked  = Index_Overrides::validate( $type, $input, Index_Defaults::fields( $type ), $defaults );
		if ( ! empty( $checked['errors'] ) ) {
			return $checked;
		}

		$indexes = $this->indexes();
		$current = is_array( $indexes[ $type ] ?? null ) ? $indexes[ $type ] : array();

		// Keys that weren't sent stay as they were; the rest are replaced by what was sent.
		// Only the editable, valid ones are carried over; an unchanged value keeps its base.
		$read = Index_Overrides::effective( $type, $current, Index_Defaults::fields( $type ), $defaults );
		$kept = array_diff_key( $read['stored'], array_flip( array_keys( $checked['values'] ) ) );
		$next = array_merge( $kept, Index_Overrides::to_store( $defaults, $checked['values'], $read['stored'] ) );

		if ( empty( $next ) ) {
			unset( $indexes[ $type ] );
		} else {
			$indexes[ $type ] = $next;
		}
		$this->write( $indexes );

		return $checked;
	}

	/**
	 * "Keep mine": acknowledge a moved default by re-stamping one stored
	 * setting's base with the current fingerprint. Does nothing if that key
	 * isn't stored.
	 *
	 * @param Index  $index Index.
	 * @param string $key   Setting key.
	 * @return void
	 * @throws \InvalidArgumentException For an unknown index type.
	 */
	public function keep( Index $index, string $key ): void {
		$type    = $index->type();
		$indexes = $this->indexes();
		if ( ! in_array( $key, Index_Defaults::EDITABLE, true ) || ! is_array( $indexes[ $type ][ $key ] ?? null ) ) {
			return;
		}

		$defaults                         = Index_Defaults::for( $type );
		$indexes[ $type ][ $key ]['base'] = Index_Overrides::fingerprint( $key, $defaults[ $key ] ?? array() );
		$this->write( $indexes );
	}

	/**
	 * Go back to the defaults for one setting, or for every setting of a type.
	 * A key that isn't editable does nothing.
	 *
	 * @param string      $type Index type.
	 * @param string|null $key  Setting key, or null for all of them.
	 * @return void
	 */
	public function reset( string $type, ?string $key = null ): void {
		$indexes = $this->indexes();

		if ( null === $key ) {
			unset( $indexes[ $type ] );
		} elseif ( in_array( $key, Index_Defaults::EDITABLE, true ) ) {
			if ( is_array( $indexes[ $type ] ?? null ) ) {
				unset( $indexes[ $type ][ $key ] );
			} else {
				unset( $indexes[ $type ] );
			}
			if ( empty( $indexes[ $type ] ) ) {
				unset( $indexes[ $type ] );
			}
		} else {
			return;
		}
		$this->write( $indexes );
	}

	/**
	 * The stored settings, keyed by type.
	 *
	 * @return array<string, mixed>
	 */
	private function indexes(): array {
		$option = get_option( self::OPTION );

		return ( is_array( $option ) && is_array( $option['indexes'] ?? null ) ) ? $option['indexes'] : array();
	}

	/**
	 * Store the settings, or delete the option when there are none.
	 *
	 * @param array<string, mixed> $indexes Settings by type.
	 * @return void
	 */
	private function write( array $indexes ): void {
		if ( empty( $indexes ) ) {
			delete_option( self::OPTION );
			return;
		}

		update_option(
			self::OPTION,
			array(
				'version' => self::VERSION,
				'indexes' => $indexes,
			),
			false
		);
	}
}
