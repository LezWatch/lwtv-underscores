<?php
/**
 * Name: Channel Posts
 * Description: Pure rules for the per-channel entries of a Postiz create-post call.
 *
 * No WordPress calls, so it is unit-testable. Postiz\Postiz looks up each
 * channel's provider and uploads the image, then hands the results in here.
 *
 * @package LWTV
 */

namespace LWTV\Postiz\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Channel_Posts {

	/**
	 * Instagram's alt-text cap, the smallest of the providers that send it.
	 */
	const ALT_LIMIT = 1000;

	/**
	 * Providers that reject a post with no media.
	 */
	const MEDIA_REQUIRED = array( 'instagram', 'instagram-standalone' );

	/**
	 * One media object for a post's `image` array.
	 *
	 * @param string $id   Postiz media id (from /upload).
	 * @param string $path Postiz media URL (from /upload).
	 * @param string $alt  Alt text (may contain HTML entities).
	 * @return array{id: string, path: string, alt: string}
	 */
	public static function media( string $id, string $path, string $alt ): array {
		$alt = html_entity_decode( $alt, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$alt = trim( (string) preg_replace( '/\s+/u', ' ', $alt ) );

		return array(
			'id'   => $id,
			'path' => $path,
			'alt'  => mb_substr( $alt, 0, self::ALT_LIMIT ),
		);
	}

	/**
	 * The `posts` array: one entry per channel, all sharing the same media.
	 *
	 * A channel whose provider isn't known gets the empty settings the plugin
	 * always sent, so a failed /integrations lookup never silences a channel.
	 * A provider that needs media is skipped when there is none.
	 *
	 * @param string[]              $channel_ids Postiz integration ids, in order.
	 * @param array<string, string> $types       Integration id => provider identifier (bluesky, facebook, ...).
	 * @param string                $content     Post text.
	 * @param array                 $media       Media objects from media(), or empty for text-only.
	 * @param string                $group       Postiz group id.
	 * @param string                $link        Permalink, attached on Facebook.
	 * @return array{posts: array, skipped: array<string, string>} Skipped maps id => reason.
	 */
	public static function build( array $channel_ids, array $types, string $content, array $media, string $group, string $link ): array {
		$posts   = array();
		$skipped = array();

		foreach ( $channel_ids as $id ) {
			$type = $types[ $id ] ?? '';

			if ( empty( $media ) && in_array( $type, self::MEDIA_REQUIRED, true ) ) {
				$skipped[ $id ] = $type . ' needs an image and there is none';
				continue;
			}

			$posts[] = array(
				'integration' => array( 'id' => $id ),
				'value'       => array(
					array(
						'content' => $content,
						'image'   => $media,
					),
				),
				'group'       => $group,
				'settings'    => self::settings( $type, $link ),
			);
		}

		return array(
			'posts'   => $posts,
			'skipped' => $skipped,
		);
	}

	/**
	 * Provider-specific `settings` for one entry.
	 *
	 * @param string $type Provider identifier, or '' if unknown.
	 * @param string $link Permalink.
	 * @return array
	 */
	private static function settings( string $type, string $link ): array {
		if ( '' === $type ) {
			return array();
		}

		$settings = array( '__type' => $type );

		if ( 'facebook' === $type && '' !== $link ) {
			$settings['url'] = $link;
		}

		if ( in_array( $type, self::MEDIA_REQUIRED, true ) ) {
			$settings['post_type'] = 'post';
		}

		return $settings;
	}
}
