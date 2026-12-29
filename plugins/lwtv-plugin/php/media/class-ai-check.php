<?php
/**
 * Name: AI Check
 * Description: Reads each uploaded image for AI-generation signals and asks the
 * editor whether it is AI. See docs/superpowers/specs/2026-12-29-ai-image-check-design.md.
 *
 * Internal record only: nothing here is shown on the front end, and nothing is
 * sent off-site. The file's evidence and the editor's answer are stored apart,
 * so an answer never erases the evidence.
 *
 * @package LWTV
 */

namespace LWTV\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use LWTV\Debugger\Media as Debugger_Media;
use LWTV\Media\Build\Ai_Answer;
use LWTV\Media\Build\Ai_Signals;

class Ai_Check {

	/**
	 * Signals found in the uploaded file. Absent when none were.
	 */
	const META_SIGNALS = 'lwtv_ai_signals';

	/**
	 * The editor's answer: yes, no or unsure.
	 */
	const META_ANSWER = 'lwtv_ai_answer';

	/**
	 * User ID of whoever last changed the answer.
	 */
	const META_BY = 'lwtv_ai_answered_by';

	/**
	 * Unix time the answer last changed.
	 */
	const META_AT = 'lwtv_ai_answered_at';

	/**
	 * Field name inside attachments[ID][...].
	 */
	const FIELD = 'lwtv_ai_answer';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'add_attachment', array( $this, 'check_upload' ) );
		// 10001: right after Attribution, which _Components\Features adds at 10000.
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_field' ), 10001, 2 );
		add_action( 'edit_attachment', array( $this, 'save_field' ) );

		// The after-upload pop-up: wherever the media modal loads (which covers
		// the block editor), plus Media → Add New, which uses the classic uploader.
		add_action( 'wp_enqueue_media', array( $this, 'enqueue_prompt' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_prompt_media_new' ) );
	}

	/**
	 * The pop-up, for the media modal and the block editor.
	 *
	 * @return void
	 */
	public function enqueue_prompt(): void {
		$this->prompt_script( array( 'wp-api-fetch', 'media-views' ) );
	}

	/**
	 * The pop-up, for Media → Add New.
	 *
	 * @param  string $hook_suffix Admin page.
	 * @return void
	 */
	public function enqueue_prompt_media_new( $hook_suffix ): void {
		if ( 'media-new.php' === $hook_suffix ) {
			$this->prompt_script( array( 'wp-api-fetch', 'plupload-handlers' ) );
		}
	}

	/**
	 * Enqueue the pop-up after its uploader, for people who can upload.
	 *
	 * @param  array $deps Script handles it must follow.
	 * @return void
	 */
	private function prompt_script( array $deps ): void {
		if ( ! is_admin() || ! current_user_can( 'upload_files' ) || wp_script_is( 'lwtv-ai-prompt', 'enqueued' ) ) {
			return;
		}

		$file = 'php/media/assets/ai-prompt.js';
		$path = LWTV_PLUGIN_PATH . '/' . $file;

		wp_enqueue_script( 'lwtv-ai-prompt', LWTV_PLUGIN_URL . '/' . $file, $deps, file_exists( $path ) ? (string) filemtime( $path ) : LWTV_PLUGIN_VERSION, true );
		wp_localize_script(
			'lwtv-ai-prompt',
			'lwtvAiPrompt',
			array(
				'path' => '/lwtv/v1/media-ai/',
				'i18n' => array(
					'question'        => __( 'Is this image AI-generated?', 'lwtv-underscores' ),
					'yes'             => __( 'Yes', 'lwtv-underscores' ),
					'no'              => __( 'No', 'lwtv-underscores' ),
					'unsure'          => __( 'Not sure', 'lwtv-underscores' ),
					/* translators: %s: what the file's metadata says, e.g. "Generator: Midjourney". */
					'warning'         => __( "This file's metadata says it may be AI-generated: %s", 'lwtv-underscores' ),
					/* translators: 1: this image's place in the queue, 2: how many were uploaded. */
					'count'           => __( 'Image %1$d of %2$d', 'lwtv-underscores' ),
					'attribution'     => __( 'Attribution (optional)', 'lwtv-underscores' ),
					'attributionHelp' => __( 'Where did this image come from? The outlet, photographer, or "self" if an editor took it.', 'lwtv-underscores' ),
					'save'            => __( 'Save', 'lwtv-underscores' ),
					'skip'            => __( 'Skip', 'lwtv-underscores' ),
					'failed'          => __( 'That did not save. Try again.', 'lwtv-underscores' ),
				),
			)
		);
	}

	/**
	 * Read a new image upload for AI signals, and save any found.
	 *
	 * @param  int $attachment_id Attachment ID.
	 * @return void
	 */
	public function check_upload( $attachment_id ): void {
		$attachment_id = (int) $attachment_id;
		$mime          = (string) get_post_mime_type( $attachment_id );

		if ( ! str_starts_with( $mime, 'image/' ) ) {
			return;
		}

		// The original, never a -scaled copy: resizing strips the metadata.
		$path = wp_get_original_image_path( $attachment_id );
		$path = $path ? $path : get_attached_file( $attachment_id );

		if ( ! $path || ! is_readable( $path ) ) {
			return;
		}

		$bytes = file_get_contents( $path, false, null, 0, Ai_Signals::READ_LIMIT );

		if ( false === $bytes ) {
			return;
		}

		// A big PNG can keep its text chunks after the image data, past
		// READ_LIMIT. Walk the chunks instead, skipping the image data.
		$size = (int) filesize( $path );
		if ( 'image/png' === $mime && $size > Ai_Signals::READ_LIMIT ) {
			$bytes = Ai_Signals::png_metadata(
				static fn( int $offset, int $length ): string => (string) file_get_contents( $path, false, null, $offset, $length ),
				$size
			);
		}

		$software = '';
		if ( function_exists( 'exif_read_data' ) && in_array( $mime, array( 'image/jpeg', 'image/tiff' ), true ) ) {
			// Corrupt EXIF raises warnings rather than returning false; a bad block just means no Software.
			$exif     = @exif_read_data( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$software = is_array( $exif ) ? (string) ( $exif['Software'] ?? '' ) : '';
		}

		$signals = Ai_Signals::detect( $bytes, $software );

		if ( ! empty( $signals ) ) {
			update_post_meta( $attachment_id, self::META_SIGNALS, $signals );
			self::refresh_report();
		}
	}

	/**
	 * The "Is this image AI-generated?" field, with a warning when the file
	 * says it may be.
	 *
	 * @param  array    $form_fields Attachment fields.
	 * @param  \WP_Post $post        The attachment.
	 * @return array
	 */
	public function add_field( $form_fields, $post ): array {
		$form_fields = (array) $form_fields;

		if ( ! $post instanceof \WP_Post || ! wp_attachment_is_image( $post ) ) {
			return $form_fields;
		}

		$signals = (array) get_post_meta( $post->ID, self::META_SIGNALS, true );
		$signals = array_filter( $signals, 'is_array' );
		$answer  = Ai_Answer::normalize( get_post_meta( $post->ID, self::META_ANSWER, true ) );
		$labels  = array(
			'yes'    => __( 'Yes', 'lwtv-underscores' ),
			'no'     => __( 'No', 'lwtv-underscores' ),
			'unsure' => __( 'Not sure', 'lwtv-underscores' ),
		);
		$name    = 'attachments[' . $post->ID . '][' . self::FIELD . ']';
		$warning = 'lwtv-ai-warning-' . $post->ID;

		// Core's visible label (an `input => html` field) points at no input, so the
		// radios carry their own group name: a fieldset whose legend repeats the
		// question for screen readers, described by the warning when there is one.
		$html = sprintf(
			'<fieldset style="border:0;margin:0;padding:0;min-width:0;"%1$s><legend class="screen-reader-text">%2$s</legend>',
			empty( $signals ) ? '' : ' aria-describedby="' . esc_attr( $warning ) . '"',
			esc_html__( 'Is this image AI-generated?', 'lwtv-underscores' )
		);

		if ( ! empty( $signals ) ) {
			$html .= '<p id="' . esc_attr( $warning ) . '" class="lwtv-ai-warning" style="border-left:4px solid #dba617;padding-left:8px;">'
				. esc_html(
					sprintf(
						/* translators: %s: what the file's metadata says, e.g. "Generator: Midjourney". */
						__( "This file's metadata says it may be AI-generated: %s", 'lwtv-underscores' ),
						Ai_Signals::summary( $signals )
					)
				);

			if ( '' === $answer ) {
				$html .= ' <strong>' . esc_html__( 'Please answer before using this image.', 'lwtv-underscores' ) . '</strong>';
			}

			$html .= '</p>';
		}

		foreach ( Ai_Answer::ANSWERS as $value ) {
			$html .= sprintf(
				'<label style="margin-right:1em;"><input type="radio" name="%1$s" value="%2$s"%3$s /> %4$s</label>',
				esc_attr( $name ),
				esc_attr( $value ),
				checked( $answer, $value, false ),
				esc_html( $labels[ $value ] )
			);
		}

		$html .= '</fieldset>';

		$form_fields[ self::FIELD ] = array(
			'label' => __( 'Is this image AI-generated?', 'lwtv-underscores' ),
			'input' => 'html',
			'html'  => $html,
			'helps' => __( 'Recorded with your name for the AI image report.', 'lwtv-underscores' ),
		);

		return $form_fields;
	}

	/**
	 * Save the answer, with who gave it and when, when it changed.
	 *
	 * @param  int $attachment_id Attachment ID.
	 * @return void
	 */
	public function save_field( $attachment_id ): void {
		$attachment_id = (int) $attachment_id;

		if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
			return;
		}

		// The media modal's compat save and post.php both check their own nonce before this runs, as for Attribution.
		if ( ! isset( $_REQUEST['attachments'][ $attachment_id ][ self::FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$submitted = sanitize_key( wp_unslash( $_REQUEST['attachments'][ $attachment_id ][ self::FIELD ] ) ); // phpcs:ignore WordPress.Security.NonceVerification

		self::record_answer( $attachment_id, $submitted );
	}

	/**
	 * Save an answer with the current user and time, when it changed.
	 *
	 * Shared by the attachment field and the after-upload pop-up, so both keep
	 * the same "who answered" rule.
	 *
	 * @param  int    $attachment_id Attachment ID.
	 * @param  string $submitted     The submitted answer.
	 * @return bool Whether anything was saved.
	 */
	public static function record_answer( int $attachment_id, string $submitted ): bool {
		$stored = Ai_Answer::normalize( get_post_meta( $attachment_id, self::META_ANSWER, true ) );

		if ( ! Ai_Answer::should_record( $stored, $submitted ) ) {
			return false;
		}

		update_post_meta( $attachment_id, self::META_ANSWER, Ai_Answer::normalize( $submitted ) );
		update_post_meta( $attachment_id, self::META_BY, get_current_user_id() );
		update_post_meta( $attachment_id, self::META_AT, time() );
		self::refresh_report();

		return true;
	}

	/**
	 * Refresh the AI Images report, so Data Health shows a new upload or a new
	 * answer now rather than after the weekly rotation. The baseline stays with
	 * the weekly run. The scan is one indexed query over the few flagged images.
	 *
	 * @return void
	 */
	public static function refresh_report(): void {
		( new Debugger_Media() )->refresh_ai_images();
	}
}
