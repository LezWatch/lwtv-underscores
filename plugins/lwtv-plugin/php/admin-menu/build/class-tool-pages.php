<?php
/**
 * Which admin page each validation check lives on.
 *
 * Every check is one entry in Admin_Menu\Validation::TOOL_TABS. Most are on
 * Data Validation (editors); an entry with a `page` key is on that page
 * instead, as the watch checks are on the admin-only Watch Data Check page.
 * Both pages render through the same Validation code, filtered by this class.
 *
 * Pure. See docs/architecture/validation-screen.md#pages.
 *
 * @package LWTV
 */

namespace LWTV\Admin_Menu\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tool_Pages {

	/**
	 * The page an entry with no `page` key lives on: Data Validation.
	 */
	const DEFAULT_PAGE = 'lwtv_data_check';

	/**
	 * The page slug one TOOL_TABS entry lives on.
	 *
	 * @param  array<string, mixed> $entry One TOOL_TABS entry.
	 * @return string
	 */
	public static function page_of( array $entry ): string {
		$page = $entry['page'] ?? '';

		return ( is_string( $page ) && '' !== $page ) ? $page : self::DEFAULT_PAGE;
	}

	/**
	 * The entries that live on one page, in registry order.
	 *
	 * @template T of array<string, mixed>
	 * @param  array<string, T> $tabs TOOL_TABS.
	 * @param  string           $page Page slug.
	 * @return array<string, T>
	 */
	public static function for_page( array $tabs, string $page ): array {
		return array_filter(
			$tabs,
			static fn ( array $entry ): bool => self::page_of( $entry ) === $page
		);
	}

	/**
	 * Where a `tab` query value now lives, when that isn't the page asked for.
	 *
	 * For old bookmarks: `page=lwtv_data_check&tab=tab_watch_providers` names a
	 * check that moved, so this returns its page. Returns '' when the tab is on
	 * $page already, is not a check (`intro`, a typo), or lacks the `tab_` prefix.
	 *
	 * @param  array<string, array<string, mixed>> $tabs       TOOL_TABS.
	 * @param  string                              $active_tab The raw `tab` query value.
	 * @param  string                              $page       The page that was requested.
	 * @return string Page slug, or ''.
	 */
	public static function moved_to( array $tabs, string $active_tab, string $page ): string {
		if ( ! str_starts_with( $active_tab, 'tab_' ) ) {
			return '';
		}

		$entry = $tabs[ substr( $active_tab, 4 ) ] ?? null;

		if ( ! is_array( $entry ) ) {
			return '';
		}

		$target = self::page_of( $entry );

		return ( $target !== $page ) ? $target : '';
	}
}
