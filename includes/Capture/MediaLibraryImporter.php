<?php
/**
 * Media library importer.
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
 * Imports existing attachments from the WordPress media library
 * into the DMS (the attachment file is copied, not moved).
 */
final class MediaLibraryImporter {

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
	 * Imports one attachment.
	 *
	 * @param int $attachment_id Attachment post id.
	 * @return array{document_id: int, version_id: int, duplicate_of: int[]}|\WP_Error
	 */
	public function import( int $attachment_id ) {
		$attachment = get_post( $attachment_id );
		if ( ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type ) {
			return new \WP_Error( 'ahx_dms_media_not_found', __( 'The media file was not found.', 'ahx-wp-dms' ) );
		}
		$path = get_attached_file( $attachment_id );
		if ( ! is_string( $path ) || ! is_readable( $path ) ) {
			return new \WP_Error( 'ahx_dms_media_unreadable', __( 'The media file could not be read.', 'ahx-wp-dms' ) );
		}

		$original_name = basename( $path );
		$title         = '' !== $attachment->post_title ? $attachment->post_title : pathinfo( $original_name, PATHINFO_FILENAME );

		$ingested = $this->plugin->upload()->ingest_new_document(
			$path,
			$original_name,
			array( 'title' => $title ),
			'media',
			false // Copy: the media library keeps its file.
		);
		if ( is_wp_error( $ingested ) ) {
			return $ingested;
		}
		$this->plugin->audit()->log(
			AuditLogger::ACTION_IMPORTED,
			(int) $ingested['document_id'],
			(int) $ingested['version_id'],
			array(
				'channel'       => 'media',
				'attachment_id' => $attachment_id,
			)
		);
		return $ingested;
	}
}
