<?php
/**
 * Search results page (Meilisearch): stations the term names (issue #847).
 *
 * "Shows on BBC One", with the show count and a statistics link, above the
 * tabs. The modal draws the same markup in inc/js/meili-search.js. Added to
 * the results, never instead of them.
 *
 * @package LWTV Underscores
 *
 * @var array $args stations: rows of {name, slug, count, url, stats}.
 */

$lwtv_meili_stations = (array) ( $args['stations'] ?? array() );
if ( array() === $lwtv_meili_stations ) {
	return;
}
?>
<section class="lwtv-meili-stations" aria-label="<?php esc_attr_e( 'Networks and streaming services', 'lwtv-underscores' ); ?>">
	<ul>
		<?php foreach ( $lwtv_meili_stations as $lwtv_meili_station ) : ?>
			<li class="lwtv-meili-station">
				<a class="lwtv-meili-station-link" href="<?php echo esc_url( $lwtv_meili_station['url'] ); ?>">
					<span class="lwtv-meili-icon"><?php echo lwtv_plugin()->get_symbolicon( svg: 'satellite-signal.svg', icon: 'svg-satellite-signal', max_size: '20px' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<?php
					/* translators: %s: a network or streaming service, e.g. "BBC One". */
					echo esc_html( sprintf( __( 'Shows on %s', 'lwtv-underscores' ), $lwtv_meili_station['name'] ) );
					?>
				</a>
				<span class="lwtv-meili-station-detail">
					<?php
					/* translators: %s: number of shows. */
					echo esc_html( sprintf( _n( '%s show', '%s shows', (int) $lwtv_meili_station['count'], 'lwtv-underscores' ), number_format_i18n( (int) $lwtv_meili_station['count'] ) ) );
					?>
					<span aria-hidden="true"> · </span>
					<?php /* translators: %s: a network or streaming service, e.g. "BBC One". */ ?>
					<a href="<?php echo esc_url( $lwtv_meili_station['stats'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Statistics for %s', 'lwtv-underscores' ), $lwtv_meili_station['name'] ) ); ?>"><?php esc_html_e( 'Statistics', 'lwtv-underscores' ); ?></a>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
