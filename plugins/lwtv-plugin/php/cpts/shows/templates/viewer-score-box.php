<?php
/**
 * Template: the Viewer Score box on the show edit screen.
 *
 * Markup and escaping only. Viewer_Score_Box::render() builds the data.
 *
 * @package LWTV
 *
 * @var array<int, array{label: string, value: string}> $rows
 * @var array|null $held         Viewer_Score_Box::held().
 * @var bool       $can_manage   Whether the user may set thresholds and the switch.
 * @var array      $limits       The show's own delta and votes, and the defaults.
 * @var bool       $split_public Whether the controversial flag is public.
 * @var string[]   $history      The newest log lines.
 * @var string     $nonce_field  Nonce field name.
 * @var string     $nonce_action Nonce action.
 * @var array|null $result       The last approval's notice type and message.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

wp_nonce_field( $nonce_action, $nonce_field );
?>
<?php if ( $result ) : ?>
	<div class="notice notice-<?php echo esc_attr( 'error' === $result[0] ? 'error' : 'success' ); ?> inline">
		<p><?php echo esc_html( $result[1] ); ?></p>
	</div>
<?php endif; ?>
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

<?php if ( $held ) : ?>
	<div class="notice notice-warning inline">
		<p>
			<strong><?php esc_html_e( 'Held for review:', 'lwtv-underscores' ); ?></strong>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: held score, e.g. "Meh (3.1 / 5) · 22 ratings"; 2: date of the pull. */
					__( '%1$s, from the pull on %2$s.', 'lwtv-underscores' ),
					$held['text'],
					$held['when']
				)
			);
			?>
			<?php if ( '' !== $held['was'] ) : ?>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: the published score. */
						__( 'The page still shows %s.', 'lwtv-underscores' ),
						$held['was']
					)
				);
				?>
			<?php endif; ?>
		</p>
		<p>
			<label>
				<input type="checkbox" name="lwtv_viewer_approve" value="1" />
				<?php esc_html_e( 'Approve this score', 'lwtv-underscores' ); ?>
			</label>
			<br /><span class="description"><?php esc_html_e( 'It\'s approved when you update the show. Reload the page afterwards to see the result here.', 'lwtv-underscores' ); ?></span>
			<input type="hidden" name="lwtv_viewer_held_pull" value="<?php echo esc_attr( (string) $held['pull'] ); ?>" />
			<input type="hidden" name="lwtv_viewer_held_score" value="<?php echo esc_attr( $held['score'] ); ?>" />
		</p>
	</div>
<?php endif; ?>

<?php if ( $can_manage ) : ?>
	<p>
		<label for="lwtv_viewer_hold_delta"><?php esc_html_e( 'Hold if it moves by more than', 'lwtv-underscores' ); ?></label><br />
		<input type="number" id="lwtv_viewer_hold_delta" name="lwtv_viewer_hold_delta" class="small-text" step="0.1" min="0.1" max="4" value="<?php echo esc_attr( (string) $limits['delta'] ); ?>" placeholder="<?php echo esc_attr( (string) $limits['default_delta'] ); ?>" />
	</p>
	<p>
		<label for="lwtv_viewer_hold_votes"><?php esc_html_e( 'Hold if fewer ratings than', 'lwtv-underscores' ); ?></label><br />
		<input type="number" id="lwtv_viewer_hold_votes" name="lwtv_viewer_hold_votes" class="small-text" step="1" min="0" value="<?php echo esc_attr( (string) $limits['votes'] ); ?>" placeholder="<?php echo esc_attr( (string) $limits['default_votes'] ); ?>" />
	</p>
	<p class="description"><?php esc_html_e( 'Leave blank to use the PWA Settings defaults. 0 ratings means never hold this show.', 'lwtv-underscores' ); ?></p>
	<p>
		<label>
			<input type="checkbox" name="lwtv_viewer_split_public" value="1" <?php checked( $split_public ); ?> />
			<?php esc_html_e( 'Show "Viewers are split on this show" publicly when it\'s controversial', 'lwtv-underscores' ); ?>
		</label>
	</p>
<?php endif; ?>

<?php if ( ! empty( $history ) ) : ?>
	<p><strong><?php esc_html_e( 'History', 'lwtv-underscores' ); ?></strong></p>
	<ul class="ul-disc">
		<?php foreach ( $history as $line ) : ?>
			<li><?php echo esc_html( $line ); ?></li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>

<p class="description">
	<?php esc_html_e( 'Updated by the Sunday pull. Only editors see this.', 'lwtv-underscores' ); ?>
</p>
