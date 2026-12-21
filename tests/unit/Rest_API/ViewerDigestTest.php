<?php
/**
 * Unit tests for the viewer score Slack digest text.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Rest_API;

use PHPUnit\Framework\TestCase;
use LWTV\Rest_API\Build\Viewer_Digest;

class ViewerDigestTest extends TestCase {

	const LIST_URL = 'https://x/list';

	/**
	 * One digest item, with overrides.
	 *
	 * @param array $overrides Keys to replace.
	 *
	 * @return array
	 */
	private function item( array $overrides = array() ): array {
		return array_merge(
			array(
				'title'         => 'Show',
				'url'           => 'https://x/edit',
				'votes'         => 22,
				'low'           => 9,
				'high'          => 8,
				'held'          => null,
				'controversial' => false,
			),
			$overrides
		);
	}

	public function test_no_items_is_empty(): void {
		$this->assertSame( '', Viewer_Digest::text( array(), self::LIST_URL ) );
	}

	public function test_a_held_line(): void {
		$text = Viewer_Digest::text(
			array(
				$this->item(
					array(
						'held' => array(
							'score'     => 3.1,
							'was_score' => 4.0,
						),
					)
				),
			),
			self::LIST_URL
		);

		$this->assertStringContainsString( '• <https://x/edit|Show> — held: Meh (3.1 / 5), was Like (4.0 / 5) · 22 ratings · low 9 / high 8', $text );
	}

	public function test_a_controversial_line(): void {
		$text = Viewer_Digest::text(
			array(
				$this->item(
					array(
						'votes'         => 40,
						'low'           => 14,
						'high'          => 16,
						'controversial' => true,
					)
				),
			),
			self::LIST_URL
		);

		$this->assertStringContainsString( '• <https://x/edit|Show> — newly controversial · 40 ratings · low 14 / high 16', $text );
	}

	public function test_both_reasons_on_one_line(): void {
		$text = Viewer_Digest::text(
			array(
				$this->item(
					array(
						'held'          => array(
							'score'     => 3.1,
							'was_score' => 4.0,
						),
						'controversial' => true,
					)
				),
			),
			self::LIST_URL
		);

		$this->assertSame( 1, substr_count( $text, '•' ) );
		$this->assertStringContainsString( '— held: Meh (3.1 / 5), was Like (4.0 / 5); newly controversial · 22 ratings', $text );
	}

	public function test_titles_are_escaped_for_slack(): void {
		$text = Viewer_Digest::text( array( $this->item( array( 'title' => 'Love & <Death>' ) ) ), self::LIST_URL );

		$this->assertStringContainsString( '|Love &amp; &lt;Death&gt;>', $text );
	}

	public function test_the_heading_counts_the_shows(): void {
		$one = Viewer_Digest::text( array( $this->item( array( 'controversial' => true ) ) ), self::LIST_URL );
		$two = Viewer_Digest::text( array( $this->item( array( 'controversial' => true ) ), $this->item( array( 'controversial' => true ) ) ), self::LIST_URL );

		$this->assertStringStartsWith( "*Viewer scores: 1 show to check after Sunday's pull*", $one );
		$this->assertStringStartsWith( "*Viewer scores: 2 shows to check after Sunday's pull*", $two );
	}

	public function test_ends_with_the_list_link(): void {
		$text  = Viewer_Digest::text( array( $this->item( array( 'controversial' => true ) ) ), self::LIST_URL );
		$lines = explode( "\n", $text );

		$this->assertStringContainsString( '<https://x/list|Viewer Scores>', end( $lines ) );
	}

	public function test_wordpress_encoded_titles_are_decoded_first(): void {
		$text = Viewer_Digest::text( array( $this->item( array( 'title' => 'Love &#038; Death: Grey&#8217;s' ) ) ), self::LIST_URL );

		$this->assertStringContainsString( "|Love &amp; Death: Grey\u{2019}s>", $text );
	}
}
