<?php
/**
 * Extractor for plain text formats (txt, csv, md).
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads plain text files and normalizes them to UTF-8.
 */
final class PlainTextExtractor implements TextExtractorInterface {

	private const MAX_BYTES = 5242880; // 5 MB of text is plenty for indexing.

	/**
	 * Whether this extractor can handle the given file.
	 *
	 * @param string $mime      MIME type.
	 * @param string $extension Lowercase file extension.
	 */
	public function supports( string $mime, string $extension ): bool {
		return in_array( $extension, array( 'txt', 'csv', 'md' ), true );
	}

	/**
	 * Extracts plain text from the file.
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
		return self::to_utf8( $raw );
	}

	/**
	 * Converts arbitrary text to valid UTF-8.
	 *
	 * @param string $raw Raw bytes.
	 */
	public static function to_utf8( string $raw ): string {
		// Strip UTF-8 BOM.
		if ( 0 === strpos( $raw, "\xEF\xBB\xBF" ) ) {
			$raw = substr( $raw, 3 );
		}
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$detected = function_exists( 'mb_detect_encoding' )
				? mb_detect_encoding( $raw, array( 'UTF-8', 'ISO-8859-1', 'Windows-1252' ), true )
				: false;
			$raw      = mb_convert_encoding( $raw, 'UTF-8', false !== $detected ? $detected : 'ISO-8859-1' );
		}
		// Remove control characters except whitespace.
		return (string) preg_replace( '/[^\P{C}\n\r\t]+/u', '', $raw );
	}
}
