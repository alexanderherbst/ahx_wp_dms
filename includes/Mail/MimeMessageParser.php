<?php
/**
 * Minimal, dependency-free MIME (RFC 822/2045) message parser.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

use AHX\DMS\Indexing\PlainTextExtractor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses raw e-mail messages into headers, text bodies and attachments.
 */
final class MimeMessageParser {

	/**
	 * Parses a raw message.
	 *
	 * @param string $raw Raw RFC 822 message.
	 * @return array{
	 *   headers: array<string, string>,
	 *   subject: string,
	 *   from: string,
	 *   to: string,
	 *   date: string,
	 *   text: string,
	 *   html: string,
	 *   attachments: array<int, array{filename: string, mime: string, content: string}>
	 * }
	 */
	public function parse( string $raw ): array {
		list( $header_block, $body ) = $this->split_headers_body( $raw );
		$headers                     = $this->parse_headers( $header_block );

		$result = array(
			'headers'     => $headers,
			'subject'     => $this->decode_header( $headers['subject'] ?? '' ),
			'from'        => $this->decode_header( $headers['from'] ?? '' ),
			'to'          => $this->decode_header( $headers['to'] ?? '' ),
			'date'        => $headers['date'] ?? '',
			'text'        => '',
			'html'        => '',
			'attachments' => array(),
		);

		$this->walk_part( $headers, $body, $result );

		return $result;
	}

	/**
	 * Processes a MIME part recursively.
	 *
	 * @param array<string, string> $headers Part headers.
	 * @param string                $body    Part body (still transfer-encoded).
	 * @param array<string, mixed>  $result  Aggregated result (by reference).
	 */
	private function walk_part( array $headers, string $body, array &$result ): void {
		$content_type = $this->parse_content_type( $headers['content-type'] ?? 'text/plain; charset=us-ascii' );
		$type         = $content_type['type'];

		if ( 0 === strpos( $type, 'multipart/' ) && '' !== $content_type['boundary'] ) {
			foreach ( $this->split_multipart( $body, $content_type['boundary'] ) as $part_raw ) {
				list( $part_header_block, $part_body ) = $this->split_headers_body( $part_raw );
				$part_headers                          = $this->parse_headers( $part_header_block );
				$this->walk_part( $part_headers, $part_body, $result );
			}
			return;
		}

		$decoded     = $this->decode_body( $body, $headers['content-transfer-encoding'] ?? '' );
		$disposition = strtolower( $headers['content-disposition'] ?? '' );
		$filename    = $this->extract_filename( $headers );

		$is_attachment = ( 0 === strpos( $disposition, 'attachment' ) ) || ( '' !== $filename && 0 !== strpos( $type, 'text/' ) );

		if ( $is_attachment ) {
			$result['attachments'][] = array(
				'filename' => '' !== $filename ? $filename : 'attachment.bin',
				'mime'     => $type,
				'content'  => $decoded,
			);
			return;
		}

		if ( 'text/plain' === $type ) {
			$result['text'] .= ( '' !== $result['text'] ? "\n" : '' ) . $this->to_utf8( $decoded, $content_type['charset'] );
			return;
		}
		if ( 'text/html' === $type ) {
			$result['html'] .= $this->to_utf8( $decoded, $content_type['charset'] );
			return;
		}
		if ( 'message/rfc822' === $type ) {
			$nested          = $this->parse( $decoded );
			$result['text'] .= ( '' !== $result['text'] ? "\n" : '' ) . $nested['text'];
			foreach ( $nested['attachments'] as $attachment ) {
				$result['attachments'][] = $attachment;
			}
			return;
		}
		// Unknown non-text leaf part with a name: treat as attachment.
		if ( '' !== $filename ) {
			$result['attachments'][] = array(
				'filename' => $filename,
				'mime'     => $type,
				'content'  => $decoded,
			);
		}
	}

	/**
	 * Splits a raw message into header block and body.
	 *
	 * @param string $raw Raw part.
	 * @return array{0: string, 1: string}
	 */
	private function split_headers_body( string $raw ): array {
		$raw = ltrim( $raw, "\r\n" );
		$pos = strpos( $raw, "\r\n\r\n" );
		$len = 4;
		if ( false === $pos ) {
			$pos = strpos( $raw, "\n\n" );
			$len = 2;
		}
		if ( false === $pos ) {
			return array( $raw, '' );
		}
		return array( substr( $raw, 0, $pos ), substr( $raw, $pos + $len ) );
	}

	/**
	 * Parses and unfolds a header block.
	 *
	 * @param string $block Header block.
	 * @return array<string, string> Lowercase header name => value.
	 */
	private function parse_headers( string $block ): array {
		$block   = (string) preg_replace( "/\r\n[ \t]+|\n[ \t]+/", ' ', $block );
		$headers = array();
		foreach ( preg_split( "/\r\n|\n/", $block ) as $line ) {
			$pos = strpos( $line, ':' );
			if ( false === $pos ) {
				continue;
			}
			$name  = strtolower( trim( substr( $line, 0, $pos ) ) );
			$value = trim( substr( $line, $pos + 1 ) );
			if ( isset( $headers[ $name ] ) ) {
				$headers[ $name ] .= ', ' . $value;
			} else {
				$headers[ $name ] = $value;
			}
		}
		return $headers;
	}

	/**
	 * Parses a Content-Type header.
	 *
	 * @param string $value Header value.
	 * @return array{type: string, charset: string, boundary: string}
	 */
	private function parse_content_type( string $value ): array {
		$parts = explode( ';', $value );
		$type  = strtolower( trim( (string) array_shift( $parts ) ) );
		$attrs = array(
			'charset'  => 'utf-8',
			'boundary' => '',
		);
		foreach ( $parts as $part ) {
			if ( preg_match( '/^\s*(charset|boundary)\s*=\s*"?([^";]+)"?\s*$/i', $part, $m ) ) {
				$attrs[ strtolower( $m[1] ) ] = trim( $m[2] );
			}
		}
		return array(
			'type'     => '' !== $type ? $type : 'text/plain',
			'charset'  => $attrs['charset'],
			'boundary' => $attrs['boundary'],
		);
	}

	/**
	 * Splits a multipart body into its parts.
	 *
	 * @param string $body     Multipart body.
	 * @param string $boundary Boundary token.
	 * @return string[]
	 */
	private function split_multipart( string $body, string $boundary ): array {
		$marker   = '--' . $boundary;
		$segments = explode( $marker, $body );
		// First segment is the preamble, last segment after "--" is the epilogue.
		array_shift( $segments );
		$parts = array();
		foreach ( $segments as $segment ) {
			if ( 0 === strpos( $segment, '--' ) ) {
				break;
			}
			$parts[] = $segment;
		}
		return $parts;
	}

	/**
	 * Decodes a transfer-encoded body.
	 *
	 * @param string $body     Encoded body.
	 * @param string $encoding Content-Transfer-Encoding value.
	 */
	private function decode_body( string $body, string $encoding ): string {
		switch ( strtolower( trim( $encoding ) ) ) {
			case 'base64':
				$decoded = base64_decode( (string) preg_replace( '/\s+/', '', $body ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Standard MIME transfer decoding, not obfuscation.
				return false === $decoded ? '' : $decoded;
			case 'quoted-printable':
				return quoted_printable_decode( $body );
			default:
				return $body;
		}
	}

	/**
	 * Decodes RFC 2047 encoded words in a header value.
	 *
	 * @param string $value Header value.
	 */
	public function decode_header( string $value ): string {
		if ( false === strpos( $value, '=?' ) ) {
			return $value;
		}
		if ( function_exists( 'iconv_mime_decode' ) ) {
			$decoded = @iconv_mime_decode( $value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- iconv warns on malformed input; fallback below.
			if ( false !== $decoded ) {
				return $decoded;
			}
		}
		return (string) preg_replace_callback(
			'/=\?([^?]+)\?([BbQq])\?([^?]*)\?=/',
			function ( array $m ): string {
				$charset = $m[1];
				$payload = 'B' === strtoupper( $m[2] )
					? (string) base64_decode( $m[3], false ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Standard MIME header decoding.
					: quoted_printable_decode( str_replace( '_', ' ', $m[3] ) );
				return $this->to_utf8( $payload, $charset );
			},
			$value
		);
	}

	/**
	 * Extracts a file name from Content-Disposition or Content-Type.
	 *
	 * @param array<string, string> $headers Part headers.
	 */
	private function extract_filename( array $headers ): string {
		foreach ( array( 'content-disposition', 'content-type' ) as $header ) {
			$value = $headers[ $header ] ?? '';
			if ( preg_match( '/(?:filename|name)\s*=\s*"?([^";]+)"?/i', $value, $m ) ) {
				return sanitize_file_name( $this->decode_header( trim( $m[1] ) ) );
			}
		}
		return '';
	}

	/**
	 * Converts text in a given charset to UTF-8.
	 *
	 * @param string $text    Raw text.
	 * @param string $charset Source charset.
	 */
	private function to_utf8( string $text, string $charset ): string {
		$charset = strtoupper( trim( $charset ) );
		if ( '' === $charset || 'UTF-8' === $charset ) {
			return PlainTextExtractor::to_utf8( $text );
		}
		if ( function_exists( 'mb_convert_encoding' ) && in_array( $charset, array_map( 'strtoupper', mb_list_encodings() ), true ) ) {
			return (string) mb_convert_encoding( $text, 'UTF-8', $charset );
		}
		return PlainTextExtractor::to_utf8( $text );
	}
}
