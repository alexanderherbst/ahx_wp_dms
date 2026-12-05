<?php
/**
 * Extractor for e-mail messages (.eml).
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

use AHX\DMS\Mail\MimeMessageParser;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Indexes subject, sender, recipient and text body of an e-mail.
 */
final class EmlExtractor implements TextExtractorInterface {

	private const MAX_BYTES = 26214400; // 25 MB.

	/**
	 * Whether this extractor can handle the given file.
	 *
	 * @param string $mime      MIME type.
	 * @param string $extension Lowercase file extension.
	 */
	public function supports( string $mime, string $extension ): bool {
		return 'eml' === $extension;
	}

	/**
	 * Extracts plain text from the e-mail.
	 *
	 * @param string $absolute_path Absolute file path.
	 * @return string|\WP_Error Extracted UTF-8 text.
	 */
	public function extract( string $absolute_path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin-owned file.
		$raw = file_get_contents( $absolute_path, false, null, 0, self::MAX_BYTES );
		if ( false === $raw ) {
			return new \WP_Error( 'ahx_dms_extract_read', __( 'The file could not be read for indexing.', 'ahx-wp-dms' ) );
		}

		$message = ( new MimeMessageParser() )->parse( $raw );

		$text = $message['text'];
		if ( '' === trim( $text ) && '' !== $message['html'] ) {
			$text = wp_strip_all_tags( $message['html'] );
		}

		$lines = array_filter(
			array(
				$message['subject'],
				$message['from'],
				$message['to'],
				$text,
			),
			static fn( string $line ): bool => '' !== trim( $line )
		);

		return PlainTextExtractor::to_utf8( implode( "\n", $lines ) );
	}
}
