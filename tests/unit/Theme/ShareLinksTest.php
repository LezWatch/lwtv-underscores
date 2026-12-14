<?php
/**
 * Unit tests for the post share-button links.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Theme;

use PHPUnit\Framework\TestCase;
use LWTV\Theme\Build\Share_Links;

class ShareLinksTest extends TestCase {

	/**
	 * A title as get_the_title() returns it: texturized, with entities.
	 */
	const TITLE = 'Sam &#038; Max&#8217;s #1 Show?';

	const URL = 'https://lezwatchtv.com/2026/12/sam-max/';

	/**
	 * Read one query arg back the way the receiving service would.
	 *
	 * @param string $href Link.
	 * @param string $key  Query arg.
	 */
	private function arg( string $href, string $key ): ?string {
		$query = (string) parse_url( $href, PHP_URL_QUERY ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		parse_str( $query, $args );
		return isset( $args[ $key ] ) ? (string) $args[ $key ] : null;
	}

	public function test_titles_are_decoded_before_encoding(): void {
		$this->assertSame( "Sam & Max\u{2019}s #1 Show?", Share_Links::plain_title( self::TITLE ) );
		$this->assertSame( 'Plain', Share_Links::plain_title( '  Plain ' ) );
	}

	public function test_every_service_has_a_link(): void {
		$this->assertSame(
			array( 'bluesky', 'tumblr', 'facebook', 'mastodon', 'reddit', 'x', 'email' ),
			array_keys( Share_Links::all( self::TITLE, self::URL ) )
		);
	}

	public function test_bluesky_and_mastodon_share_title_and_url_in_one_text(): void {
		$links    = Share_Links::all( self::TITLE, self::URL );
		$expected = "Sam & Max\u{2019}s #1 Show? " . self::URL;

		foreach ( array( 'bluesky', 'mastodon' ) as $service ) {
			$this->assertSame( $expected, $this->arg( $links[ $service ], 'text' ), $service );
			$this->assertSame( 1, substr_count( $links[ $service ], 'text=' ), $service );
		}

		$this->assertStringStartsWith( 'https://bsky.app/intent/compose?', $links['bluesky'] );
		$this->assertStringStartsWith( 'https://mastodonshare.com/share?', $links['mastodon'] );
	}

	public function test_reddit_x_and_email_carry_the_whole_title(): void {
		$links = Share_Links::all( self::TITLE, self::URL );
		$title = "Sam & Max\u{2019}s #1 Show?";

		$this->assertSame( self::URL, $this->arg( $links['reddit'], 'url' ) );
		$this->assertSame( $title, $this->arg( $links['reddit'], 'title' ) );

		$this->assertSame( self::URL, $this->arg( $links['x'], 'url' ) );
		$this->assertSame( 'I just checked out ' . $title . ' on LezWatch.TV', $this->arg( $links['x'], 'text' ) );
		$this->assertSame( 'lezwatchtv', $this->arg( $links['x'], 'via' ) );

		$this->assertStringStartsWith( 'mailto:?', $links['email'] );
		$this->assertSame( $title, $this->arg( $links['email'], 'subject' ) );
		$this->assertSame( self::URL, $this->arg( $links['email'], 'body' ) );
	}

	public function test_url_only_services_encode_the_url(): void {
		$links = Share_Links::all( self::TITLE, self::URL );

		$this->assertSame( self::URL, $this->arg( $links['tumblr'], 'url' ) );
		$this->assertSame( self::URL, $this->arg( $links['facebook'], 'u' ) );
	}

	public function test_reserved_characters_never_appear_raw_in_values(): void {
		foreach ( Share_Links::all( self::TITLE, self::URL ) as $service => $href ) {
			$query = (string) parse_url( $href, PHP_URL_QUERY ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url

			$this->assertStringNotContainsString( '#', $href, $service );
			$this->assertStringNotContainsString( ' ', $href, $service );
			// Spaces are %20, never +: mailto (RFC 6068) reads + literally.
			$this->assertStringNotContainsString( '+', $query, $service );
		}
	}
}
