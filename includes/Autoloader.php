<?php
/**
 * PSR-4 style autoloader for the AHX\DMS namespace.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps AHX\DMS\* class names to files below includes/.
 */
final class Autoloader {

	/**
	 * Registers the autoloader with SPL.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Loads a class file for the plugin namespace.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		$prefix = 'AHX\\DMS\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$relative = str_replace( '\\', '/', $relative );
		// Hardening: never allow traversal outside the includes directory.
		if ( false !== strpos( $relative, '..' ) ) {
			return;
		}
		$file = AHX_DMS_DIR . 'includes/' . $relative . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
