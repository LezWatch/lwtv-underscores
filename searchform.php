<?php
/**
 * The template for displaying search forms in LWTV Underscores
 *
 * @package LWTV Underscores
 */

/*
 * With the Meilisearch results page on, scope pills pick the tab the page
 * opens on: plain radios named `type` inside the form, so no JS is needed.
 * None picked means the page opens on the strongest match.
 */
$lwtv_meili_scope = lwtv_plugin()->meili_modal_enabled();
$lwtv_meili_types = array(
	'shows'      => __( 'TV Shows', 'lwtv-underscores' ),
	'characters' => __( 'Characters', 'lwtv-underscores' ),
	'actors'     => __( 'Actors', 'lwtv-underscores' ),
);
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which pill to show as picked.
$lwtv_meili_current = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';

// The as-you-type list under the box (inc/js/meili-search.js) needs ids unique per form.
$GLOBALS['lwtv_meili_inline_n'] = ( $GLOBALS['lwtv_meili_inline_n'] ?? 0 ) + 1;
$lwtv_meili_inline_id           = 'lwtv-meili-inline-' . $GLOBALS['lwtv_meili_inline_n'];
$lwtv_meili_inline_attrs        = $lwtv_meili_scope
	? sprintf( ' autocomplete="off" data-lwtv-meili-inline aria-controls="%1$s" aria-describedby="%1$s-status"', esc_attr( $lwtv_meili_inline_id ) )
	: '';
?>

<div class="card card-search">
	<div class="card-header">
		<h4><?php echo lwtv_plugin()->get_symbolicon( svg: 'search.svg', icon: 'svg-search' ); // phpcs:ignore WordPress.Security.EscapeOutput ?> Search the Database</h4>
	</div>
	<div class="card-body">

		<form role="search" class="search-form" action="<?php echo esc_url( home_url( '/' ) ); ?>" method="get">
			<?php if ( $lwtv_meili_scope ) : ?>
			<div class="lwtv-search-scope" role="group" aria-label="<?php esc_attr_e( 'Search in', 'lwtv-underscores' ); ?>">
				<?php foreach ( $lwtv_meili_types as $lwtv_meili_type => $lwtv_meili_label ) : ?>
				<label class="lwtv-search-scope__option">
					<input type="radio" name="type" value="<?php echo esc_attr( $lwtv_meili_type ); ?>" <?php checked( $lwtv_meili_type, $lwtv_meili_current ); ?>>
					<span><?php echo esc_html( $lwtv_meili_label ); ?></span>
				</label>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>
			<div class="input-group input-group-sm">
				<input type="text" name="s" id="sidebar-search" class="form-control" aria-label="Search for..." value="<?php the_search_query(); ?>" title="<?php echo esc_html_x( 'Search for:', 'label', 'lwtv-underscores' ); ?>"<?php echo $lwtv_meili_inline_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above with esc_attr(). ?>>
				<button class="btn btn-solid theme-primary btn-sm" type="submit">Go</button>
			</div>
		</form>
		<?php if ( $lwtv_meili_scope ) : ?>
		<div class="lwtv-meili-inline" id="<?php echo esc_attr( $lwtv_meili_inline_id ); ?>" hidden></div>
		<div class="screen-reader-text" id="<?php echo esc_attr( $lwtv_meili_inline_id . '-status' ); ?>" role="status" aria-live="polite"></div>
		<?php endif; ?>

	</div><!-- .card-body -->
</div><!-- .card -->

