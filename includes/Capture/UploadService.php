<?php
/**
 * Central service for ingesting files as documents or new versions.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Capture;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates, stores and registers incoming files regardless of their source
 * (browser upload, inbox folder, media library import, mail fetch).
 */
final class UploadService {

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Ingests a file from disk and creates a new document with first version.
	 *
	 * @param string               $source_path   Absolute path of the file.
	 * @param string               $original_name Original file name.
	 * @param array<string, mixed> $meta          Document metadata (title, doc_date, ...).
	 * @param string               $source        Capture channel (upload, inbox, media, mail).
	 * @param bool                 $move          Move instead of copy.
	 * @return array{document_id: int, version_id: int, duplicate_of: int[]}|\WP_Error
	 */
	public function ingest_new_document( string $source_path, string $original_name, array $meta = array(), string $source = 'upload', bool $move = true ) {
		$locked = $this->plugin->storage()->begin_write();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		$prepared = $this->validate_and_store( $source_path, $original_name, $move );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		if ( empty( $meta['title'] ) ) {
			$meta['title'] = (string) pathinfo( $original_name, PATHINFO_FILENAME );
		}
		$meta['source'] = $source;

		$document_id = $this->plugin->documents()->create( $meta );
		if ( is_wp_error( $document_id ) ) {
			$this->plugin->storage()->delete( $prepared['file_path'] );
			return $document_id;
		}

		$version_id = $this->attach_version( $document_id, $prepared, $original_name );
		if ( is_wp_error( $version_id ) ) {
			$this->plugin->documents()->delete_permanently( $document_id );
			return $version_id;
		}

		$retention_saved = $this->plugin->retention()->apply_default_retention( $document_id );
		$audited = $this->plugin->audit()->log(
			AuditLogger::ACTION_CREATED,
			$document_id,
			$version_id,
			array(
				'source'   => $source,
				'filename' => sanitize_file_name( $original_name ),
				'sha256'   => $prepared['sha256'],
			)
		);

		if ( 'mail' === $source && ! $retention_saved ) {
			return new \WP_Error( 'ahx_dms_mail_retention', __( 'The document was created, but its default retention period could not be verified.', 'ahx-wp-dms' ), array( 'document_id' => $document_id ) );
		}
		if ( 'mail' === $source && ! $audited ) {
			return new \WP_Error( 'ahx_dms_mail_audit', __( 'The document was created, but its audit entry could not be saved.', 'ahx-wp-dms' ), array( 'document_id' => $document_id ) );
		}

		return array(
			'document_id'  => $document_id,
			'version_id'   => $version_id,
			'duplicate_of' => $prepared['duplicate_of'],
		);
	}

	/**
	 * Ingests a file as a new version of an existing document.
	 *
	 * @param int    $document_id   Document id.
	 * @param string $source_path   Absolute path of the file.
	 * @param string $original_name Original file name.
	 * @param bool   $move          Move instead of copy.
	 * @return array{version_id: int, duplicate_of: int[]}|\WP_Error
	 */
	public function ingest_new_version( int $document_id, string $source_path, string $original_name, bool $move = true ) {
		$locked = $this->plugin->storage()->begin_write();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
			return new \WP_Error( 'ahx_dms_not_found', __( 'Document not found.', 'ahx-wp-dms' ) );
		}
		$prepared = $this->validate_and_store( $source_path, $original_name, $move );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}
		$version_id = $this->attach_version( $document_id, $prepared, $original_name );
		if ( is_wp_error( $version_id ) ) {
			return $version_id;
		}
		$this->plugin->audit()->log(
			AuditLogger::ACTION_VERSION_ADDED,
			$document_id,
			$version_id,
			array(
				'filename' => sanitize_file_name( $original_name ),
				'sha256'   => $prepared['sha256'],
			)
		);
		return array(
			'version_id'   => $version_id,
			'duplicate_of' => $prepared['duplicate_of'],
		);
	}

	/**
	 * Validates a source file, checks size/type and stores it.
	 *
	 * @param string $source_path   Absolute source path.
	 * @param string $original_name Original file name.
	 * @param bool   $move          Move instead of copy.
	 * @return array{file_path: string, mime: string, size: int, sha256: string, duplicate_of: int[]}|\WP_Error
	 */
	private function validate_and_store( string $source_path, string $original_name, bool $move ) {
		$validator = $this->plugin->mime_validator();

		$size = file_exists( $source_path ) ? (int) filesize( $source_path ) : 0;
		if ( $size <= 0 ) {
			return new \WP_Error( 'ahx_dms_empty_file', __( 'The file is empty or missing.', 'ahx-wp-dms' ) );
		}
		if ( $size > $validator->max_upload_bytes() ) {
			return new \WP_Error( 'ahx_dms_too_large', __( 'The file exceeds the allowed maximum size.', 'ahx-wp-dms' ) );
		}

		$type = $validator->validate( $source_path, $original_name );
		if ( is_wp_error( $type ) ) {
			return $type;
		}

		$sha256       = $this->plugin->storage()->sha256( $source_path );
		$duplicate_of = array();
		foreach ( $this->plugin->versions()->find_by_hash( $sha256 ) as $row ) {
			$duplicate_id = (int) $row['document_id'];
			if ( $this->plugin->document_access()->can_read( $duplicate_id ) ) {
				$duplicate_of[] = $duplicate_id;
			}
		}
		$duplicate_of = array_values( array_unique( $duplicate_of ) );

		$file_path = $this->plugin->storage()->store( $source_path, $type['extension'], $move );
		if ( is_wp_error( $file_path ) ) {
			return $file_path;
		}

		return array(
			'file_path'    => $file_path,
			'mime'         => $type['mime'],
			'size'         => $size,
			'sha256'       => $sha256,
			'duplicate_of' => $duplicate_of,
		);
	}

	/**
	 * Inserts the version row for a stored file.
	 *
	 * @param int                  $document_id   Document id.
	 * @param array<string, mixed> $prepared      Result of validate_and_store().
	 * @param string               $original_name Original file name.
	 * @return int|\WP_Error Version id.
	 */
	private function attach_version( int $document_id, array $prepared, string $original_name ) {
		$version_id = $this->plugin->versions()->insert(
			$document_id,
			array(
				'file_path'         => $prepared['file_path'],
				'original_filename' => $original_name,
				'mime_type'         => $prepared['mime'],
				'file_size'         => $prepared['size'],
				'sha256'            => $prepared['sha256'],
			)
		);
		if ( is_wp_error( $version_id ) ) {
			$this->plugin->storage()->delete( $prepared['file_path'] );
		}
		return $version_id;
	}
}
