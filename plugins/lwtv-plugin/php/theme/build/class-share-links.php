<?php
/**
 * Name: Share Links
 * Description: The share-button links under a post, one per service.
 *
 * get_the_title() returns texturized HTML (`&#8217;`, `&#038;`), so the title
 * is decoded to plain text first, then every query value is percent-encoded
 * (RFC 3986: spaces become %20, never +, which mailto reads literally). The
 * links come back raw; the template escapes them with esc_url().
 *
 * Pure: no WordPress, no I/O.
 *
 * @package LWTV
 */

namespace LWTV\Theme\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Share_Links {

	/**
	 * The title as plain text: entities decoded, outer space trimmed.
	 *
	 * @param string $title Title as get_the_title() returns it.
	 */
	public static function plain_title( string $title ): string {
		return trim( html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Every service's share link, in display order.
	 *
	 * @param string $title Title as get_the_title() returns it.
	 * @param string $url   Post permalink.
	 *
	 * @return array<string, string> Service => unescaped link.
	 */
	public static function all( string $title, string $url ): array {
		$title = self::plain_title( $title );
		$text  = $title . ' ' . $url;

		return array(
			'bluesky'  => self::link( 'https://bsky.app/intent/compose', array( 'text' => $text ) ),
			'tumblr'   => self::link( 'https://www.tumblr.com/share/link', array( 'url' => $url ) ),
			'facebook' => self::link( 'https://www.facebook.com/sharer/sharer.php', array( 'u' => $url ) ),
			'mastodon' => self::link( 'https://mastodonshare.com/share', array( 'text' => $text ) ),
			'reddit'   => self::link(
				'https://www.reddit.com/submit',
				array(
					'url'   => $url,
					'title' => $title,
				)
			),
			'x'        => self::link(
				'https://x.com/intent/tweet',
				array(
					'url'  => $url,
					'text' => 'I just checked out ' . $title . ' on LezWatch.TV',
					'via'  => 'lezwatchtv',
				)
			),
			'email'    => self::link(
				'mailto:',
				array(
					'subject' => $title,
					'body'    => $url,
				)
			),
		);
	}

	/**
	 * A base URL plus an RFC 3986-encoded query string.
	 *
	 * @param string                $base Base URL.
	 * @param array<string, string> $args Query args.
	 */
	private static function link( string $base, array $args ): string {
		return $base . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}
}
