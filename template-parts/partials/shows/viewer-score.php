<?php
/**
 * Template part for a show's viewer score
 *
 * The viewers' own score from the app, shown under the score discs and never
 * blended into the LWTV score. It reads the meta the weekly pull writes: no
 * request to the PWA. Never stars, hearts or faces: stars are the Gold, Silver
 * and Bronze tiers, and hearts mean Shows We Love.
 *
 * @package LezWatch.TV
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$show_id = $args['show_id'] ?? null;
if ( ! $show_id ) {
	return;
}

/**
 * Filters whether the show page displays the viewer score. The plugin's
 * PWA Settings page (Display Viewer Scores) switches it off.
 *
 * @param bool $show    True to show it.
 * @param int  $show_id The show.
 */
if ( ! apply_filters( 'lwtv_show_viewer_score', true, $show_id ) ) {
	return;
}

$viewer = lwtv_plugin()->get_viewer_score( $show_id );
$line   = ( $viewer['summary'] ) ? $viewer['summary']['text'] : __( 'Not enough ratings yet', 'lwtv-underscores' );
?>

<a class="lwtv-viewer-score" href="<?php echo esc_url( $viewer['url'] ); ?>">
	<svg class="lwtv-viewer-score__icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
		<path d="M6 10a2.5 2.5 0 0 1 2-4 3 3 0 0 1 4-2 3 3 0 0 1 4 2 2.5 2.5 0 0 1 2 4" />
		<path d="M5 10h14l-1.5 10h-11z" />
		<path d="M9.5 10l.5 10M14.5 10l-.5 10" />
	</svg>
	<span class="lwtv-viewer-score__label"><?php esc_html_e( 'Viewer score', 'lwtv-underscores' ); ?></span>
	<span class="lwtv-viewer-score__value"><?php echo esc_html( $line ); ?></span>
	<?php if ( ! empty( $viewer['split'] ) ) : ?>
		<span class="lwtv-viewer-score__split"><?php esc_html_e( 'Viewers are split on this show.', 'lwtv-underscores' ); ?></span>
	<?php endif; ?>
</a>
