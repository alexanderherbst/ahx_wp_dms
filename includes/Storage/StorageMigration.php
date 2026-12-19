<?php
/**
 * Copies registered file versions to a new storage directory.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Storage;

use AHX\DMS\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Local file handles are required for exclusive locking and bounded-memory copying.
// phpcs:disable WordPress.WP.AlternativeFunctions

/** Migrates registered versions without deleting the source files. */
final class StorageMigration {
	/**
	 * Storage service.
	 *
	 * @var FileStorage
	 */
	private FileStorage $storage;

	/**
	 * Sets the storage service.
	 *
	 * @param FileStorage $storage Storage service.
	 */
	public function __construct( FileStorage $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Acquires the migration lock and copies files.
	 *
	 * @param string $requested Destination directory.
	 * @return true|\WP_Error
	 */
	public function migrate( string $requested ) {
		$lock = $this->storage->lock( LOCK_EX );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			return $this->copy_and_switch( $requested );
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock );
		}
	}

	/**
	 * Validates the destination and switches only after copying.
	 *
	 * @param string $requested Destination directory.
	 * @return true|\WP_Error
	 */
	private function copy_and_switch( string $requested ) {
		global $wpdb;

		if ( str_contains( $requested, "\0" ) || ! preg_match( '#^(?:[A-Za-z]:[\\\\/]|[\\\\/]{2}|/)#', $requested ) ) {
			return $this->error( 'ahx_dms_storage_directory', __( 'The source and destination must be existing accessible directories; the destination must be writable.', 'ahx-wp-dms' ) );
		}
		$destination = realpath( $requested );
		$source      = realpath( $this->storage->base_dir() );
		if ( false === $destination || ! is_dir( $destination ) || ! is_writable( $destination ) || false === $source ) {
			return $this->error( 'ahx_dms_storage_directory', __( 'The source and destination must be existing accessible directories; the destination must be writable.', 'ahx-wp-dms' ) );
		}
		$destination   = wp_normalize_path( $destination );
		$source        = wp_normalize_path( $source );
		$uploads       = wp_upload_dir( null, false );
		$document_root = isset( $_SERVER['DOCUMENT_ROOT'] ) ? wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- realpath validates a server-provided filesystem path without altering it.
		$roots         = array( ABSPATH, defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '', $uploads['basedir'] ?? '', $document_root, $source );
		foreach ( $roots as $root ) {
			$resolved = is_string( $root ) && '' !== $root ? realpath( $root ) : false;
			if ( false !== $resolved && $this->overlaps( $destination, wp_normalize_path( $resolved ) ) ) {
				return $this->error( 'ahx_dms_storage_public', __( 'The destination must not overlap WordPress, uploads, the web document root, or the current storage directory.', 'ahx-wp-dms' ) );
			}
		}
		$entries = scandir( $destination );
		if ( false === $entries || array_diff( $entries, array( '.', '..' ) ) ) {
			return $this->error( 'ahx_dms_storage_not_empty', __( 'The destination directory must be empty.', 'ahx-wp-dms' ) );
		}
		$inbox = $this->storage->inbox_dir();
		if ( is_dir( $inbox ) ) {
			$incoming = scandir( $inbox );
			if ( false === $incoming || array_diff( $incoming, array( '.', '..', 'index.php' ) ) ) {
				return $this->error( 'ahx_dms_storage_inbox', __( 'The current inbox must be empty before changing the storage location.', 'ahx-wp-dms' ) );
			}
		}
		$table   = Schema::table( 'versions' );
		$last_id = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Migration reads the registered versions directly.
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT id, file_path, sha256 FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 250", $last_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name comes from Schema.
				ARRAY_A
			);
			if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
				return $this->error( 'ahx_dms_storage_database', __( 'The document versions could not be read.', 'ahx-wp-dms' ) );
			}
			foreach ( $rows as $row ) {
				$last_id  = (int) $row['id'];
				$relative = (string) $row['file_path'];
				$original = $this->storage->absolute_path( $relative );
				if ( is_wp_error( $original ) || ! is_file( $original ) || ! is_readable( $original ) || is_link( $original ) || is_link( dirname( $original ) ) || is_link( dirname( dirname( $original ) ) ) ) {
					return $this->error( 'ahx_dms_storage_missing', __( 'A registered document file is missing or unreadable. The storage location was not changed.', 'ahx-wp-dms' ) );
				}
				$hash = hash_file( 'sha256', $original );
				if ( false === $hash || ( '' !== $row['sha256'] && ! hash_equals( (string) $row['sha256'], $hash ) ) ) {
					return $this->error( 'ahx_dms_storage_hash', __( 'A document failed its integrity check. The storage location was not changed.', 'ahx-wp-dms' ) );
				}
				$target = $destination . '/' . $relative;
				if ( ! wp_mkdir_p( dirname( $target ) ) || is_link( dirname( $target ) ) || is_link( dirname( dirname( $target ) ) ) ) {
					return $this->error( 'ahx_dms_storage_copy', __( 'A document could not be copied. The storage location was not changed.', 'ahx-wp-dms' ) );
				}
				$input  = fopen( $original, 'rb' );
				$output = fopen( $target, 'xb' );
				if ( false === $input || false === $output ) {
					if ( false !== $input ) {
						fclose( $input );
					}
					if ( false !== $output ) {
						fclose( $output );
					}
					return $this->error( 'ahx_dms_storage_copy', __( 'A document could not be copied. The storage location was not changed.', 'ahx-wp-dms' ) );
				}
				if ( ! chmod( $target, 0600 ) ) {
					fclose( $input );
					fclose( $output );
					return $this->error( 'ahx_dms_storage_copy', __( 'A document could not be copied. The storage location was not changed.', 'ahx-wp-dms' ) );
				}
				$copied = stream_copy_to_stream( $input, $output );
				$closed = fclose( $output );
				fclose( $input );
				$copy_hash = hash_file( 'sha256', $target );
				if ( false === $copied || ! $closed || false === $copy_hash || ! hash_equals( $hash, $copy_hash ) ) {
					return $this->error( 'ahx_dms_storage_copy', __( 'A document could not be copied. The storage location was not changed.', 'ahx-wp-dms' ) );
				}
			}
			$batch_count = count( $rows );
		} while ( 250 === $batch_count );
		if ( ! wp_mkdir_p( $destination . '/inbox' ) ) {
			return $this->error( 'ahx_dms_storage_inbox_create', __( 'The new inbox directory could not be created.', 'ahx-wp-dms' ) );
		}
		$prepared = $this->storage->prepare( $destination );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}
		update_option( FileStorage::LOCATION_OPTION, $destination, false );
		if ( get_option( FileStorage::LOCATION_OPTION, '' ) !== $destination ) {
			return $this->error( 'ahx_dms_storage_option', __( 'The new storage location could not be saved.', 'ahx-wp-dms' ) );
		}
		return true;
	}

	/**
	 * Detects equal or nested directories.
	 *
	 * @param string $first First canonical path.
	 * @param string $second Second canonical path.
	 */
	private function overlaps( string $first, string $second ): bool {
		$first  = rtrim( $first, '/' );
		$second = rtrim( $second, '/' );
		if ( '\\' === DIRECTORY_SEPARATOR ) {
			$first  = strtolower( $first );
			$second = strtolower( $second );
		}
		return $first === $second || str_starts_with( $first . '/', $second . '/' ) || str_starts_with( $second . '/', $first . '/' );
	}

	/**
	 * Creates a migration error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 */
	private function error( string $code, string $message ): \WP_Error {
		return new \WP_Error( $code, $message );
	}
}
