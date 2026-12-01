<?php
/**
 * Unit tests for the per-channel Postiz post entries.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Postiz;

use PHPUnit\Framework\TestCase;
use LWTV\Postiz\Build\Channel_Posts;

class ChannelPostsTest extends TestCase {

	const LINK = 'https://lezwatchtv.com/character/some-one/';

	private function media(): array {
		return array( Channel_Posts::media( 'm1', 'https://postiz.example/uploads/a.jpg', 'Alt' ) );
	}

	private function build( array $ids, array $types, array $media ): array {
		return Channel_Posts::build( $ids, $types, 'Hello', $media, 'otd_g', self::LINK );
	}

	public function test_every_channel_gets_the_same_media(): void {
		$out = $this->build(
			array( 'b', 'm' ),
			array(
				'b' => 'bluesky',
				'm' => 'mastodon',
			),
			$this->media()
		);

		$this->assertCount( 2, $out['posts'] );
		foreach ( $out['posts'] as $post ) {
			$this->assertSame( $this->media(), $post['value'][0]['image'] );
			$this->assertSame( 'Hello', $post['value'][0]['content'] );
			$this->assertSame( 'otd_g', $post['group'] );
		}
		$this->assertSame( array(), $out['skipped'] );
	}

	public function test_settings_type_matches_the_provider(): void {
		$out = $this->build(
			array( 'b', 'm' ),
			array(
				'b' => 'bluesky',
				'm' => 'mastodon',
			),
			$this->media()
		);

		$this->assertSame( array( '__type' => 'bluesky' ), $out['posts'][0]['settings'] );
		$this->assertSame( array( '__type' => 'mastodon' ), $out['posts'][1]['settings'] );
		$this->assertSame( array( 'id' => 'b' ), $out['posts'][0]['integration'] );
	}

	public function test_facebook_gets_the_link(): void {
		$out = $this->build( array( 'f' ), array( 'f' => 'facebook' ), $this->media() );

		$this->assertSame(
			array(
				'__type' => 'facebook',
				'url'    => self::LINK,
			),
			$out['posts'][0]['settings']
		);
	}

	public function test_instagram_is_a_post_type_post(): void {
		$out = $this->build( array( 'i' ), array( 'i' => 'instagram' ), $this->media() );

		$this->assertSame(
			array(
				'__type'    => 'instagram',
				'post_type' => 'post',
			),
			$out['posts'][0]['settings']
		);
	}

	public function test_instagram_is_skipped_without_media(): void {
		$out = $this->build(
			array( 'b', 'i', 's' ),
			array(
				'b' => 'bluesky',
				'i' => 'instagram',
				's' => 'instagram-standalone',
			),
			array()
		);

		$this->assertCount( 1, $out['posts'] );
		$this->assertSame( 'b', $out['posts'][0]['integration']['id'] );
		$this->assertSame( array( 'i', 's' ), array_keys( $out['skipped'] ) );
	}

	public function test_text_only_channels_still_post_without_media(): void {
		$out = $this->build( array( 'b' ), array( 'b' => 'bluesky' ), array() );

		$this->assertCount( 1, $out['posts'] );
		$this->assertSame( array(), $out['posts'][0]['value'][0]['image'] );
	}

	public function test_unknown_provider_keeps_the_old_empty_settings(): void {
		// The /integrations lookup failed or doesn't list this id: behave as before rather than drop the channel.
		$out = $this->build( array( 'x1' ), array(), $this->media() );

		$this->assertCount( 1, $out['posts'] );
		$this->assertSame( array(), $out['posts'][0]['settings'] );
	}

	public function test_media_alt_is_capped_for_instagram(): void {
		$media = Channel_Posts::media( 'm1', 'https://p/a.jpg', str_repeat( 'é', 1200 ) );

		$this->assertSame( Channel_Posts::ALT_LIMIT, mb_strlen( $media['alt'] ) );
		$this->assertSame( 'm1', $media['id'] );
		$this->assertSame( 'https://p/a.jpg', $media['path'] );
	}

	public function test_media_alt_is_plain_trimmed_text(): void {
		$media = Channel_Posts::media( 'm1', 'https://p/a.jpg', "  Tom &amp; Jerry\n " );

		$this->assertSame( 'Tom & Jerry', $media['alt'] );
	}
}
