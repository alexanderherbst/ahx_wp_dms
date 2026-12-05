<?php
/**
 * Extractor for Office Open XML and OpenDocument files.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracts text from DOCX, XLSX, ODT and ODS using ZipArchive (no third-party code).
 */
final class OfficeExtractor implements TextExtractorInterface {

	/**
	 * Whether this extractor can handle the given file.
	 *
	 * @param string $mime      MIME type.
	 * @param string $extension Lowercase file extension.
	 */
	public function supports( string $mime, string $extension ): bool {
		return in_array( $extension, array( 'docx', 'xlsx', 'odt', 'ods' ), true ) && class_exists( \ZipArchive::class );
	}

	/**
	 * Extracts plain text from the file.
	 *
	 * @param string $absolute_path Absolute file path.
	 * @return string|\WP_Error Extracted UTF-8 text.
	 */
	public function extract( string $absolute_path ) {
		$extension = strtolower( (string) pathinfo( $absolute_path, PATHINFO_EXTENSION ) );
		$entries   = array();
		switch ( $extension ) {
			case 'docx':
				$entries = array( 'word/document.xml', 'word/footnotes.xml', 'word/endnotes.xml' );
				break;
			case 'xlsx':
				$entries = array( 'xl/sharedStrings.xml' );
				break;
			case 'odt':
			case 'ods':
				$entries = array( 'content.xml' );
				break;
		}

		$zip = new \ZipArchive();
		if ( true !== $zip->open( $absolute_path ) ) {
			return new \WP_Error( 'ahx_dms_extract_zip', __( 'The document archive could not be opened.', 'ahx-wp-dms' ) );
		}

		$text = '';
		foreach ( $entries as $entry ) {
			$xml = $zip->getFromName( $entry );
			if ( false === $xml ) {
				continue;
			}
			$text .= ' ' . self::xml_to_text( $xml );
		}

		// XLSX: also scan inline strings of the sheets when sharedStrings is missing.
		if ( 'xlsx' === $extension && '' === trim( $text ) ) {
			for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- External ZipArchive API.
				$name = (string) $zip->getNameIndex( $i );
				if ( preg_match( '#^xl/worksheets/sheet\d+\.xml$#', $name ) ) {
					$xml = $zip->getFromIndex( $i );
					if ( false !== $xml ) {
						$text .= ' ' . self::xml_to_text( $xml );
					}
				}
			}
		}
		$zip->close();

		return trim( (string) preg_replace( '/\s+/u', ' ', PlainTextExtractor::to_utf8( $text ) ) );
	}

	/**
	 * Converts XML markup to readable text.
	 *
	 * @param string $xml XML content.
	 */
	private static function xml_to_text( string $xml ): string {
		// Treat paragraph/row boundaries as line breaks before stripping tags.
		$xml = (string) preg_replace( '#</(w:p|text:p|text:h|row)>#', "\n", $xml );
		$xml = (string) preg_replace( '#<[^>]+>#', ' ', $xml );
		return html_entity_decode( $xml, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}
