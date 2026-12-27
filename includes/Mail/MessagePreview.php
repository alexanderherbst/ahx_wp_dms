<?php
/**
 * Read-only plain-text preview of stored EML messages.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

use AHX\DMS\Indexing\PlainTextExtractor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formats parsed e-mail without rendering or loading its HTML and resources.
 */
final class MessagePreview {

	private const MAX_BYTES = 26214400;

	/**
	 * Builds a bounded UTF-8 preview of a local EML file.
	 *
	 * @param string $path Absolute path of the stored file.
	 * @return string|\WP_Error
	 */
	public function render( string $path ) {
		$size = filesize( $path );
		if ( false !== $size && $size > self::MAX_BYTES ) {
			return new \WP_Error( 'ahx_dms_eml_preview_large', __( 'This e-mail is too large for the preview. Download the original file to view it.', 'ahx-wp-dms' ), array( 'status' => 413 ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a bounded local DMS file.
		$raw = file_get_contents( $path, false, null, 0, self::MAX_BYTES + 1 );
		if ( false === $raw ) {
			return new \WP_Error( 'ahx_dms_eml_preview_read', __( 'The e-mail preview could not be read.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
		}
		if ( strlen( $raw ) > self::MAX_BYTES ) {
			return new \WP_Error( 'ahx_dms_eml_preview_large', __( 'This e-mail is too large for the preview. Download the original file to view it.', 'ahx-wp-dms' ), array( 'status' => 413 ) );
		}
		$message = ( new MimeMessageParser() )->parse_for_preview( $raw );
		unset( $raw );
		$lines   = array();
		if ( $message['errors'] ) {
			$lines[] = __( 'The e-mail could not be fully interpreted. The preview may be incomplete; download the original to check it.', 'ahx-wp-dms' );
			$lines[] = '';
		}
		foreach (
			array(
				__( 'Subject', 'ahx-wp-dms' ) => $message['subject'],
				__( 'From', 'ahx-wp-dms' )    => $message['from'],
				__( 'To', 'ahx-wp-dms' )      => $message['to'],
				__( 'Date', 'ahx-wp-dms' )    => $message['date'],
			) as $label => $value
		) {
			$value = trim( (string) preg_replace( '/[\r\n\t]+/', ' ', PlainTextExtractor::to_utf8( $value ) ) );
			if ( '' !== $value ) {
				$lines[] = $label . ': ' . $value;
			}
		}
		$body = $message['text'];
		if ( '' === trim( $body ) && '' !== $message['html'] ) {
			$html = (string) preg_replace( '~<(?:br\s*/?|/p|/div|/li|/tr|/h[1-6])\s*>~i', "\n", $message['html'] );
			$body = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		$lines[] = '';
		$lines[] = '' !== trim( $body ) ? PlainTextExtractor::to_utf8( $body ) : __( 'No readable message text is available.', 'ahx-wp-dms' );
		if ( $message['attachments'] ) {
			$lines[] = '';
			$lines[] = __( 'Attachments:', 'ahx-wp-dms' );
			foreach ( $message['attachments'] as $attachment ) {
				$lines[] = '- ' . PlainTextExtractor::to_utf8( $attachment['filename'] );
			}
		}
		return implode( "\n", $lines ) . "\n";
	}
}
