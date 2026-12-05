<?php
/**
 * Contract for server-side PDF generation.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstraction for PDF generators (e.g. cover sheets). Implementations
 * wrap a locally bundled library and must not perform network requests.
 */
interface PdfGeneratorInterface {

	/**
	 * Renders a simple text document (title + lines) as PDF.
	 *
	 * @param string   $title Document title.
	 * @param string[] $lines Content lines.
	 * @return string|\WP_Error Binary PDF content.
	 */
	public function render( string $title, array $lines );
}
