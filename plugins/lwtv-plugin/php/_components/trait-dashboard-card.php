<?php
/**
 * Shared markup for the dashboard widgets' section cards.
 *
 * Site Pulse and the LezWatch.TV Tools (Data Health) widget both use it, so
 * the two read as a pair. Styles: scss/addons/_admin-dashboard.scss
 * (`lwtv-dash-*`). Render only; every tone comes from a pure build/ class.
 *
 * @package LWTV
 */

namespace LWTV\_Components;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait Dashboard_Card {

	/**
	 * Open a section card: icon, title and a status pill with text.
	 *
	 * @param string $id    Heading id, unique on the Dashboard.
	 * @param string $icon  Dashicon name, without the `dashicons-` prefix.
	 * @param string $title Section title.
	 * @param string $tone  good, warn, bad or neutral.
	 * @param string $pill  Pill text.
	 */
	private function open_card( string $id, string $icon, string $title, string $tone, string $pill ): void {
		echo '<section class="lwtv-dash-card lwtv-dash-card--' . esc_attr( $tone ) . '" aria-labelledby="' . esc_attr( $id ) . '">';
		echo '<header class="lwtv-dash-card__head">';
		echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
		echo '<h3 class="lwtv-dash-card__title" id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h3>';
		echo '<span class="lwtv-dash-pill lwtv-dash-pill--' . esc_attr( $tone ) . '">' . esc_html( $pill ) . '</span>';
		echo '</header><div class="lwtv-dash-card__body">';
	}

	/**
	 * Close a section card.
	 */
	private function close_card(): void {
		echo '</div></section>';
	}

	/**
	 * One chip.
	 *
	 * @param string $tone good, warn, bad or neutral.
	 * @param string $text Chip text.
	 * @param string $icon Optional dashicon name, decorative (the text says it all).
	 */
	private function render_chip( string $tone, string $text, string $icon = '' ): void {
		echo '<span class="lwtv-dash-chip lwtv-dash-chip--' . esc_attr( $tone ) . '">';
		if ( '' !== $icon ) {
			echo '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
		}
		echo esc_html( $text ) . '</span>';
	}
}
