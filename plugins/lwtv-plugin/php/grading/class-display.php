<?php
/**
 * Display Content
 */

namespace LWTV\Grading;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Display {

	/**
	 * Make the display
	 *
	 * @param  array $scores
	 * @return void
	 */
	public function make( $scores ) {
		// Early Check.
		if ( ! is_array( $scores ) ) {
			return;
		}

		echo '<center>';
		foreach ( $scores as $score ) {
			if ( 0 === (int) $score['score'] && 'LezWatchTV' !== $score['name'] ) {
				continue;
			}

			if ( null !== $score['score'] && 'TBD' !== strtoupper( $score['score'] ) ) {
				// Each source picks the foreground that passes AA on its own
				// background: 'light' (white) or 'dark' (black, the default).
				$fg = ( isset( $score['fg'] ) && 'light' === $score['fg'] ) ? 'light' : 'dark';
				?>
				<a href="<?php echo esc_url( $score['url'] ); ?>" target="new">
				<button
					aria-label="The <?php echo esc_html( $score['name'] ); ?> score is <?php echo esc_html( $score['score'] ); ?> out of 100"
					type="button"
					class="btn d-inline-block lwtv-score-btn lwtv-score-btn--<?php echo esc_attr( $fg ); ?>" style="background-color: <?php echo esc_html( $score['bg'] ); ?>; min-width: 100px;margin-bottom:3px;">
					<center>
						<img
							alt="Powered By <?php echo esc_html( $score['name'] ); ?>"
							src="<?php echo esc_url( $score['image'] ); ?>"
							height="36px"
							width="36px"
							style="padding-bottom: 4px;"
						/>
					</center>
					<svg
						viewBox="0 0 36 36"
						aria-hidden="true"
					>
						<path
							d="M18 2.0845
							a 15.9155 15.9155 0 0 1 0 31.831
							a 15.9155 15.9155 0 0 1 0 -31.831"
							fill="#f3f3f3"
							stroke-alignment="inner"
							stroke="rgb( <?php echo esc_html( $score['color'] ); ?> )"
							stroke-width="2.8"
							stroke-dasharray="<?php echo esc_html( $score['score'] ); ?>, 100"
						/>
						<?php
						$x_size = ( isset( $score['alt_s'] ) ) ? '7' : '9';

						// If 100, move the percentage to the left.
						if ( 100 === (int) $score['score'] ) {
							$x_size = '4';
						}

						// If single digit, move the percentage to the right.
						if ( 9 >= (int) $score['score'] ) {
							$x_size = '14';
						}
						?>
						<text x="<?php echo (int) $x_size; ?>" y="23" class="percentage">
							<?php
							echo esc_html( isset( $score['alt_s'] ) ? $score['alt_s'] : $score['score'] );
							?>
						</text>
					</svg>
				</button>
				</a>
				<?php
			}
		}
		echo '</center>';
	}
}
