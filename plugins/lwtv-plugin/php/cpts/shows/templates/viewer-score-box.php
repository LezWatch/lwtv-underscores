<?php
/**
 * Template: the Viewer Score box on the show edit screen.
 *
 * Markup and escaping only. Viewer_Score_Box::render() builds $rows with
 * Viewer_Score::editor_rows().
 *
 * @package LWTV
 *
 * @var array<int, array{label: string, value: string}> $rows
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<table class="widefat striped lwtv-viewer-score-box">
	<tbody>
		<?php foreach ( $rows as $row ) : ?>
			<tr>
				<th scope="row"><?php echo esc_html( $row['label'] ); ?></th>
				<td><?php echo esc_html( $row['value'] ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
<p class="description">
	<?php esc_html_e( 'Updated by the Sunday pull. Only editors see this.', 'lwtv-underscores' ); ?>
</p>
