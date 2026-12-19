<?php
/**
 * Watched inbox directory importer.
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
 * Imports files that were placed into the protected inbox directory
 * (e.g. by a network scanner) as new documents.
 */
final class InboxImporter {

	private const MAX_PER_RUN = 20;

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
	 * Imports pending files (cron callback or manual trigger).
	 *
	 * @return array{imported: int, failed: int, skipped: int}
	 */
	public function run(): array {
		$result = array(
			'imported' => 0,
			'failed'   => 0,
			'skipped'  => 0,
		);
		$locked = $this->plugin->storage()->begin_write();
		if ( is_wp_error( $locked ) ) {
			$this->plugin->log( 'warning', $locked->get_error_message() );
			$result['failed'] = 1;
			return $result;
		}
		$dir = $this->plugin->storage()->inbox_dir();
		if ( ! is_dir( $dir ) || ! is_readable( $dir ) ) {
			return $result;
		}

		$allowed  = array_keys( $this->plugin->mime_validator()->allowed() );
		$category = (int) $this->plugin->options()->get( 'inbox_default_category', 0 );
		$count    = 0;

		foreach ( new \DirectoryIterator( $dir ) as $file_info ) {
			if ( $count >= self::MAX_PER_RUN ) {
				break;
			}
			if ( $file_info->isDot() || ! $file_info->isFile() ) {
				continue;
			}
			$name = $file_info->getFilename();
			if ( 'index.php' === $name || 0 === strpos( $name, '.' ) ) {
				continue;
			}
			$extension = strtolower( $file_info->getExtension() );
			if ( ! in_array( $extension, $allowed, true ) ) {
				++$result['skipped'];
				continue;
			}
			// Skip files that may still be written (modified in the last 30 seconds).
			if ( ( time() - $file_info->getMTime() ) < 30 ) {
				++$result['skipped'];
				continue;
			}

			$meta = array();
			if ( $category > 0 ) {
				$meta['categories'] = array( $category );
			}

			$ingested = $this->plugin->upload()->ingest_new_document(
				$file_info->getPathname(),
				$name,
				$meta,
				'inbox',
				true
			);
			++$count;
			if ( is_wp_error( $ingested ) ) {
				++$result['failed'];
				$this->plugin->log( 'warning', sprintf( 'Inbox import failed for %s: %s', $name, $ingested->get_error_message() ) );
				continue;
			}
			++$result['imported'];
			$this->plugin->audit()->log( AuditLogger::ACTION_IMPORTED, (int) $ingested['document_id'], (int) $ingested['version_id'], array( 'channel' => 'inbox' ) );
		}

		return $result;
	}
}
