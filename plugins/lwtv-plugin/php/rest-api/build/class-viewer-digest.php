<?php
/**
 * Name: Viewer Digest
 * Description: The text of the Slack message sent to editors after the
 * Sunday viewer score pull.
 *
 * Pure: digest items in, Slack mrkdwn out. It lists only shows newly held by
 * the guard or newly flagged controversial, and is '' when there are none, so
 * nothing is sent. Schedulers\Viewer_Score_Task builds the items and posts the
 * text. See docs/superpowers/specs/2026-12-21-viewer-score-review-design.md.
 *
 * @package LWTV
 */

namespace LWTV\Rest_API\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Grading\Viewer_Score;

class Viewer_Digest {

	/**
	 * Escape text for Slack: only &, < and > are special.
	 *
	 * @param string $text Plain text.
	 *
	 * @return string
	 */
	public static function escape( string $text ): string {
		return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text );
	}

	/**
	 * The message, or '' when there's nothing to report.
	 *
	 * @param array  $items    Each: title, url, votes, low, high, held (null or score and was_score), controversial.
	 * @param string $list_url The Viewer Scores admin page.
	 *
	 * @return string
	 */
	public static function text( array $items, string $list_url ): string {
		if ( empty( $items ) ) {
			return '';
		}

		$lines = array(
			'*' . sprintf(
				/* translators: %s: "1 show" or "3 shows". */
				__( "Viewer scores: %s to check after Sunday's pull", 'lwtv-underscores' ),
				sprintf(
					/* translators: %s: number of shows. */
					_n( '%s show', '%s shows', count( $items ), 'lwtv-underscores' ),
					number_format_i18n( count( $items ) )
				)
			) . '*',
		);

		foreach ( $items as $item ) {
			$lines[] = self::line( $item );
		}

		$lines[] = sprintf( '<%s|%s>', $list_url, __( 'Viewer Scores', 'lwtv-underscores' ) );

		return implode( "\n", $lines );
	}

	/**
	 * One show's line.
	 *
	 * @param array $item A digest item.
	 *
	 * @return string
	 */
	private static function line( array $item ): string {
		$reasons = array();

		if ( is_array( $item['held'] ?? null ) ) {
			$reasons[] = sprintf(
				/* translators: 1: held score, e.g. "Meh (3.1 / 5)"; 2: published score. */
				__( 'held: %1$s, was %2$s', 'lwtv-underscores' ),
				self::score( (float) $item['held']['score'] ),
				self::score( (float) $item['held']['was_score'] )
			);
		}

		if ( ! empty( $item['controversial'] ) ) {
			$reasons[] = __( 'newly controversial', 'lwtv-underscores' );
		}

		return sprintf(
			'• <%1$s|%2$s> — %3$s · %4$s · %5$s',
			$item['url'],
			// get_the_title() texturizes: decode its entities, then escape for Slack.
			self::escape( html_entity_decode( (string) $item['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
			implode( '; ', $reasons ),
			sprintf(
				/* translators: %s: number of ratings. */
				_n( '%s rating', '%s ratings', (int) $item['votes'], 'lwtv-underscores' ),
				number_format_i18n( (int) $item['votes'] )
			),
			sprintf(
				/* translators: 1: Hate and Dislike ratings; 2: Like and Love ratings. */
				__( 'low %1$s / high %2$s', 'lwtv-underscores' ),
				number_format_i18n( (int) $item['low'] ),
				number_format_i18n( (int) $item['high'] )
			)
		);
	}

	/**
	 * A score as "Meh (3.1 / 5)".
	 *
	 * @param float $score A score out of 5.
	 *
	 * @return string
	 */
	private static function score( float $score ): string {
		return sprintf( '%1$s (%2$s / 5)', Viewer_Score::word( $score ), number_format_i18n( $score, 1 ) );
	}
}
