<?php
/**
 * Lightweight PSR-4 autoloader for the bundled smalot/pdfparser library.
 *
 * The library is distributed under LGPL-3.0 (see LICENSE.txt in this
 * directory) and is bundled locally; it performs no network requests.
 *
 * @package AHX\DMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Smalot\\PdfParser\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		if ( false !== strpos( $relative, '..' ) ) {
			return;
		}
		$file = __DIR__ . '/src/Smalot/PdfParser/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
