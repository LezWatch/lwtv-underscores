<?php
/**
 * Search results page (Meilisearch): terms the search names (issues #847, #862, #863).
 *
 * "Shows on BBC One", "Bury Your Queers shows" or "Non-Binary characters", with the count and a
 * statistics link, above the tabs. The modal and the sidebar draw the same
 * markup in inc/js/meili-search.js. Added to the results, never instead of
 * them.
 *
 * @package LWTV Underscores
 *
 * @var array $args terms: Term_Match::find() rows of {taxonomy, tab, icon, label, name, slug, count, url, stats}.
 */

$lwtv_meili_terms = (array) ( $args['terms'] ?? array() );
if ( array() === $lwtv_meili_terms ) {
	return;
}

// Row icons, as the modal's (template-parts/header/searchbox-meili.php).
$lwtv_meili_term_icons = array(
	'station'      => array( 'satellite-signal.svg', 'svg-satellite-signal' ),
	'stats'        => array( 'chart-bar.svg', 'svg-chart-bar' ),
	'year'         => array( 'calendar-15.svg', 'svg-calendar-alt' ),
	'trope'        => array( 'octopus.svg', 'svg-octopus' ),
	'genre'        => array( 'blocks.svg', 'svg-blocks' ),
	'format'       => array( 'film-strip.svg', 'svg-film-strip' ),
	'cliche'       => array( 'bell.svg', 'svg-bell' ),
	'intersection' => array( 'flag-wave.svg', 'svg-flag-wave' ),
	'trigger'      => array( 'warning.svg', 'svg-warning' ),
	'shows'        => array( 'tv.svg', 'svg-tv' ),
	'characters'   => array( 'rubber-stamp.svg', 'svg-user' ),
	'actors'       => array( 'award-academy.svg', 'svg-user-tie' ),
);
?>
<section class="lwtv-meili-terms" aria-label="<?php esc_attr_e( 'Matching topics', 'lwtv-underscores' ); ?>">
	<ul>
		<?php
		foreach ( $lwtv_meili_terms as $lwtv_meili_term ) :
			$lwtv_meili_term_count = (int) $lwtv_meili_term['count'];
			$lwtv_meili_term_icon  = $lwtv_meili_term_icons[ $lwtv_meili_term['icon'] ?? '' ] ?? $lwtv_meili_term_icons['station'];
			switch ( $lwtv_meili_term['tab'] ?? '' ) {
				case 'characters':
					/* translators: %s: number of characters. */
					$lwtv_meili_term_detail = _n( '%s character', '%s characters', $lwtv_meili_term_count, 'lwtv-underscores' );
					break;
				case 'actors':
					/* translators: %s: number of actors. */
					$lwtv_meili_term_detail = _n( '%s actor', '%s actors', $lwtv_meili_term_count, 'lwtv-underscores' );
					break;
				default:
					/* translators: %s: number of shows. */
					$lwtv_meili_term_detail = _n( '%s show', '%s shows', $lwtv_meili_term_count, 'lwtv-underscores' );
			}
			?>
			<li class="lwtv-meili-term">
				<a class="lwtv-meili-term-link" href="<?php echo esc_url( $lwtv_meili_term['url'] ); ?>">
					<span class="lwtv-meili-icon" aria-hidden="true"><?php echo lwtv_plugin()->get_symbolicon( svg: $lwtv_meili_term_icon[0], icon: $lwtv_meili_term_icon[1], max_size: '20px' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<?php echo esc_html( $lwtv_meili_term['label'] ); ?>
				</a>
				<?php // A fixed link (#863) has no count and no statistics link, so no detail. ?>
				<?php if ( $lwtv_meili_term_count > 0 || ! empty( $lwtv_meili_term['stats'] ) ) : ?>
				<span class="lwtv-meili-term-detail">
					<?php if ( $lwtv_meili_term_count > 0 ) : ?>
						<?php echo esc_html( sprintf( $lwtv_meili_term_detail, number_format_i18n( $lwtv_meili_term_count ) ) ); ?>
					<?php endif; ?>
					<?php if ( ! empty( $lwtv_meili_term['stats'] ) ) : ?>
						<span aria-hidden="true"> · </span>
						<?php /* translators: %s: a search result for a topic, e.g. "Shows on BBC One" or "Non-Binary characters". */ ?>
						<a href="<?php echo esc_url( $lwtv_meili_term['stats'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Statistics for %s', 'lwtv-underscores' ), $lwtv_meili_term['label'] ) ); ?>"><?php esc_html_e( 'Statistics', 'lwtv-underscores' ); ?></a>
					<?php endif; ?>
				</span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
