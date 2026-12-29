<?php
/**
 * Template: Trope Categories (LezWatch.TV menu).
 *
 * Markup and escaping only. Trope_Categories_Page::render() builds $view.
 *
 * @package LWTV
 *
 * @var array<string, mixed> $view
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap lwtv-trope-categories">
	<h1><?php esc_html_e( 'Trope Categories', 'lwtv-underscores' ); ?></h1>

	<p><?php esc_html_e( "Each trope's category decides how it counts toward a show's trope score and how the app weighs it. Categories are changed on the trope's own screen, by administrators only; changing one rescores every show with that trope.", 'lwtv-underscores' ); ?></p>

	<p><?php echo esc_html( (string) $view['summary'] ); ?></p>

	<ul class="subsubsub">
		<?php foreach ( (array) $view['filters'] as $i => $filter ) : ?>
			<li>
				<?php echo $i > 0 ? ' | ' : ''; ?>
				<a href="<?php echo esc_url( $filter['url'] ); ?>"<?php echo $filter['current'] ? ' class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $filter['label'] ); ?></a>
			</li>
		<?php endforeach; ?>
	</ul>

	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Trope', 'lwtv-underscores' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Category', 'lwtv-underscores' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Shows', 'lwtv-underscores' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Source', 'lwtv-underscores' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'lwtv-underscores' ); ?></span></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $view['rows'] ) ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No tropes in this category.', 'lwtv-underscores' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( (array) $view['rows'] as $row ) : ?>
				<tr>
					<td>
						<strong><?php echo esc_html( $row['name'] ); ?></strong><br>
						<code><?php echo esc_html( $row['slug'] ); ?></code>
						<?php if ( '' !== $row['own_rule'] ) : ?>
							<br><span class="description"><?php echo esc_html( $row['own_rule'] ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<?php echo esc_html( $row['category'] ); ?>
						<?php if ( $row['gap'] ) : ?>
							<span class="lwtv-tools-pill lwtv-trope-gap"><?php esc_html_e( 'Needs a category', 'lwtv-underscores' ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $row['shows'] ); ?></td>
					<td><?php echo esc_html( $row['source'] ); ?></td>
					<td>
						<?php if ( $row['edit_url'] ) : ?>
							<a href="<?php echo esc_url( $row['edit_url'] ); ?>">
								<?php echo esc_html( $view['link_label'] ); ?>
								<span class="screen-reader-text"><?php echo esc_html( $row['name'] ); ?></span>
							</a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
