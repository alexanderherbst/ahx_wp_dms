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

	public const LOCATION_OPTION = 'ahx_dms_storage_location';

	private const APACHE_RULES = "# AHX DMS - protected storage\n"
		. "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
		. "<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n";

	/**
	 * Shared request lock.
	 *
	 * @var resource|null
	 */
	private $write_lock = null;

	/**
	 * Exclusive folder mutation lock.
	 *
	 * @var resource|null
	 */
	private $folder_lock = null;

	/** @var resource|null Short-lived folder mutation lock. */
	private $scoped_folder_lock = null;

	/**
	 * Returns the absolute base directory (no trailing slash).
	 */
	public function base_dir(): string {
		$location = get_option( self::LOCATION_OPTION, '' );
		if ( is_string( $location ) && '' !== $location ) {
			return $location;
		}
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'ahx-dms';
	}

	/**
	 * Acquires a shared lock until the request finishes.
	 *
	 * @return true|\WP_Error
	 */
	public function begin_write() {
		if ( null !== $this->write_lock ) {
			return true;
		}

		$lock = $this->lock( LOCK_SH );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$this->write_lock = $lock;
		return true;
	}

	/**
	 * Serializes folder mutations and document deletion for this request.
	 *
	 * @return true|\WP_Error
	 */
	public function begin_folder_write() {
		if ( null !== $this->folder_lock ) {
			return true;
		}
		if ( null !== $this->scoped_folder_lock ) {
			$this->folder_lock        = $this->scoped_folder_lock;
			$this->scoped_folder_lock = null;
			return true;
		}
		$lock = $this->lock( LOCK_EX, 'folders' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$this->folder_lock = $lock;
		return true;
	}

	/**
	 * Runs a short operation under the folder and document deletion lock.
	 *
	 * @param callable $callback Operation to run while locked.
	 * @return mixed|\WP_Error Callback result or a lock error.
	 */
	public function with_folder_write_lock( callable $callback ) {
		if ( null !== $this->folder_lock || null !== $this->scoped_folder_lock ) {
			return $callback();
		}
		$lock = $this->lock( LOCK_EX, 'folders' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$this->scoped_folder_lock = $lock;
		try {
			return $callback();
		} finally {
			if ( null !== $this->scoped_folder_lock ) {
				$this->scoped_folder_lock = null;
				flock( $lock, LOCK_UN );
				fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the lock handle.
			}
		}
	}

	/**
	 * Acquires a non-blocking lock in a stable location shared by all requests.
	 *
	 * @param int    $mode LOCK_SH or LOCK_EX.
	 * @param string $purpose Storage, mail, mail-cron, index-queue or folder lock.
	 * @return resource|\WP_Error
	 */
	public function lock( int $mode, string $purpose = 'storage' ) {
		if ( ! in_array( $purpose, array( 'storage', 'mail', 'mail-cron', 'index-queue', 'folders' ), true ) || ! in_array( $mode, array( LOCK_SH, LOCK_EX ), true ) ) {
			return new \WP_Error( 'ahx_dms_lock_failed', __( 'The storage lock is unavailable.', 'ahx-wp-dms' ) );
		}
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || ! is_dir( $uploads['basedir'] ) ) {
			return new \WP_Error( 'ahx_dms_lock_failed', __( 'The storage lock is unavailable.', 'ahx-wp-dms' ) );
		}
		$site_id = function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 1;
		$path    = trailingslashit( $uploads['basedir'] ) . '.ahx-dms-' . ( 'storage' === $purpose ? '' : $purpose . '-' ) . 'lock-' . $site_id;
		$handle  = fopen( $path, 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- flock requires a local file handle.
		if ( false === $handle ) {
			return new \WP_Error( 'ahx_dms_lock_failed', __( 'The storage lock is unavailable.', 'ahx-wp-dms' ) );
		}
		if ( ! flock( $handle, $mode | LOCK_NB ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the lock handle.
			return new \WP_Error( 'ahx_dms_lock_busy', __( 'Storage is busy. Please try again later.', 'ahx-wp-dms' ) );
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::LOCATION_OPTION, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return $handle;
	}

	/** Releases the request lock. */
	public function __destruct() {
		if ( null !== $this->write_lock ) {
			flock( $this->write_lock, LOCK_UN );
			fclose( $this->write_lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the lock handle.
		}
		if ( null !== $this->folder_lock ) {
			flock( $this->folder_lock, LOCK_UN );
			fclose( $this->folder_lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the lock handle.
		}
	}

	/**
	 * Returns the absolute inbox (watched import) directory.
	 */
	public function inbox_dir(): string {
		return $this->base_dir() . '/inbox';
	}

	/**
	 * Reports the local Apache rule file, not its server-side effectiveness.
	 */
	public function apache_protection_status(): string {
		$path = $this->base_dir() . '/.htaccess';
		clearstatcache( true, $path );
		if ( is_link( $path ) ) {
			return 'unreadable';
		}
		if ( ! file_exists( $path ) ) {
			return 'missing';
		}
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return 'unreadable';
		}
		$size = filesize( $path );
		if ( false === $size ) {
			return 'unreadable';
		}
		if ( strlen( self::APACHE_RULES ) !== $size ) {
			return 'custom';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local protection file.
		$content = file_get_contents( $path );
		if ( ! is_string( $content ) ) {
			return 'unreadable';
		}
		return self::APACHE_RULES === $content ? 'managed' : 'custom';
	}

	/**
	 * Creates the Apache rules without replacing an existing file.
	 *
	 * @param string|null $location Optional alternate storage location.
	 * @return true|\WP_Error
	 */
	public function create_apache_protection( ?string $location = null ): true|\WP_Error {
		$base = null === $location ? $this->base_dir() : $location;
		$path = $base . '/.htaccess';
		if ( ! is_dir( $base ) || is_link( $path ) || file_exists( $path ) ) {
			return $this->preparation_error();
		}
		$handle = fopen( $path, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Exclusive creation must not overwrite existing rules.
		if ( false === $handle ) {
			return $this->preparation_error();
		}
		$written = fwrite( $handle, self::APACHE_RULES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writes a new local protection file.
		$closed  = fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the protection file.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Verify the complete file after writing.
		$content = file_get_contents( $path );
		if ( strlen( self::APACHE_RULES ) !== $written || ! $closed || self::APACHE_RULES !== $content || is_link( $path ) ) {
			return $this->preparation_error();
		}
		return true;
	}

	/**
	 * Creates the storage directories and access protection files.
	 *
	 * @param string|null $location Optional alternate storage location.
	 */
	public function prepare( ?string $location = null ): true|\WP_Error {
		$base      = null === $location ? $this->base_dir() : $location;
		$inbox_dir = $base . '/inbox';
		if ( ! wp_mkdir_p( $base ) || ! is_dir( $base ) ) {
			return $this->preparation_error();
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Storage must be writable without prompting for filesystem credentials.
		if ( ! is_writable( $base ) ) {
			return $this->preparation_error();
		}
		if ( ! wp_mkdir_p( $inbox_dir ) || ! is_dir( $inbox_dir ) ) {
			return $this->preparation_error();
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Storage must be writable without prompting for filesystem credentials.
		if ( ! is_writable( $inbox_dir ) ) {
			return $this->preparation_error();
		}

		$htaccess = $base . '/.htaccess';
		if ( is_link( $htaccess ) ) {
			return $this->preparation_error();
		}
		if ( file_exists( $htaccess ) && ( ! is_file( $htaccess ) || ! is_readable( $htaccess ) ) ) {
			return $this->preparation_error();
		}
		if ( ! file_exists( $htaccess ) && ! is_link( $htaccess ) ) {
			$created = $this->create_apache_protection( $base );
			if ( is_wp_error( $created ) ) {
				return $created;
			}
		}

		$webconfig = $base . '/web.config';
		if ( is_link( $webconfig ) ) {
			return $this->preparation_error();
		}
		if ( file_exists( $webconfig ) && ( ! is_file( $webconfig ) || ! is_readable( $webconfig ) ) ) {
			return $this->preparation_error();
		}
		$legacy_webconfig = "<?xml version=\"1.0\"?>\n<configuration>\n  <system.webServer>\n    <security>\n      <authorization>\n        <remove users=\"*\" roles=\"\" verbs=\"\" />\n      </authorization>\n    </security>\n    <handlers accessPolicy=\"None\" />\n  </system.webServer>\n</configuration>\n";
		$xml              = "<?xml version=\"1.0\"?>\n<!-- AHX DMS protected storage -->\n<configuration>\n  <system.webServer>\n    <security>\n      <authorization>\n        <clear />\n        <add accessType=\"Deny\" users=\"*\" />\n      </authorization>\n    </security>\n    <handlers accessPolicy=\"None\" />\n  </system.webServer>\n</configuration>\n";
		$write_webconfig  = ! file_exists( $webconfig ) && ! is_link( $webconfig );
		if ( is_file( $webconfig ) && ! is_link( $webconfig ) && is_readable( $webconfig ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local configuration file in the plugin-owned storage directory.
			$existing_webconfig = file_get_contents( $webconfig );
			$write_webconfig    = is_string( $existing_webconfig ) && trim( $legacy_webconfig ) === trim( $existing_webconfig );
		}
		if ( $write_webconfig ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing protection file inside plugin-owned directory.
			if ( false === file_put_contents( $webconfig, $xml ) ) {
				return $this->preparation_error();
			}
		}

		foreach ( array( $base, $inbox_dir ) as $dir ) {
			$index = $dir . '/index.php';
			if ( is_link( $index ) ) {
				return $this->preparation_error();
			}
			if ( file_exists( $index ) && ! is_file( $index ) ) {
				return $this->preparation_error();
			}
			if ( ! file_exists( $index ) && ! is_link( $index ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing protection file inside plugin-owned directory.
				if ( false === file_put_contents( $index, "<?php\n// Silence is golden.\n" ) ) {
					return $this->preparation_error();
				}
			}
		}
		return true;
	}

	/**
	 * Returns an explicit storage preparation error.
	 */
	private function preparation_error(): \WP_Error {
		return new \WP_Error(
			'ahx_dms_storage_prepare',
			__( 'The protected storage could not be prepared. Check directory permissions and try again.', 'ahx-wp-dms' )
		);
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
		$path = $this->base_dir() . '/' . $relative;
		if ( is_link( $path ) || is_link( dirname( $path ) ) || is_link( dirname( dirname( $path ) ) ) ) {
			return new \WP_Error( 'ahx_dms_storage_path', __( 'Invalid storage path.', 'ahx-wp-dms' ) );
		}
		return $path;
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
		wp_delete_file( $abs );
		return ! file_exists( $abs );
	}
}
