<?php
/**
 * Name: AI Signals
 * Description: Evidence of AI generation in an uploaded file's own metadata.
 *
 * Pure: bytes and the EXIF Software string in, a list of signals out. Nothing
 * here guesses from pixels, and nothing leaves the site.
 *
 * Three kinds of signal:
 *
 * - source_type: the IPTC digital source type says the image was made, or
 *   partly made, by a trained algorithm. It lives in XMP, and C2PA manifests
 *   carry the same IPTC URI as a plain text string, so one search finds both.
 *   A C2PA manifest by itself is not a signal: cameras sign photos too.
 * - generator:   a known generator named in EXIF Software or XMP CreatorTool.
 *   Only those two fields are read. Captions mention "Firefly" (the show).
 *   EXIF is read here from PNG eXIf and WebP EXIF chunks; JPEG and TIFF
 *   Software comes from exif_read_data() and is passed in.
 * - png_text:    the PNG text chunks Stable Diffusion front ends write.
 *
 * @package LWTV
 */

namespace LWTV\Media\Build;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Ai_Signals {

	/**
	 * How much of the file the upload check reads, in bytes. Metadata sits at
	 * the front of the formats we see; a signal past this point is missed.
	 */
	const READ_LIMIT = 4194304;

	/**
	 * IPTC digital source types that mean AI made all or part of the image.
	 */
	const SOURCE_TYPES = array( 'trainedAlgorithmicMedia', 'compositeWithTrainedAlgorithmicMedia' );

	/**
	 * Generator names, matched as whole words in the software fields only.
	 */
	const GENERATORS = array( 'Midjourney', 'DALL-E', 'DALL·E', 'OpenAI', 'ChatGPT', 'Adobe Firefly', 'Stable Diffusion', 'ComfyUI', 'Automatic1111', 'InvokeAI', 'Google Imagen', 'Google Gemini', 'Ideogram', 'NovelAI' );

	/**
	 * Generator names that are also ordinary words or other products. These
	 * count only when they start the field, where a tool writes its own name.
	 */
	const LEADING_GENERATORS = array( 'Imagen', 'Gemini', 'Leonardo', 'FLUX', 'Krea', 'Runway' );

	/**
	 * Most metadata png_metadata() collects, in bytes. Text chunks are small;
	 * this only stops a hostile file from making the check read forever.
	 */
	const METADATA_LIMIT = 1048576;

	/**
	 * PNG text-chunk keywords written by AI front ends, matched exactly.
	 */
	const PNG_KEYWORDS = array( 'parameters', 'prompt', 'workflow', 'sd-metadata', 'invokeai_metadata', 'Dream' );

	/**
	 * Every signal in a file.
	 *
	 * @param  string $bytes         The file's bytes, or the first READ_LIMIT of them.
	 * @param  string $exif_software EXIF Software, when the format has EXIF.
	 * @return list<array{type: string, value: string}> Source types, then generators, then PNG text, without repeats.
	 */
	public static function detect( string $bytes, string $exif_software = '' ): array {
		if ( '' === $exif_software ) {
			$exif_software = self::embedded_software( $bytes );
		}

		$signals = array_merge(
			self::source_types( $bytes ),
			self::generators( $bytes, $exif_software ),
			self::png_keywords( $bytes )
		);

		$unique = array();
		foreach ( $signals as $signal ) {
			$unique[ $signal['type'] . '|' . $signal['value'] ] = $signal;
		}

		return array_values( $unique );
	}

	/**
	 * One line of human text for a list of signals: '' for none.
	 *
	 * @param  array $signals As detect() returns them.
	 * @return string
	 */
	public static function summary( array $signals ): string {
		$labels = array(
			'source_type' => 'AI source type',
			'generator'   => 'Generator',
			'png_text'    => 'PNG text',
		);

		$parts = array();
		foreach ( $signals as $signal ) {
			$type    = (string) ( $signal['type'] ?? '' );
			$parts[] = ( $labels[ $type ] ?? $type ) . ': ' . (string) ( $signal['value'] ?? '' );
		}

		return implode( ' · ', $parts );
	}

	/**
	 * IPTC digital source types naming AI.
	 *
	 * @param  string $bytes File bytes.
	 * @return list<array{type: string, value: string}>
	 */
	private static function source_types( string $bytes ): array {
		$pattern = '#digitalsourcetype/(' . implode( '|', self::SOURCE_TYPES ) . ')\b#i';

		if ( ! preg_match_all( $pattern, $bytes, $matches ) ) {
			return array();
		}

		$found = array();
		foreach ( $matches[1] as $match ) {
			foreach ( self::SOURCE_TYPES as $type ) {
				if ( 0 === strcasecmp( $type, $match ) ) {
					$found[] = array(
						'type'  => 'source_type',
						'value' => $type,
					);
				}
			}
		}

		return $found;
	}

	/**
	 * Known generators named in EXIF Software or XMP CreatorTool.
	 *
	 * @param  string $bytes         File bytes, searched for XMP CreatorTool.
	 * @param  string $exif_software EXIF Software.
	 * @return list<array{type: string, value: string}>
	 */
	private static function generators( string $bytes, string $exif_software ): array {
		$fields = array( $exif_software );

		// Attribute form, xmp:CreatorTool="...", and element form, <xmp:CreatorTool>...</xmp:CreatorTool>.
		// The prefix is whatever the writer bound the XMP namespace to: usually xmp, xap in older files.
		if ( preg_match_all( '#[\w-]+:CreatorTool\s*=\s*"([^"]*)"|<([\w-]+):CreatorTool>([^<]*)</\2:CreatorTool>#i', $bytes, $matches ) ) {
			$fields = array_merge( $fields, $matches[1], $matches[3] );
		}

		// The /u pattern below fails outright on invalid UTF-8 (older EXIF
		// writers use Latin-1), so replace the bytes that aren't valid UTF-8
		// with U+FFFD. ENT_SUBSTITUTE does that in core PHP, no mbstring needed.
		$fields = array_map(
			static function ( $field ): string {
				$field = (string) $field;
				return preg_match( '//u', $field ) ? $field : htmlspecialchars_decode( htmlspecialchars( $field, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' ), ENT_NOQUOTES );
			},
			$fields
		);
		$fields = array_filter( $fields, static fn( string $field ): bool => '' !== $field );
		$found  = array();

		$patterns = array();
		foreach ( self::GENERATORS as $generator ) {
			// Lookarounds rather than \b: \b misreads the edges of a non-ASCII name like DALL·E.
			$patterns[ $generator ] = '/(?<![\p{L}\p{N}])' . preg_quote( $generator, '/' ) . '(?![\p{L}\p{N}])/iu';
		}
		foreach ( self::LEADING_GENERATORS as $generator ) {
			$patterns[ $generator ] = '/^\s*' . preg_quote( $generator, '/' ) . '(?![\p{L}\p{N}])/iu';
		}

		foreach ( $patterns as $generator => $pattern ) {
			foreach ( $fields as $field ) {
				if ( preg_match( $pattern, $field ) ) {
					$found[] = array(
						'type'  => 'generator',
						'value' => $generator,
					);
					break;
				}
			}
		}

		return $found;
	}

	/**
	 * AI front-end keywords in a PNG's text chunks.
	 *
	 * Walks the chunks from the signature; stops at IEND or at a chunk whose
	 * declared length runs past the end, so a truncated file is just quiet.
	 * CRCs are not checked.
	 *
	 * @param  string $bytes File bytes.
	 * @return list<array{type: string, value: string}>
	 */
	private static function png_keywords( string $bytes ): array {
		if ( "\x89PNG\r\n\x1a\n" !== substr( $bytes, 0, 8 ) ) {
			return array();
		}

		$found  = array();
		$offset = 8;
		$total  = strlen( $bytes );

		while ( $offset + 8 <= $total ) {
			$length = unpack( 'N', substr( $bytes, $offset, 4 ) )[1];
			$type   = substr( $bytes, $offset + 4, 4 );

			if ( $length > $total - $offset - 12 ) {
				break;
			}

			if ( in_array( $type, array( 'tEXt', 'iTXt', 'zTXt' ), true ) ) {
				$data    = substr( $bytes, $offset + 8, $length );
				$keyword = strstr( $data, "\0", true );
				$keyword = ( false === $keyword ) ? $data : $keyword;

				if ( in_array( $keyword, self::PNG_KEYWORDS, true ) ) {
					$found[] = array(
						'type'  => 'png_text',
						'value' => $keyword,
					);
				}
			}

			if ( 'IEND' === $type ) {
				break;
			}

			$offset += 12 + $length;
		}

		return $found;
	}

	/**
	 * A PNG's signature and every chunk except image data, read through
	 * $read so a large file never has to sit in memory.
	 *
	 * Text chunks can come after the image data, past READ_LIMIT. This walks
	 * the chunk headers and skips IDAT, so they are still found. Stops at
	 * IEND, at a chunk that runs past the end, or at METADATA_LIMIT.
	 *
	 * @param  callable(int, int): string $read Bytes at an offset, up to a length.
	 * @param  int                        $size The file's size in bytes.
	 * @return string The collected PNG bytes, or '' for a file that isn't a PNG.
	 */
	public static function png_metadata( callable $read, int $size ): string {
		$signature = "\x89PNG\r\n\x1a\n";

		if ( $signature !== $read( 0, 8 ) ) {
			return '';
		}

		$out    = $signature;
		$offset = 8;
		$kept   = 8;

		while ( $offset + 8 <= $size && $kept < self::METADATA_LIMIT ) {
			$header = $read( $offset, 8 );
			if ( 8 !== strlen( $header ) ) {
				break;
			}

			$length = unpack( 'N', substr( $header, 0, 4 ) )[1];
			$type   = substr( $header, 4, 4 );

			if ( $length > $size - $offset - 12 ) {
				break;
			}

			if ( 'IDAT' !== $type ) {
				$chunk = $header . $read( $offset + 8, min( $length + 4, self::METADATA_LIMIT ) );
				$out  .= $chunk;
				$kept += strlen( $chunk );
			}

			if ( 'IEND' === $type ) {
				break;
			}

			$offset += 12 + $length;
		}

		return $out;
	}

	/**
	 * EXIF Software from a PNG eXIf chunk or a WebP EXIF chunk.
	 *
	 * @param  string $bytes File bytes.
	 * @return string Software, or '' when there is none.
	 */
	private static function embedded_software( string $bytes ): string {
		$tiff = '';

		if ( "\x89PNG\r\n\x1a\n" === substr( $bytes, 0, 8 ) ) {
			$tiff = self::png_chunk( $bytes, 'eXIf' );
		} elseif ( 'RIFF' === substr( $bytes, 0, 4 ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
			$tiff = self::webp_chunk( $bytes, 'EXIF' );
		}

		// Some writers keep the JPEG-style "Exif\0\0" header in front.
		if ( "Exif\0\0" === substr( $tiff, 0, 6 ) ) {
			$tiff = substr( $tiff, 6 );
		}

		return '' === $tiff ? '' : self::tiff_software( $tiff );
	}

	/**
	 * The data of the first PNG chunk of a type.
	 *
	 * @param  string $bytes PNG bytes.
	 * @param  string $want  Chunk type.
	 * @return string
	 */
	private static function png_chunk( string $bytes, string $want ): string {
		$offset = 8;
		$total  = strlen( $bytes );

		while ( $offset + 8 <= $total ) {
			$length = unpack( 'N', substr( $bytes, $offset, 4 ) )[1];
			$type   = substr( $bytes, $offset + 4, 4 );

			if ( $length > $total - $offset - 12 || 'IEND' === $type ) {
				break;
			}
			if ( $want === $type ) {
				return substr( $bytes, $offset + 8, $length );
			}

			$offset += 12 + $length;
		}

		return '';
	}

	/**
	 * The data of the first WebP (RIFF) chunk of a type.
	 *
	 * @param  string $bytes WebP bytes.
	 * @param  string $want  Chunk FourCC.
	 * @return string
	 */
	private static function webp_chunk( string $bytes, string $want ): string {
		$offset = 12;
		$total  = strlen( $bytes );

		while ( $offset + 8 <= $total ) {
			$length = unpack( 'V', substr( $bytes, $offset + 4, 4 ) )[1];
			$type   = substr( $bytes, $offset, 4 );

			if ( $length > $total - $offset - 8 ) {
				break;
			}
			if ( $want === $type ) {
				return substr( $bytes, $offset + 8, $length );
			}

			// RIFF chunks are padded to an even length.
			$offset += 8 + $length + ( $length % 2 );
		}

		return '';
	}

	/**
	 * The Software tag (0x0131) from IFD0 of a TIFF block.
	 *
	 * @param  string $tiff TIFF bytes, starting at the byte-order mark.
	 * @return string
	 */
	private static function tiff_software( string $tiff ): string {
		$order = substr( $tiff, 0, 2 );
		if ( 'II' !== $order && 'MM' !== $order ) {
			return '';
		}

		$short = 'II' === $order ? 'v' : 'n';
		$long  = 'II' === $order ? 'V' : 'N';
		$total = strlen( $tiff );

		if ( $total < 8 ) {
			return '';
		}

		$ifd = unpack( $long, substr( $tiff, 4, 4 ) )[1];
		if ( $ifd + 2 > $total ) {
			return '';
		}

		$count = unpack( $short, substr( $tiff, $ifd, 2 ) )[1];

		for ( $i = 0; $i < $count; $i++ ) {
			$entry = $ifd + 2 + ( 12 * $i );
			if ( $entry + 12 > $total ) {
				break;
			}

			$tag = unpack( $short, substr( $tiff, $entry, 2 ) )[1];
			if ( 0x0131 !== $tag ) {
				continue;
			}

			$length = unpack( $long, substr( $tiff, $entry + 4, 4 ) )[1];
			// Four bytes or fewer sit in the entry itself; longer values sit at an offset.
			$start = $length <= 4 ? $entry + 8 : unpack( $long, substr( $tiff, $entry + 8, 4 ) )[1];

			if ( $start + $length > $total ) {
				return '';
			}

			return rtrim( substr( $tiff, $start, $length ), "\0" );
		}

		return '';
	}
}
