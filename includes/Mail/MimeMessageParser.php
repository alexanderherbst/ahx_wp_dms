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

	private const MAX_NESTING_DEPTH = 32;

	/**
	 * Extracts display fields from a header-only response.
	 *
	 * @param string $raw Header block.
	 * @return array{subject: string, from: string, date: string}
	 */
	public function summary_headers( string $raw ): array {
		$headers = $this->parse_headers( $raw );
		return array(
			'subject' => $this->summary_value( $this->decode_header( $headers['subject'] ?? '' ) ),
			'from'    => $this->summary_value( $this->decode_header( $headers['from'] ?? '' ) ),
			'date'    => $this->summary_value( $headers['date'] ?? '' ),
		);
	}

	/**
	 * Keeps addresses intact while removing control characters and invalid UTF-8.
	 *
	 * @param string $value Header value.
	 */
	private function summary_value( string $value ): string {
		return trim( (string) preg_replace( '/[\x00-\x1f\x7f]/', ' ', wp_check_invalid_utf8( $value ) ) );
	}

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
	 *   errors: string[],
	 *   attachments: array<int, array{filename: string, mime: string, content: string}>
	 * }
	 */
	public function parse( string $raw ): array {
		return $this->parse_message( $raw, 0, true );
	}

	/**
	 * Parses a message without retaining decoded attachment contents.
	 *
	 * Attachment bodies are still decoded to detect transfer-encoding errors.
	 *
	 * @param string $raw Raw RFC 822 message.
	 * @return array<string, mixed>
	 */
	public function parse_for_preview( string $raw ): array {
		return $this->parse_message( $raw, 0, false );
	}

	/**
	 * Parses a message while preserving the nesting limit across embedded messages.
	 *
	 * @param string $raw                Raw RFC 822 message.
	 * @param int    $depth              Current nesting depth.
	 * @param bool   $retain_attachments Whether to retain decoded attachment contents.
	 * @return array<string, mixed>
	 */
	private function parse_message( string $raw, int $depth, bool $retain_attachments ): array {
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
			'errors'      => array(),
			'attachments' => array(),
		);

		if ( false === strpos( $raw, "\r\n\r\n" ) && false === strpos( $raw, "\n\n" ) ) {
			$result['errors'][] = 'message_headers';
			return $result;
		}
		$this->walk_part( $headers, $body, $result, $depth, $retain_attachments );

		return $result;
	}

	/**
	 * Processes a MIME part recursively.
	 *
	 * @param array<string, string> $headers Part headers.
	 * @param string                $body    Part body (still transfer-encoded).
	 * @param array<string, mixed>  $result  Aggregated result (by reference).
	 * @param int                   $depth Current nesting depth.
	 * @param bool                  $retain_attachments Whether to retain decoded attachment contents.
	 */
	private function walk_part( array $headers, string $body, array &$result, int $depth, bool $retain_attachments ): void {
		if ( $depth > self::MAX_NESTING_DEPTH ) {
			$result['errors'][] = 'mime_depth';
			return;
		}
		$content_type = $this->parse_content_type( $headers['content-type'] ?? 'text/plain; charset=us-ascii' );
		$type         = $content_type['type'];

		if ( 0 === strpos( $type, 'multipart/' ) ) {
			if ( '' === $content_type['boundary'] || ! preg_match( '~^--' . preg_quote( $content_type['boundary'], '~' ) . '--[ \t]*\r?$~m', $body ) ) {
				$result['errors'][] = 'multipart_boundary';
				return;
			}
			$parts = $this->split_multipart( $body, $content_type['boundary'] );
			if ( array() === $parts ) {
				$result['errors'][] = 'multipart_boundary';
				return;
			}
			foreach ( $parts as $part_raw ) {
				if ( false === strpos( $part_raw, "\r\n\r\n" ) && false === strpos( $part_raw, "\n\n" ) ) {
					$result['errors'][] = 'part_headers';
					continue;
				}
				list( $part_header_block, $part_body ) = $this->split_headers_body( $part_raw );
				$part_headers                          = $this->parse_headers( $part_header_block );
				$this->walk_part( $part_headers, $part_body, $result, $depth + 1, $retain_attachments );
			}
			return;
		}

		$decoded = $this->decode_body( $body, $headers['content-transfer-encoding'] ?? '' );
		if ( false === $decoded ) {
			$result['errors'][] = 'transfer_encoding';
			return;
		}
		$disposition = strtolower( $headers['content-disposition'] ?? '' );
		$filename    = $this->extract_filename( $headers );
		if ( false === $filename ) {
			$result['errors'][] = 'extended_filename';
			return;
		}

		$is_attachment = ( 0 === strpos( $disposition, 'attachment' ) ) || '' !== $filename;

		if ( $is_attachment ) {
			$result['attachments'][] = array(
				'filename' => '' !== $filename ? $filename : 'attachment.bin',
				'mime'     => $type,
				'content'  => $retain_attachments ? $decoded : '',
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
			$nested           = $this->parse_message( $decoded, $depth + 1, $retain_attachments );
			$result['text']  .= ( '' !== $result['text'] ? "\n" : '' ) . $nested['text'];
			$result['errors'] = array_merge( $result['errors'], $nested['errors'] );
			foreach ( $nested['attachments'] as $attachment ) {
				$result['attachments'][] = $attachment;
			}
			return;
		}
		$result['errors'][] = 'unnamed_part';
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
		$pattern = '~^--' . preg_quote( $boundary, '~' ) . '(--)?[ \t]*\r?$~m';
		preg_match_all( $pattern, $body, $matches, PREG_OFFSET_CAPTURE );
		$markers = $matches[0];
		$parts   = array();
		$count   = count( $markers );
		for ( $i = 0; $i + 1 < $count; ++$i ) {
			if ( isset( $matches[1][ $i ] ) && '--' === $matches[1][ $i ][0] ) {
				break;
			}
			$start = $markers[ $i ][1] + strlen( $markers[ $i ][0] );
			$end   = $markers[ $i + 1 ][1];
			$part  = substr( $body, $start, $end - $start );
			if ( str_ends_with( $part, "\r\n" ) ) {
				$part = substr( $part, 0, -2 );
			} elseif ( str_ends_with( $part, "\n" ) ) {
				$part = substr( $part, 0, -1 );
			}
			$parts[] = $part;
		}
		return $parts;
	}

	/**
	 * Decodes a transfer-encoded body.
	 *
	 * @param string $body     Encoded body.
	 * @param string $encoding Content-Transfer-Encoding value.
	 * @return string|false
	 */
	private function decode_body( string $body, string $encoding ) {
		switch ( strtolower( trim( $encoding ) ) ) {
			case 'base64':
				return base64_decode( (string) preg_replace( '/\s+/', '', $body ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Standard MIME transfer decoding.
			case 'quoted-printable':
				return quoted_printable_decode( $body );
			case '':
			case '7bit':
			case '8bit':
			case 'binary':
				return $body;
			default:
				return false;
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
	 * @return string|false Filename or false for an unsupported or malformed extended parameter.
	 */
	private function extract_filename( array $headers ) {
		$extended       = null;
		$extended_value = null;
		foreach ( array( 'content-disposition', 'content-type' ) as $header ) {
			$value = $headers[ $header ] ?? '';
			if ( ! preg_match( '/(?:filename|name)\s*\*/i', $value ) ) {
				continue;
			}
			$decoded = $this->decode_extended_filename( $value );
			if ( false === $decoded ) {
				return false;
			}
			if ( 1 !== preg_match( '//u', $decoded ) || preg_match( '/[\x00-\x1f\x7f]/', $decoded ) ) {
				return false;
			}
			$name = sanitize_file_name( $decoded );
			if ( '' === $name || ( null !== $extended_value && $extended_value !== $decoded ) ) {
				return false;
			}
			$extended       = $name;
			$extended_value = $decoded;
		}
		if ( null !== $extended ) {
			return $extended;
		}
		foreach ( array( 'content-disposition', 'content-type' ) as $header ) {
			$value = $headers[ $header ] ?? '';
			if ( preg_match( '/(?:filename|name)\s*=\s*"?([^";]+)"?/i', $value, $m ) ) {
				return sanitize_file_name( $this->decode_header( trim( $m[1] ) ) );
			}
		}
		return '';
	}

	/**
	 * Decodes a single extended parameter or a contiguous continuation.
	 *
	 * @param string $value MIME header value.
	 * @return string|false Decoded bytes or false for ambiguous or unsupported parameters.
	 */
	private function decode_extended_filename( string $value ) {
		$parts = $this->split_parameters( $value );
		if ( false === $parts ) {
			return false;
		}
		$segments = array();
		$kind     = null;
		$single   = false;
		foreach ( $parts as $part ) {
			if ( ! preg_match( '/^\s*(?:filename|name)\s*\*/i', $part ) ) {
				continue;
			}
			if ( ! preg_match( '/^\s*(filename|name)\s*\*(?:(0|[1-9][0-9]{0,2})(\*)?)?\s*=\s*(.*?)\s*$/i', $part, $match ) ) {
				return false;
			}
			$attribute = strtolower( $match[1] );
			if ( null !== $kind && $kind !== $attribute ) {
				return false;
			}
			$kind       = $attribute;
			$is_single  = '' === $match[2];
			$index      = $is_single ? 0 : (int) $match[2];
			$is_encoded = $is_single || '*' === $match[3];
			if ( $index > 255 || isset( $segments[ $index ] ) || ( $is_single && $segments ) || ( ! $is_single && $single ) ) {
				return false;
			}
			$parameter = $this->parameter_value( $match[4] );
			if ( false === $parameter ) {
				return false;
			}
			$segments[ $index ] = array(
				'encoded' => $is_encoded,
				'value'   => $parameter,
			);
			$single             = $is_single;
		}
		if ( ! $segments ) {
			return false;
		}
		ksort( $segments );
		if ( array_keys( $segments ) !== range( 0, count( $segments ) - 1 ) ) {
			return false;
		}

		$first_encoded = $segments[0]['encoded'];
		$decoded       = '';
		foreach ( $segments as $index => $segment ) {
			$parameter = $segment['value'];
			if ( $segment['encoded'] ) {
				if ( ! $first_encoded ) {
					return false;
				}
				if ( 0 === $index ) {
					if ( ! preg_match( "/^utf-8'[a-z0-9-]*'(.*)$/i", $parameter, $match ) ) {
						return false;
					}
					$parameter = $match[1];
				}
				if ( ! preg_match( '/^[a-z0-9!#$&+.^_`|~%\-]*$/i', $parameter ) || preg_match( '/%(?![0-9a-f]{2})/i', $parameter ) ) {
					return false;
				}
				$decoded .= rawurldecode( $parameter );
			} else {
				$decoded .= $parameter;
			}
		}
		return '' === $decoded ? false : $decoded;
	}

	/**
	 * Unquotes an ASCII MIME parameter, rejecting invalid quoted strings.
	 *
	 * @param string $value Parameter value.
	 * @return string|false Unquoted value or false if invalid.
	 */
	private function parameter_value( string $value ) {
		if ( '' === $value ) {
			return false;
		}
		if ( '"' !== $value[0] ) {
			return preg_match( "/^[a-z0-9!#$%&'*+.^_`{|}~-]+$/i", $value ) ? $value : false;
		}
		if ( strlen( $value ) < 2 || '"' !== substr( $value, -1 ) ) {
			return false;
		}
		$decoded = '';
		$length  = strlen( $value ) - 1;
		for ( $i = 1; $i < $length; ++$i ) {
			$character = $value[ $i ];
			if ( '\\' === $character ) {
				++$i;
				if ( $i >= $length ) {
					return false;
				}
				$character = $value[ $i ];
			} elseif ( '"' === $character ) {
				return false;
			}
			$code = ord( $character );
			if ( $code < 32 || $code > 126 ) {
				return false;
			}
			$decoded .= $character;
		}
		return $decoded;
	}

	/**
	 * Splits header parameters without treating semicolons inside quotes as delimiters.
	 *
	 * @param string $value MIME header value.
	 * @return string[]|false Parameters or false when quotes are incomplete.
	 */
	private function split_parameters( string $value ) {
		$parts   = array();
		$start   = 0;
		$quoted  = false;
		$escaped = false;
		$length  = strlen( $value );
		for ( $i = 0; $i < $length; ++$i ) {
			$character = $value[ $i ];
			if ( $escaped ) {
				$escaped = false;
			} elseif ( $quoted && '\\' === $character ) {
				$escaped = true;
			} elseif ( '"' === $character ) {
				$quoted = ! $quoted;
			} elseif ( ';' === $character && ! $quoted ) {
				$parts[] = substr( $value, $start, $i - $start );
				$start   = $i + 1;
			}
		}
		if ( $quoted || $escaped ) {
			return false;
		}
		$parts[] = substr( $value, $start );
		return $parts;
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
