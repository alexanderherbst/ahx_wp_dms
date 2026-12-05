<?php
/**
 * PDF text extractor (adapter around the bundled parser library).
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracts text from PDF files using the locally bundled smalot/pdfparser
 * library. The library is isolated behind this adapter and only loaded when
 * a PDF is actually indexed.
 */
final class PdfExtractor implements TextExtractorInterface {

	private const MAX_TEXT_CHARS = 1000000;

	/**
	 * Whether this extractor can handle the given file.
	 *
	 * @param string $mime      MIME type.
	 * @param string $extension Lowercase file extension.
	 */
	public function supports( string $mime, string $extension ): bool {
		return 'pdf' === $extension && $this->library_available();
	}

	/**
	 * Whether the bundled parser library is present.
	 */
	public function library_available(): bool {
		return file_exists( AHX_DMS_DIR . 'lib/pdfparser/autoload.php' ) && function_exists( 'gzuncompress' );
	}

	/**
	 * Extracts plain text from the PDF.
	 *
	 * @param string $absolute_path Absolute file path.
	 * @return string|\WP_Error Extracted UTF-8 text.
	 */
	public function extract( string $absolute_path ) {
		if ( ! $this->library_available() ) {
			return new \WP_Error( 'ahx_dms_pdf_lib_missing', __( 'The PDF parser library is not available.', 'ahx-wp-dms' ) );
		}
		require_once AHX_DMS_DIR . 'lib/pdfparser/autoload.php';

		try {
			$parser   = new \Smalot\PdfParser\Parser();
			$document = $parser->parseFile( $absolute_path );
			$text     = $document->getText();
		} catch ( \Throwable $e ) {
			return new \WP_Error(
				'ahx_dms_pdf_parse_failed',
				sprintf(
					/* translators: %s: technical error message */
					__( 'The PDF could not be parsed: %s', 'ahx-wp-dms' ),
					$e->getMessage()
				)
			);
		}

		if ( strlen( $text ) > self::MAX_TEXT_CHARS ) {
			$text = substr( $text, 0, self::MAX_TEXT_CHARS );
		}

		return trim( PlainTextExtractor::to_utf8( $text ) );
	}
}
