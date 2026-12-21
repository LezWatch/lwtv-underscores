<?php
/**
 * Template: Viewer Scores (PWA Management).
 *
 * Markup and escaping only. Viewer_Scores_Page::render() builds the rows.
 *
 * @package LWTV
 *
 * @var array  $held       Shows with a held score.
 * @var array  $own        Shows with their own thresholds (administrators only).
 * @var bool   $can_manage Whether the user may set thresholds.
 * @var array  $defaults   The PWA Settings delta and votes.
 * @var string $notice     approved, saved, stale, forbidden or ''.
 */

use LWTV\Admin_Menu\Viewer_Scores_Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$notices = array(
	'approved'  => array( 'success', __( 'Approved. The viewer score is published.', 'lwtv-underscores' ) ),
	'saved'     => array( 'success', __( 'Saved.', 'lwtv-underscores' ) ),
	'stale'     => array( 'error', __( 'That score changed since you loaded this page.', 'lwtv-underscores' ) ),
	'forbidden' => array( 'error', __( 'You are not allowed to change this.', 'lwtv-underscores' ) ),
);

$limits_form = static function ( array $row ) use ( $defaults ) {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( Viewer_Scores_Page::ACTION_LIMITS ); ?>" />
		<input type="hidden" name="show_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
		<?php wp_nonce_field( $row['limits'] ); ?>
		<label class="screen-reader-text" for="lwtv-delta-<?php echo esc_attr( (string) $row['id'] ); ?>"><?php esc_html_e( 'Hold if it moves by more than', 'lwtv-underscores' ); ?></label>
		<input type="number" id="lwtv-delta-<?php echo esc_attr( (string) $row['id'] ); ?>" name="hold_delta" class="small-text" step="0.1" min="0.1" max="4" value="<?php echo esc_attr( (string) $row['delta'] ); ?>" placeholder="<?php echo esc_attr( (string) $defaults['delta'] ); ?>" />
		<label class="screen-reader-text" for="lwtv-votes-<?php echo esc_attr( (string) $row['id'] ); ?>"><?php esc_html_e( 'Hold if fewer ratings than', 'lwtv-underscores' ); ?></label>
		<input type="number" id="lwtv-votes-<?php echo esc_attr( (string) $row['id'] ); ?>" name="hold_votes" class="small-text" step="1" min="0" value="<?php echo esc_attr( (string) $row['votes'] ); ?>" placeholder="<?php echo esc_attr( (string) $defaults['votes'] ); ?>" />
		<?php submit_button( __( 'Save', 'lwtv-underscores' ), 'small', 'submit', false ); ?>
	</form>
	<?php
};
?>
<div class="wrap lwtv-viewer-scores">
	<h1><?php esc_html_e( 'Viewer Scores', 'lwtv-underscores' ); ?></h1>

	<?php if ( '' !== $notice ) : ?>
		<?php wp_admin_notice( $notices[ $notice ][1], array( 'type' => $notices[ $notice ][0] ) ); ?>
	<?php endif; ?>

	<p><?php esc_html_e( 'The Sunday pull holds a new viewer score for review when it moves a lot on a show with few ratings. The page keeps the published score until someone approves the new one, or until a later pull is close to it again.', 'lwtv-underscores' ); ?></p>

	<h2><?php esc_html_e( 'Held scores', 'lwtv-underscores' ); ?></h2>

	<?php if ( empty( $held ) ) : ?>
		<p><?php esc_html_e( 'No scores are held.', 'lwtv-underscores' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Show', 'lwtv-underscores' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Published', 'lwtv-underscores' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Held', 'lwtv-underscores' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Low / High', 'lwtv-underscores' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Pull', 'lwtv-underscores' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Approve', 'lwtv-underscores' ); ?></th>
					<?php if ( $can_manage ) : ?>
						<th scope="col"><?php esc_html_e( 'Thresholds (amount, ratings)', 'lwtv-underscores' ); ?></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $held as $row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( $row['edit'] ); ?>"><?php echo esc_html( $row['title'] ); ?></a></td>
						<td><?php echo esc_html( $row['published'] ); ?></td>
						<td><?php echo esc_html( $row['held']['text'] ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['low'] ) . ' / ' . number_format_i18n( $row['high'] ) ); ?></td>
						<td><?php echo esc_html( $row['held']['when'] ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="<?php echo esc_attr( Viewer_Scores_Page::ACTION_APPROVE ); ?>" />
								<input type="hidden" name="show_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
								<input type="hidden" name="pull" value="<?php echo esc_attr( (string) $row['held']['pull'] ); ?>" />
								<input type="hidden" name="score" value="<?php echo esc_attr( $row['held']['score'] ); ?>" />
								<?php wp_nonce_field( $row['approve'] ); ?>
								<?php submit_button( __( 'Approve', 'lwtv-underscores' ), 'primary small', 'submit', false ); ?>
							</form>
						</td>
						<?php if ( $can_manage ) : ?>
							<td><?php $limits_form( $row ); ?></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<?php if ( $can_manage ) : ?>
		<h2><?php esc_html_e( 'Shows with their own thresholds', 'lwtv-underscores' ); ?></h2>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: default hold amount; 2: default vote limit. */
					__( 'Every other show uses the PWA Settings defaults: hold if it moves by more than %1$s on fewer than %2$s ratings. Leave a field blank to go back to the default; 0 ratings never holds.', 'lwtv-underscores' ),
					number_format_i18n( (float) $defaults['delta'], 1 ),
					number_format_i18n( (int) $defaults['votes'] )
				)
			);
			?>
		</p>

		<?php if ( empty( $own ) ) : ?>
			<p><?php esc_html_e( 'No show has its own thresholds. Set them on a show\'s edit screen.', 'lwtv-underscores' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Show', 'lwtv-underscores' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Published', 'lwtv-underscores' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Thresholds (amount, ratings)', 'lwtv-underscores' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $own as $row ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( $row['edit'] ); ?>"><?php echo esc_html( $row['title'] ); ?></a></td>
							<td><?php echo esc_html( $row['published'] ); ?></td>
							<td><?php $limits_form( $row ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	<?php endif; ?>
</div>
