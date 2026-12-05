<?php
/**
 * Contract for QR code generation.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstraction for QR code generators. Implementations wrap a locally
 * bundled library and must not perform network requests.
 */
interface QrGeneratorInterface {

	/**
	 * Renders QR code image data for a payload.
	 *
	 * @param string $payload Data to encode.
	 * @param int    $size    Edge length in pixels.
	 * @return string|\WP_Error Binary PNG content.
	 */
	public function render( string $payload, int $size = 200 );
}
