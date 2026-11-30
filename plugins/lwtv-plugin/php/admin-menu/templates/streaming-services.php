<?php
/**
 * Template: Streaming Services (PWA Management).
 *
 * Markup and escaping only. Streaming_Services::render() builds $view.
 *
 * @package LWTV
 *
 * @var array<string, mixed> $view
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap lwtv-streaming-services">
	<h1><?php esc_html_e( 'Streaming Services', 'lwtv-underscores' ); ?></h1>

	<?php if ( ! empty( $view['error'] ) ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( "The app's availability data couldn't be read.", 'lwtv-underscores' ); ?></p></div>
	<?php else : ?>
		<p><?php echo esc_html( (string) $view['summary'] ); ?></p>

		<?php if ( '' !== $view['stale'] ) : ?>
			<div class="notice notice-warning inline"><p><?php echo esc_html( (string) $view['stale'] ); ?></p></div>
		<?php endif; ?>

		<p><?php esc_html_e( 'What the companion app shows for where to watch. To fix a grouping, list the TMDB provider IDs on the Ways to Watch term for that service.', 'lwtv-underscores' ); ?></p>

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
					<th scope="col"><?php esc_html_e( 'Service', 'lwtv-underscores' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Providers (how grouped)', 'lwtv-underscores' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Shows', 'lwtv-underscores' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Regions', 'lwtv-underscores' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Ways to Watch term', 'lwtv-underscores' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $view['rows'] ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Nothing to show.', 'lwtv-underscores' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( (array) $view['rows'] as $row ) : ?>
					<tr>
						<td>
							<strong><?php echo esc_html( $row['name'] ); ?></strong><br>
							<code><?php echo esc_html( $row['slug'] ); ?></code>
							<?php foreach ( $row['flags'] as $flag ) : ?>
								<span class="lwtv-tools-pill lwtv-service-flag lwtv-service-flag--<?php echo esc_attr( $flag['key'] ); ?>"><?php echo esc_html( $flag['label'] ); ?></span>
							<?php endforeach; ?>
						</td>
						<td>
							<?php foreach ( $row['providers'] as $provider ) : ?>
								<?php echo esc_html( $provider ); ?><br>
							<?php endforeach; ?>
						</td>
						<td><?php echo esc_html( $row['shows'] ); ?></td>
						<td><?php echo esc_html( $row['regions'] ); ?></td>
						<td>
							<?php if ( null !== $row['term_url'] ) : ?>
								<a href="<?php echo esc_url( $row['term_url'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a>
							<?php else : ?>
								<?php esc_html_e( 'none', 'lwtv-underscores' ); ?> ·
								<a href="<?php echo esc_url( $row['find_url'] ); ?>"><?php esc_html_e( 'find', 'lwtv-underscores' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
