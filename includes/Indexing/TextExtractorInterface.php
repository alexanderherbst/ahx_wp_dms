<?php
/**
 * Contract for text extractors.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A text extractor converts a stored file into plain text for indexing.
 */
interface TextExtractorInterface {

	/**
	 * Whether this extractor can handle the given file.
	 *
	 * @param string $mime      MIME type.
	 * @param string $extension Lowercase file extension.
	 */
	public function supports( string $mime, string $extension ): bool;

	/**
	 * Extracts plain text from the file.
	 *
	 * @param string $absolute_path Absolute file path.
	 * @return string|\WP_Error Extracted UTF-8 text.
	 */
	public function extract( string $absolute_path );
}
