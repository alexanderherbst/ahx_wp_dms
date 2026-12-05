<?php
/**
 * Protected file storage below wp-content/uploads/ahx-dms.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores document files with randomized names in a protected directory.
 * Files are never served directly; see DownloadController.
 */
final class FileStorage {

	/**
	 * Returns the absolute base directory (no trailing slash).
	 */
	public function base_dir(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'ahx-dms';
	}

	/**
	 * Returns the absolute inbox (watched import) directory.
	 */
	public function inbox_dir(): string {
		return $this->base_dir() . '/inbox';
	}

	/**
	 * Creates the storage directories and access protection files.
	 */
	public function prepare(): void {
		$base = $this->base_dir();
		wp_mkdir_p( $base );
		wp_mkdir_p( $this->inbox_dir() );

		$htaccess = $base . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// Apache 2.4 and 2.2 directives: deny all direct access.
			$rules = "# AHX DMS - protected storage\n"
				. "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing protection file inside plugin-owned directory.
			file_put_contents( $htaccess, $rules );
		}

		$webconfig = $base . '/web.config';
		if ( ! file_exists( $webconfig ) ) {
			$xml = "<?xml version=\"1.0\"?>\n<configuration>\n  <system.webServer>\n    <security>\n      <authorization>\n        <remove users=\"*\" roles=\"\" verbs=\"\" />\n      </authorization>\n    </security>\n    <handlers accessPolicy=\"None\" />\n  </system.webServer>\n</configuration>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing protection file inside plugin-owned directory.
			file_put_contents( $webconfig, $xml );
		}

		foreach ( array( $base, $this->inbox_dir() ) as $dir ) {
			$index = $dir . '/index.php';
			if ( ! file_exists( $index ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing protection file inside plugin-owned directory.
				file_put_contents( $index, "<?php\n// Silence is golden.\n" );
			}
		}
	}

	/**
	 * Moves or copies a file into the protected storage.
	 *
	 * @param string $source_path Absolute path of the source file.
	 * @param string $extension   Validated lowercase file extension.
	 * @param bool   $move        Move (true) or copy (false) the source.
	 * @return string|\WP_Error Relative storage path on success.
	 */
	public function store( string $source_path, string $extension, bool $move = true ) {
		if ( ! is_readable( $source_path ) ) {
			return new \WP_Error( 'ahx_dms_storage_unreadable', __( 'The source file is not readable.', 'ahx-wp-dms' ) );
		}
		$extension = strtolower( preg_replace( '/[^a-z0-9]/', '', strtolower( $extension ) ) );
		if ( '' === $extension ) {
			return new \WP_Error( 'ahx_dms_storage_extension', __( 'Invalid file extension.', 'ahx-wp-dms' ) );
		}

		$subdir  = gmdate( 'Y' ) . '/' . gmdate( 'm' );
		$abs_dir = $this->base_dir() . '/' . $subdir;
		if ( ! wp_mkdir_p( $abs_dir ) ) {
			return new \WP_Error( 'ahx_dms_storage_mkdir', __( 'The storage directory could not be created.', 'ahx-wp-dms' ) );
		}

		// Randomized, non-guessable file name.
		do {
			$name   = wp_generate_uuid4() . '.' . $extension;
			$target = $abs_dir . '/' . $name;
		} while ( file_exists( $target ) );

		$ok = $move
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Controlled move within plugin-owned storage.
			? rename( $source_path, $target )
			: copy( $source_path, $target );
		if ( ! $ok ) {
			return new \WP_Error( 'ahx_dms_storage_write', __( 'The file could not be stored.', 'ahx-wp-dms' ) );
		}
		// Restrictive permissions where supported.
		@chmod( $target, 0640 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Best effort; not critical on Windows.

		return $subdir . '/' . $name;
	}

	/**
	 * Resolves a stored relative path to an absolute path.
	 *
	 * @param string $relative Relative path as stored in the versions table.
	 * @return string|\WP_Error Absolute path on success.
	 */
	public function absolute_path( string $relative ) {
		if ( ! preg_match( '#^\d{4}/\d{2}/[0-9a-f\-]{36}\.[a-z0-9]{1,10}$#', $relative ) ) {
			return new \WP_Error( 'ahx_dms_storage_path', __( 'Invalid storage path.', 'ahx-wp-dms' ) );
		}
		return $this->base_dir() . '/' . $relative;
	}

	/**
	 * Calculates the SHA-256 hash of a file.
	 *
	 * @param string $absolute_path Absolute file path.
	 */
	public function sha256( string $absolute_path ): string {
		$hash = hash_file( 'sha256', $absolute_path );
		return false === $hash ? '' : $hash;
	}

	/**
	 * Deletes a stored file.
	 *
	 * @param string $relative Relative storage path.
	 */
	public function delete( string $relative ): bool {
		$abs = $this->absolute_path( $relative );
		if ( is_wp_error( $abs ) || ! file_exists( $abs ) ) {
			return false;
		}
		return wp_delete_file( $abs ) !== false || ! file_exists( $abs );
	}
}
