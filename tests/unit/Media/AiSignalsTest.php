<?php
/**
 * Unit tests for AI-generation signals read from an uploaded file's bytes.
 *
 * The check must stay quiet on ordinary press stills: a camera's C2PA
 * signature, or a caption that mentions Firefly (the show), is not evidence.
 *
 * @package lwtv-underscores
 */

namespace LWTV\Tests\Media;

use PHPUnit\Framework\TestCase;
use LWTV\Media\Build\Ai_Signals;

class AiSignalsTest extends TestCase {

	/**
	 * A PNG made of the given chunks, between an IHDR and an IEND.
	 *
	 * @param  array<int, array{0: string, 1: string}> $chunks Type and data pairs.
	 * @return string
	 */
	private function png( array $chunks ): string {
		$all   = array_merge( array( array( 'IHDR', pack( 'NNCCCCC', 1, 1, 8, 2, 0, 0, 0 ) ) ), $chunks, array( array( 'IEND', '' ) ) );
		$bytes = "\x89PNG\r\n\x1a\n";

		foreach ( $all as $chunk ) {
			$bytes .= pack( 'N', strlen( $chunk[1] ) ) . $chunk[0] . $chunk[1] . pack( 'N', crc32( $chunk[0] . $chunk[1] ) );
		}

		return $bytes;
	}

	/**
	 * A little-endian TIFF block (the EXIF payload) whose IFD0 holds Software.
	 *
	 * @param  string $software The Software string.
	 * @return string
	 */
	private function tiff( string $software ): string {
		$value = $software . "\0";
		return "II*\0" . pack( 'V', 8 ) . pack( 'v', 1 ) . pack( 'vvVV', 0x0131, 2, strlen( $value ), 26 ) . pack( 'V', 0 ) . $value;
	}

	public function test_iptc_source_type_in_xmp_is_found(): void {
		$xmp = '<x:xmpmeta><rdf:Description Iptc4xmpExt:DigitalSourceType="http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia"/></x:xmpmeta>';
		$this->assertSame(
			array(
				array(
					'type'  => 'source_type',
					'value' => 'trainedAlgorithmicMedia',
				),
			),
			Ai_Signals::detect( "\xFF\xD8junk" . $xmp . 'junk' )
		);
	}

	public function test_composite_source_type_inside_c2pa_is_found(): void {
		// C2PA manifests embed the same IPTC URI as a plain CBOR text string.
		$this->assertSame( 'compositeWithTrainedAlgorithmicMedia', Ai_Signals::detect( "jumbc2pa\x00\x01digitalSourceType\x78\x40http://cv.iptc.org/newscodes/digitalsourcetype/compositeWithTrainedAlgorithmicMedia" )[0]['value'] );
	}

	public function test_c2pa_manifest_alone_is_not_a_signal(): void {
		$this->assertSame( array(), Ai_Signals::detect( "jumbc2pa\x00c2pa.signature\x00digitalsourcetype/digitalCapture" ) );
	}

	public function test_exif_software_generator_is_found_case_insensitively(): void {
		$this->assertSame(
			array(
				array(
					'type'  => 'generator',
					'value' => 'Midjourney',
				),
			),
			Ai_Signals::detect( '', 'midjourney v7' )
		);
	}

	public function test_xmp_creator_tool_generator_is_found_in_both_forms(): void {
		$this->assertSame( 'Adobe Firefly', Ai_Signals::detect( '<rdf:Description xmp:CreatorTool="Adobe Firefly 3"/>' )[0]['value'] );
		$this->assertSame( 'ComfyUI', Ai_Signals::detect( '<xmp:CreatorTool>ComfyUI</xmp:CreatorTool>' )[0]['value'] );
	}

	public function test_non_ascii_generator_name_is_found(): void {
		$this->assertSame( 'DALL·E', Ai_Signals::detect( '', 'DALL·E 3' )[0]['value'] );
	}

	public function test_generator_in_non_utf8_software_field_is_still_found(): void {
		// Older EXIF writers use Latin-1. A /u pattern fails outright on that.
		$this->assertSame( 'Midjourney', Ai_Signals::detect( '', "Midjourney \xA9 2026" )[0]['value'] );
	}

	public function test_generator_names_outside_software_fields_are_ignored(): void {
		$this->assertSame( array(), Ai_Signals::detect( '<dc:description>Firefly cast photo, styled like Midjourney</dc:description>', 'Adobe Photoshop 26.1' ) );
	}

	public function test_generator_must_be_a_whole_word(): void {
		$this->assertSame( array(), Ai_Signals::detect( '', 'Fluxion Imagenator 2' ) );
	}

	public function test_png_text_keywords_are_found(): void {
		$bytes = $this->png(
			array(
				array( 'tEXt', "parameters\0a cat, Steps: 20" ),
				array( 'iTXt', "workflow\0\0\0\0\0{}" ),
				array( 'tEXt', "Comment\0hello" ),
			)
		);
		$this->assertSame(
			array(
				array(
					'type'  => 'png_text',
					'value' => 'parameters',
				),
				array(
					'type'  => 'png_text',
					'value' => 'workflow',
				),
			),
			Ai_Signals::detect( $bytes )
		);
	}

	public function test_png_keywords_outside_a_png_are_ignored(): void {
		$this->assertSame( array(), Ai_Signals::detect( "\xFF\xD8tEXtparameters\0x" ) );
	}

	public function test_truncated_png_is_safe(): void {
		$bytes = substr( $this->png( array( array( 'tEXt', "parameters\0x" ) ) ), 0, 30 );
		$this->assertSame( array(), Ai_Signals::detect( $bytes ) );
		// Declared length far past the end.
		$this->assertSame( array(), Ai_Signals::detect( "\x89PNG\r\n\x1a\n\xFF\xFF\xFF\xFFtEXt" ) );
	}

	public function test_duplicates_are_collapsed(): void {
		$uri = 'digitalsourcetype/trainedAlgorithmicMedia';
		$this->assertCount( 1, Ai_Signals::detect( $uri . ' ' . $uri ) );
	}

	public function test_signals_are_ordered_source_generator_png(): void {
		$bytes = $this->png( array( array( 'tEXt', "parameters\0x" ), array( 'iTXt', 'XML:com.adobe.xmp' . "\0\0\0\0\0" . '<xmp:CreatorTool>ComfyUI</xmp:CreatorTool> digitalsourcetype/trainedAlgorithmicMedia' ) ) );
		$this->assertSame( array( 'source_type', 'generator', 'png_text' ), array_column( Ai_Signals::detect( $bytes ), 'type' ) );
	}

	public function test_plain_photo_has_no_signals(): void {
		$this->assertSame( array(), Ai_Signals::detect( "\xFF\xD8\xFF\xE1Exif\0\0", 'Canon EOS R5' ) );
	}

	public function test_summary_reads_as_one_line(): void {
		$this->assertSame(
			'AI source type: trainedAlgorithmicMedia · Generator: Midjourney',
			Ai_Signals::summary(
				array(
					array(
						'type'  => 'source_type',
						'value' => 'trainedAlgorithmicMedia',
					),
					array(
						'type'  => 'generator',
						'value' => 'Midjourney',
					),
				)
			)
		);
		$this->assertSame(
			'PNG text: parameters',
			Ai_Signals::summary(
				array(
					array(
						'type'  => 'png_text',
						'value' => 'parameters',
					),
				)
			)
		);
		$this->assertSame( '', Ai_Signals::summary( array() ) );
	}

	public function test_ambiguous_generator_name_inside_a_field_is_ignored(): void {
		// Runway, FLUX, Gemini and the like are ordinary words too; only a
		// field that starts with one names the tool.
		$this->assertSame( array(), Ai_Signals::detect( '', 'Lightroom Classic (Runway preset)' ) );
		$this->assertSame( array(), Ai_Signals::detect( '<xmp:CreatorTool>Capture One for Gemini Studios</xmp:CreatorTool>' ) );
	}

	public function test_ambiguous_generator_name_leading_a_field_is_found(): void {
		$this->assertSame( 'FLUX', Ai_Signals::detect( '', 'FLUX.1 [dev]' )[0]['value'] );
		$this->assertSame( 'Google Imagen', Ai_Signals::detect( '', 'Google Imagen 3' )[0]['value'] );
	}

	public function test_creator_tool_with_another_namespace_prefix_is_found(): void {
		$this->assertSame( 'Midjourney', Ai_Signals::detect( '<rdf:Description xap:CreatorTool="Midjourney"/>' )[0]['value'] );
	}

	public function test_exif_software_in_a_png_exif_chunk_is_found(): void {
		$bytes = $this->png( array( array( 'eXIf', $this->tiff( 'Midjourney v7' ) ) ) );
		$this->assertSame( 'Midjourney', Ai_Signals::detect( $bytes )[0]['value'] );
	}

	public function test_exif_software_in_a_webp_exif_chunk_is_found(): void {
		$exif  = $this->tiff( 'Adobe Firefly' );
		$body  = 'WEBPVP8 ' . pack( 'V', 2 ) . "\0\0" . 'EXIF' . pack( 'V', strlen( $exif ) ) . $exif;
		$bytes = 'RIFF' . pack( 'V', strlen( $body ) ) . $body;
		$this->assertSame( 'Adobe Firefly', Ai_Signals::detect( $bytes )[0]['value'] );
	}

	public function test_png_metadata_skips_image_data_to_reach_late_text(): void {
		$bytes = $this->png( array( array( 'IDAT', str_repeat( 'x', Ai_Signals::READ_LIMIT + 1024 ) ), array( 'tEXt', "parameters\0a cat" ) ) );
		$read  = static fn( int $offset, int $length ): string => (string) substr( $bytes, $offset, $length );
		$meta  = Ai_Signals::png_metadata( $read, strlen( $bytes ) );

		$this->assertLessThan( 1024, strlen( $meta ) );
		$this->assertSame( 'parameters', Ai_Signals::detect( $meta )[0]['value'] );
	}

	public function test_png_metadata_of_a_non_png_is_empty(): void {
		$read = static fn( int $offset, int $length ): string => (string) substr( "\xFF\xD8\xFF", $offset, $length );
		$this->assertSame( '', Ai_Signals::png_metadata( $read, 3 ) );
	}
}
