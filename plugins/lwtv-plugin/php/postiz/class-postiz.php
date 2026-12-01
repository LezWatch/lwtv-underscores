<?php
/**
 * Postiz API Integration
 *
 * Handles posting to Postiz when new content is published
 *
 * @package lwtv-plugin
 */

namespace LWTV\Postiz;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Postiz {

	/**
	 * Static flag to ensure initialization logic runs only once per request.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Static storage for configuration data.
	 */
	private static $static_api_url;
	private static $static_api_key;
	private static $static_channel_ids;

	/**
	 * API configuration
	 */
	private $api_url;
	private $api_key;
	private $channel_ids;

	/**
	 * Initialize the Postiz integration
	 */
	public function __construct() {
		if ( ! self::$initialized ) {
			// --- 1. EXPENSIVE INITIALIZATION (Runs only once) ---
			$api_key     = (string) get_field( 'lwtv_postiz_api_key', 'option' );
			$api_url     = (string) get_field( 'lwtv_postiz_api_url', 'option' );
			$channel_ids = $this->extract_channel_ids_from_settings();

			$this->api_key     = $api_key;
			$this->api_url     = $api_url;
			$this->channel_ids = $channel_ids;

			// Store data statically and set instance properties
			self::$static_api_key     = $this->api_key;
			self::$static_api_url     = $this->api_url;
			self::$static_channel_ids = $this->channel_ids;

			// Ensure channel_ids is an array and update static/instance
			if ( ! is_array( $this->channel_ids ) && ! empty( $this->channel_ids ) ) {
				$this->channel_ids        = array( $this->channel_ids );
				self::$static_channel_ids = $this->channel_ids;
			}

			self::$initialized = true;
		} else {
			// --- 2. FAST INITIALIZATION (Runs on subsequent instances) ---
			// If already initialized, populate instance from static store
			$this->api_key     = self::$static_api_key;
			$this->api_url     = self::$static_api_url;
			$this->channel_ids = self::$static_channel_ids;
		}
	}

	/**
	 * Extract channel IDs from the settings option
	 *
	 * The settings store channels as an array of arrays with 'name', 'channel_id', and 'active' keys.
	 * This method extracts just the channel_id values for active channels only.
	 *
	 * @return array Array of channel IDs
	 */
	private function extract_channel_ids_from_settings() {
		$raw_channels = get_field( 'lwtv_postiz_channels', 'option' );
		$channels     = is_array( $raw_channels ) ? $raw_channels : array();
		$channel_ids  = array();

		if ( is_array( $channels ) ) {
			foreach ( $channels as $channel ) {
				// Only include active channels (default to active if not set for backwards compatibility)
				$is_active = isset( $channel['active'] ) ? $channel['active'] : true;

				if ( $is_active && isset( $channel['channel_id'] ) && ! empty( $channel['channel_id'] ) ) {
					$channel_ids[] = $channel['channel_id'];
				} else {
					lwtv_plugin()->debug_log( 'postiz', 'Found inactive channel: ' . $channel['name'] . ' with ID: ' . $channel['channel_id'] );
				}
			}
		}

		return $channel_ids;
	}

	/**
	 * Check if Postiz is configured and enabled
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return ! empty( $this->api_key ) && ! empty( $this->channel_ids );
	}

	/**
	 * Check if a type is triggered and enabled
	 *
	 * @param string $type The type to check (otd, new_posts, new_shows)
	 * @return bool
	 */
	public function is_type_triggered_enabled( $type ) {
		$raw_triggers = get_field( 'lwtv_postiz_triggers', 'option' );
		$triggers     = is_array( $raw_triggers ) ? $raw_triggers : array();
		if ( empty( $triggers ) ) {
			return true;
		}

		return in_array( $type, $triggers, true );
	}

	/**
	 * Post content to Postiz
	 *
	 * @param string $content The content to post
	 * @param array  $options Optional. Additional options like images, schedule time, etc.
	 * @return array|\WP_Error Response array or WP_Error on failure
	 */
	public function create_post( $content, $options = array() ) {
		if ( ! $this->is_enabled() ) {
			return new \WP_Error(
				'postiz_not_configured',
				'Postiz API is not configured. Please set the API key and at least one channel.',
				array( 'status' => 500 )
			);
		}

		$post_type = get_field( 'lwtv_postiz_post_type', 'option' );
		$defaults  = array(
			'type'      => $post_type ? $post_type : 'draft',
			'date'      => current_time( 'c' ), // ISO 8601 format
			'image'     => array(),
			'link'      => '',
			'group'     => wp_generate_uuid4(), // Generate unique group ID
			'tags'      => array(),
			'shortLink' => false,
		);

		$options = wp_parse_args( $options, $defaults );

		$posts = $this->build_posts( $content, $options );

		if ( is_wp_error( $posts ) ) {
			return $posts;
		}

		$payload = array(
			'type'      => $options['type'],
			'date'      => $options['date'],
			'tags'      => $options['tags'],
			'shortLink' => $options['shortLink'],
			'posts'     => $posts,
		);

		$response = $this->make_api_request( '/posts', $payload );

		return $response;
	}

	/**
	 * Make an API request to Postiz
	 *
	 * @param string $endpoint The API endpoint (e.g., '/posts')
	 * @param array  $data     The data to send
	 * @param string $method   HTTP method (POST, GET, etc.)
	 * @return array|\WP_Error Response array or WP_Error on failure
	 */
	private function make_api_request( $endpoint, $data = array(), $method = 'POST' ) {
		$url = trailingslashit( $this->api_url ) . ltrim( $endpoint, '/' );

		lwtv_plugin()->debug_log( 'postiz', 'Making API request to: ' . $url . ' with method: ' . $method . ' and data: ' . wp_json_encode( $data ) );

		// For GET requests, append data as query parameters
		if ( 'GET' === $method && ! empty( $data ) ) {
			$url = add_query_arg( $data, $url );
		}

		$args = array(
			'method'  => $method,
			'headers' => array(
				'Authorization' => $this->api_key,
				'Content-Type'  => 'application/json',
			),
			'timeout' => 30,
		);

		// Add body for POST/PUT requests
		if ( in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) ) {
			$args['body'] = wp_json_encode( $data );
		}

		$response = wp_remote_request( $url, $args );

		lwtv_plugin()->debug_log( 'postiz', 'API Response: ' . wp_json_encode( $response ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );
		$decoded_body  = json_decode( $response_body, true );

		if ( $response_code < 200 || $response_code >= 300 ) {
			$error_messages = $this->extract_error_messages( $decoded_body );

			// Format error message (use extracted messages or fall back to raw body)
			$message_source = ! empty( $error_messages ) ? $error_messages : $response_body;
			$error_message  = $this->format_api_error_message( $response_code, $message_source );

			return new \WP_Error(
				'postiz_api_error',
				$error_message,
				array(
					'status'   => $response_code,
					'response' => $decoded_body,
				)
			);
		}

		lwtv_plugin()->debug_log( 'postiz', 'API Response: ' . wp_json_encode( $decoded_body ) );

		return array(
			'success' => true,
			'code'    => $response_code,
			'data'    => $decoded_body,
		);
	}

	/**
	 * Get the images for a post, uploaded to Postiz.
	 *
	 * Postiz only attaches media it stores itself, so the featured image is
	 * uploaded once here and the returned {id, path} reused on every channel.
	 * Returns an empty array (text-only post) if there is no featured image or
	 * the upload fails; the failure is logged.
	 *
	 * @param int $post_id The post ID
	 * @return array The images, as Build\Channel_Posts::media() objects
	 */
	public function get_images( $post_id ) {
		$attachment_id = (int) get_post_thumbnail_id( $post_id );
		if ( ! $attachment_id ) {
			lwtv_plugin()->debug_log( 'postiz', 'No featured image for post #' . $post_id . '; posting text only.' );
			return array();
		}

		$file = $this->get_upload_file( $attachment_id );
		if ( is_wp_error( $file ) ) {
			lwtv_plugin()->error_log( 'postiz', 'Featured image for post #' . $post_id . ' not usable: ' . $file->get_error_message() );
			return array();
		}

		$media = $this->upload_media( $file['path'], $file['name'] );
		if ( $file['temp'] ) {
			wp_delete_file( $file['path'] );
		}

		if ( is_wp_error( $media ) ) {
			lwtv_plugin()->error_log( 'postiz', 'Image upload for post #' . $post_id . ' failed; posting text only. ' . $media->get_error_message() );
			return array();
		}

		return array(
			Build\Channel_Posts::media( $media['id'], $media['path'], $this->get_alt_text( $attachment_id, $post_id ) ),
		);
	}

	/**
	 * Alt text for the featured image.
	 *
	 * @param int $attachment_id The featured image attachment ID.
	 * @param int $post_id       The character/show/post it belongs to.
	 * @return string Alt text (Build\Channel_Posts::media() trims and caps it).
	 */
	private function get_alt_text( $attachment_id, $post_id ) {
		$alt = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		if ( '' !== trim( $alt ) ) {
			return $alt;
		}

		$title = get_the_title( $post_id );
		if ( 'post_type_characters' !== get_post_type( $post_id ) ) {
			return $title;
		}

		// "Character from Show", using the character's first listed show.
		$shows   = get_field( 'lezchars_show_group', $post_id );
		$show_id = is_array( $shows ) && ! empty( $shows[0]['show'] ) ? (int) $shows[0]['show'] : 0;

		/* translators: 1: character name, 2: show name. */
		return $show_id ? sprintf( __( '%1$s from %2$s', 'lwtv-underscores' ), $title, get_the_title( $show_id ) ) : $title;
	}

	/**
	 * The local file to upload for an attachment: the `large` size, as JPEG.
	 *
	 * The original upload can be huge (Bluesky caps images near 1MB) and about
	 * 15% of featured images are PNG/WebP/GIF/AVIF, so non-JPEGs are re-encoded
	 * to a temporary JPEG that the caller deletes.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array{path: string, name: string, temp: bool}|\WP_Error
	 */
	private function get_upload_file( $attachment_id ) {
		$path  = (string) get_attached_file( $attachment_id );
		$large = image_get_intermediate_size( $attachment_id, 'large' );

		if ( is_array( $large ) && ! empty( $large['path'] ) ) {
			$candidate = trailingslashit( wp_get_upload_dir()['basedir'] ) . $large['path'];
			if ( file_exists( $candidate ) ) {
				$path = $candidate;
			}
		}

		if ( '' === $path || ! file_exists( $path ) ) {
			return new \WP_Error( 'postiz_no_image_file', 'No file on disk for attachment #' . $attachment_id );
		}

		$name = pathinfo( $path, PATHINFO_FILENAME ) . '.jpg';
		$mime = wp_check_filetype( $path )['type'];

		if ( 'image/jpeg' === $mime ) {
			return array(
				'path' => $path,
				'name' => $name,
				'temp' => false,
			);
		}

		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		// wp_tempnam() is admin-only and this runs from cron.
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$temp  = wp_tempnam( $name );
		$saved = $editor->save( $temp . '.jpg', 'image/jpeg' );
		wp_delete_file( $temp );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'path' => $saved['path'],
			'name' => $name,
			'temp' => true,
		);
	}

	/**
	 * Upload a local file to Postiz (POST /upload, multipart field `file`).
	 *
	 * @param string $path Local file path.
	 * @param string $name File name to send.
	 * @return array{id: string, path: string}|\WP_Error
	 */
	private function upload_media( $path, $name ) {
		$contents = file_get_contents( $path );
		if ( false === $contents ) {
			return new \WP_Error( 'postiz_upload_read', 'Could not read ' . $path );
		}

		$boundary = wp_generate_password( 24, false );
		$body     = '--' . $boundary . "\r\n"
			. 'Content-Disposition: form-data; name="file"; filename="' . sanitize_file_name( $name ) . "\"\r\n"
			. "Content-Type: image/jpeg\r\n\r\n"
			. $contents . "\r\n"
			. '--' . $boundary . "--\r\n";

		$url      = trailingslashit( $this->api_url ) . 'upload';
		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Authorization' => $this->api_key,
					'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
				),
				'body'    => $body,
				'timeout' => 60,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code    = wp_remote_retrieve_response_code( $response );
		$raw     = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );

		lwtv_plugin()->debug_log( 'postiz', 'Upload response ' . $code . ': ' . $raw );

		if ( $code < 200 || $code >= 300 ) {
			$messages = $this->extract_error_messages( $decoded );
			return new \WP_Error( 'postiz_upload_error', $this->format_api_error_message( $code, $messages ? $messages : $raw ) );
		}

		if ( ! is_array( $decoded ) || empty( $decoded['id'] ) || empty( $decoded['path'] ) ) {
			return new \WP_Error( 'postiz_upload_bad_response', 'Postiz upload returned no id/path: ' . $raw );
		}

		return array(
			'id'   => (string) $decoded['id'],
			'path' => (string) $decoded['path'],
		);
	}

	/**
	 * Provider for each Postiz channel, from GET /integrations, cached a day.
	 *
	 * On failure returns an empty map (not cached), and channels go out with
	 * the empty settings they always had.
	 *
	 * @return array<string, string> Integration id => identifier (bluesky, facebook, ...).
	 */
	private function get_integration_types() {
		$cached = get_transient( 'lwtv_postiz_integration_types' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = $this->make_api_request( '/integrations', array(), 'GET' );
		if ( is_wp_error( $response ) || ! is_array( $response['data'] ) ) {
			$why = is_wp_error( $response ) ? $response->get_error_message() : 'unexpected response';
			lwtv_plugin()->error_log( 'postiz', 'Could not list Postiz integrations: ' . $why );
			return array();
		}

		$types = array();
		foreach ( $response['data'] as $integration ) {
			if ( ! empty( $integration['id'] ) && ! empty( $integration['identifier'] ) ) {
				$types[ (string) $integration['id'] ] = (string) $integration['identifier'];
			}
		}

		set_transient( 'lwtv_postiz_integration_types', $types, DAY_IN_SECONDS );

		return $types;
	}

	/**
	 * Get the tags for a post
	 *
	 * @param string $type    Type of OTD (character, show)
	 * @param int    $post_id The post ID
	 * @param string $type    Type of OTD (character, show)
	 *
	 * @return array The tags
	 */
	public function get_tags( $purpose, $post_id, $type = null ) {
		$tags = array( $this->create_tag( '#lwtv' ) );

		foreach ( Build\Hashtags::from_title( get_the_title( $post_id ) ) as $hashtag ) {
			$tags[] = $this->create_tag( $hashtag );
		}

		if ( 'otd' === $purpose && null !== $type ) {
			// Inline tag creation to avoid instantiating Of_The_Day (which registers hooks in constructor)
			$tags[] = $this->create_otd_tag( $type );
		} else {
			// Inline tag creation to avoid instantiating New_Post (which registers hooks in constructor)
			$tags[] = $this->create_new_post_tag( $post_id );
		}

		return $tags;
	}

	/**
	 * Create a tag for the OTD
	 *
	 * Inlined here to avoid instantiating Of_The_Day class which registers hooks.
	 *
	 * @param string $type The type of OTD (character, show)
	 * @return array The tag array with 'value' and 'label' keys
	 */
	private function create_otd_tag( $type ) {
		switch ( $type ) {
			case 'character':
				return array(
					'value' => '#LWTVcotd',
					'label' => '#LWTVcotd',
				);
			case 'show':
				return array(
					'value' => '#LWTVsotd',
					'label' => '#LWTVsotd',
				);
			default:
				return array();
		}
	}

	/**
	 * Create a tag for a new post
	 *
	 * Inlined here to avoid instantiating New_Post class which registers hooks.
	 *
	 * @param int $post_id The post ID
	 * @return array The tag array
	 */
	private function create_new_post_tag( $post_id ) {
		$post_type = get_post_type( $post_id );

		switch ( $post_type ) {
			case 'post':
				return array(
					'value' => '#NewPost',
					'label' => '#NewPost',
				);
			case 'post_type_shows':
				$show_name = get_the_title( $post_id );
				$show_name = str_replace( ' ', '', $show_name );
				$show_name = strtolower( $show_name );
				$show_tag  = '#' . $show_name;
				return array(
					'value' => $show_tag,
					'label' => $show_tag,
				);
			default:
				return array();
		}
	}

	/**
	 * Build the posts array
	 *
	 * @param string $content The content to post
	 * @param array  $options The options for the post
	 * @return array|\WP_Error The posts array
	 */
	public function build_posts( $content, $options ) {

		if ( empty( $this->channel_ids ) ) {
			return new \WP_Error(
				'postiz_no_channels',
				'No channels configured. Please set POSTIZ_CHANNEL_IDS.',
				array( 'status' => 500 )
			);
		}

		if ( empty( $content ) ) {
			return new \WP_Error(
				'postiz_no_content',
				'No content provided. Please provide content to post.',
				array( 'status' => 500 )
			);
		}

		// Images are optional: with no featured image (or a failed upload) the post goes out text-only.
		if ( empty( $options['group'] ) || empty( $options['tags'] ) ) {
			return new \WP_Error(
				'postiz_no_required_fields',
				'No required fields provided. Please provide a group and tags for the post. Group: ' . $options['group'] . ' Tags: ' . wp_json_encode( $options['tags'] ),
				array( 'status' => 500 )
			);
		}

		$built = Build\Channel_Posts::build(
			array_map( 'strval', $this->channel_ids ),
			$this->get_integration_types(),
			$content,
			(array) $options['image'],
			(string) $options['group'],
			(string) $options['link']
		);

		foreach ( $built['skipped'] as $channel_id => $reason ) {
			lwtv_plugin()->error_log( 'postiz', 'Skipping channel ' . $channel_id . ': ' . $reason );
		}

		if ( empty( $built['posts'] ) ) {
			return new \WP_Error( 'postiz_no_postable_channels', 'No channel can take this post.', array( 'status' => 500 ) );
		}

		return $built['posts'];
	}

	/**
	 * Check if the OTD already exists in Postiz
	 *
	 * @param string $type    Type of OTD (character, show)
	 * @param string $content The content to post
	 * @param int    $post_id The post ID
	 * @return bool True if the OTD exists, false otherwise
	 */
	public function post_exists( $content, $post_id ) {
		$last_otd_date   = get_post_meta( $post_id, 'lwtv_was_last_otd', true );
		$lwtv_of_the_day = get_post_meta( $post_id, 'lwtv_of_the_day', true );
		if ( empty( $last_otd_date ) || empty( $lwtv_of_the_day ) ) {
			lwtv_plugin()->debug_log( 'postiz', 'No last OTD date found for post: ' . $post_id );
			return false;
		}

		// If lwtv_of_the_day is less than 4 months ago, return true
		if ( $lwtv_of_the_day < strtotime( '-4 months' ) ) {
			lwtv_plugin()->debug_log( 'postiz', 'Last OTD date is less than 4 months ago for post: ' . $post_id );
			return true;
		}

		$last_postiz_post_date = get_post_meta( $post_id, 'lwtv_last_postiz_post', true );
		if ( empty( $last_postiz_post_date ) ) {
			lwtv_plugin()->debug_log( 'postiz', 'No last Postiz post date found for post: ' . $post_id );
			return false;
		}

		// If the last OTD date is greater than the last Postiz post date, return true
		if ( $last_otd_date > $last_postiz_post_date ) {
			lwtv_plugin()->debug_log( 'postiz', 'Last OTD date is greater than last Postiz post date for post: ' . $post_id );
			return true;
		}

		$start_date = rawurlencode( gmdate( 'Y-m-d\TH:i:s\Z', strtotime( '-48 hours' ) ) );
		$end_date   = rawurlencode( gmdate( 'Y-m-d\TH:i:s\Z' ) );

		$posts = array();
		foreach ( $this->channel_ids as $channel_id ) {
			$payload  = array(
				'startDate'   => $start_date,
				'endDate'     => $end_date,
				'integration' => $channel_id,
			);
			$response = $this->make_api_request( '/posts', $payload, 'GET' );

			if ( is_wp_error( $response ) ) {
				lwtv_plugin()->debug_log( 'postiz', 'Error checking if OTD already exists in Postiz: ' . $response->get_error_message() );
				continue;
			}

			if ( is_null( $response['data']['posts'] ) || empty( $response['data']['posts'] ) ) {
				lwtv_plugin()->debug_log( 'postiz', 'No posts found in response: ' . wp_json_encode( $response ) );
				continue;
			}

			$posts = array_merge( $posts, $response['data']['posts'] );
		}

		foreach ( $posts as $post ) {
			lwtv_plugin()->debug_log( 'postiz', 'Checking if OTD already exists in Postiz: ' . wp_json_encode( $post ) );

			// Check if the post is empty or not in an active state (published, scheduled, or queued)
			$active_statuses = array( 'published', 'scheduled', 'queue' );
			if ( empty( $post['content'] ) || ! in_array( $post['status'], $active_statuses, true ) ) {
				lwtv_plugin()->debug_log( 'postiz', 'Post is empty or not in an active state: ' . wp_json_encode( $post ) );
				continue;
			}

			if ( $post['content'] === $content ) {
				lwtv_plugin()->debug_log( 'postiz', 'OTD already exists in Postiz: ' . wp_json_encode( $post ) );
				return true;
			}

			// Check if the content contains the post name from the ID
			$post_name_from_id = get_the_title( $post['id'] );
			if ( str_contains( $post['content'], $post_name_from_id ) ) {
				lwtv_plugin()->debug_log( 'postiz', 'OTD already exists in Postiz: ' . wp_json_encode( $post ) );
				return true;
			}
		}

		return false;
	}

	/**
	 * Log an OTD-related message with consistent formatting
	 *
	 * @param string $message The log message
	 * @param string $type    Type of OTD (character, show)
	 * @param string $content The content to post
	 * @param int    $post_id The post ID
	 * @param array  $data    Additional data about the OTD
	 * @return void
	 */
	public function log_otd_message( $message, $type, $content, $post_id, $data ) {
		if ( function_exists( 'lwtv_plugin' ) && method_exists( lwtv_plugin(), 'error_log' ) ) {
			lwtv_plugin()->debug_log(
				'postiz',
				sprintf(
					'%s: %s - %s - %d - %s',
					$message,
					$type,
					$content,
					$post_id,
					wp_json_encode( $data )
				)
			);
		}
	}

	/**
	 * Log a new post-related message with consistent formatting
	 *
	 * @param string $message The log message
	 * @param int    $post_id The post ID
	 * @return void
	 */
	public function log_new_post_message( $message, $post_id ) {
		if ( function_exists( 'lwtv_plugin' ) && method_exists( lwtv_plugin(), 'error_log' ) ) {
			lwtv_plugin()->debug_log(
				'postiz',
				sprintf(
					'%s: %d',
					$message,
					$post_id
				)
			);
		}
	}

	/**
	 * Create a tag array structure
	 *
	 * @param string $value The tag value
	 * @param string $label Optional. The tag label. Defaults to value if not provided.
	 * @return array Tag array with 'value' and 'label' keys
	 */
	private function create_tag( $value, $label = null ) {
		if ( null === $label ) {
			$label = $value;
		}

		return array(
			'value' => $value,
			'label' => $label,
		);
	}

	/**
	 * Extract error messages from API response body
	 *
	 * @param array|mixed $decoded_body The decoded response body
	 * @return array Array of error messages
	 */
	private function extract_error_messages( $decoded_body ) {
		$error_messages = array();

		if ( is_array( $decoded_body ) ) {
			// Extract message field (can be array or string)
			if ( isset( $decoded_body['message'] ) ) {
				if ( is_array( $decoded_body['message'] ) ) {
					$error_messages = $decoded_body['message'];
				} else {
					$error_messages[] = $decoded_body['message'];
				}
			}

			// Extract error field if no messages found
			if ( empty( $error_messages ) && isset( $decoded_body['error'] ) ) {
				$error_messages[] = $decoded_body['error'];
			}
		}

		return $error_messages;
	}

	/**
	 * Format API error message
	 *
	 * @param int          $response_code The HTTP response code
	 * @param array|string $messages_or_body Array of error messages or raw response body
	 * @return string Formatted error message
	 */
	private function format_api_error_message( $response_code, $messages_or_body ) {
		if ( is_array( $messages_or_body ) && ! empty( $messages_or_body ) ) {
			$message = implode( '; ', $messages_or_body );
		} else {
			$message = is_string( $messages_or_body ) ? $messages_or_body : '';
		}

		return sprintf(
			'Postiz API returned error %d: %s',
			$response_code,
			$message
		);
	}
}
