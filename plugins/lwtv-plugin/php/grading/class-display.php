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

		echo '<div class="lwtv-scores">';
		foreach ( $scores as $score ) {
			if ( 0 === (int) $score['score'] && 'LezWatchTV' !== $score['name'] ) {
				continue;
			}

			if ( null !== $score['score'] && 'TBD' !== strtoupper( $score['score'] ) ) {
				// Each source picks the foreground that passes AA on its own
				// background: 'light' (white) or 'dark' (black, the default).
				$fg = ( isset( $score['fg'] ) && 'light' === $score['fg'] ) ? 'light' : 'dark';

				// What the disc shows; the hidden text below says the same.
				$shown = isset( $score['alt_s'] ) ? $score['alt_s'] : $score['score'];

				// One link per score. Its accessible name comes from its content:
				// the logo's alt (the source name, as the logo reads) and the
				// hidden text, so it starts with what is on screen (WCAG 2.5.3).
				?>
				<a
					href="<?php echo esc_url( $score['url'] ); ?>"
					class="btn lwtv-score-btn lwtv-score-btn--<?php echo esc_attr( $fg ); ?>"
					style="background-color: <?php echo esc_attr( $score['bg'] ); ?>;"
					target="_blank"
					rel="noopener"
				>
					<img
						class="lwtv-score-btn__logo"
						alt="<?php echo esc_attr( $score['name'] ); ?>"
						src="<?php echo esc_url( $score['image'] ); ?>"
						height="36"
						width="36"
					/>
					<svg
						viewBox="0 0 36 36"
						aria-hidden="true"
						focusable="false"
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
							<?php echo esc_html( $shown ); ?>
						</text>
					</svg>
					<span class="screen-reader-text">
						<?php
						printf(
							/* translators: %s: the score, out of 100. */
							esc_html__( 'score: %s out of 100, opens in a new tab', 'lwtv-underscores' ),
							esc_html( $shown )
						);
						?>
					</span>
				</a>
				<?php
			}
		}
		echo '</div>';
	}
}
