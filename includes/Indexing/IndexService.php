<?php
/**
 * Asynchronous text extraction queue.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Domain\VersionRepository;
use AHX\DMS\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Processes pending file versions and stores their extracted text.
 */
final class IndexService {

	private const BATCH_SIZE       = 5;
	private const TIME_BUDGET_SECS = 20;

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Content repository.
	 *
	 * @var ContentRepository
	 */
	private ContentRepository $content;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin  = $plugin;
		$this->content = new ContentRepository();
	}

	/**
	 * Returns the content repository.
	 */
	public function content(): ContentRepository {
		return $this->content;
	}

	/**
	 * Processes a batch of pending versions (cron callback).
	 */
	public function process_queue(): void {
		$started = time();
		$pending = $this->plugin->versions()->pending( self::BATCH_SIZE );
		if ( is_wp_error( $pending ) ) {
			$this->log_failure( 'Indexing queue could not be read.' );
			return;
		}
		foreach ( $pending as $version ) {
			if ( ( time() - $started ) > self::TIME_BUDGET_SECS ) {
				break;
			}
			$this->index_version( $version );
		}
	}

	/**
	 * Indexes one version row.
	 *
	 * @param array<string, mixed> $version Version row.
	 */
	public function index_version( array $version ): void {
		$version_id = (int) $version['id'];
		$storage    = $this->plugin->storage();
		$locked     = $storage->begin_write();
		if ( is_wp_error( $locked ) ) {
			$this->log_failure( sprintf( 'Indexing storage lock unavailable for version %d.', $version_id ) );
			return;
		}
		$result = $storage->with_folder_write_lock(
			function () use ( $version_id ): void {
				$this->index_locked( $version_id );
			}
		);
		if ( is_wp_error( $result ) ) {
			$this->log_failure( sprintf( 'Indexing document lock unavailable for version %d.', $version_id ) );
		}
	}

	/**
	 * Rechecks and indexes a version while deletion is excluded.
	 *
	 * @param int $version_id Version id.
	 */
	private function index_locked( int $version_id ): void {
		$versions    = $this->plugin->versions();
		$version     = $versions->pending_for_indexing( $version_id );
		if ( is_wp_error( $version ) ) {
			$this->log_failure( sprintf( 'Pending index version %d could not be read.', $version_id ) );
			return;
		}
		if ( null === $version ) {
			return;
		}
		$document_id = (int) $version['document_id'];

		$absolute = $this->plugin->storage()->absolute_path( (string) $version['file_path'] );
		if ( is_wp_error( $absolute ) || ! is_readable( $absolute ) ) {
			if ( ! $versions->set_index_status( $version_id, VersionRepository::INDEX_FAILED ) ) {
				$this->log_failure( sprintf( 'Index status could not be updated for version %d.', $version_id ) );
			}
			$this->log_failure( sprintf( 'Indexing source could not be read for version %d.', $version_id ) );
			return;
		}

		$extension = strtolower( (string) pathinfo( (string) $version['file_path'], PATHINFO_EXTENSION ) );
		$extractor = $this->plugin->extractors()->find( (string) $version['mime_type'], $extension );
		if ( null === $extractor ) {
			if ( ! $versions->set_index_status( $version_id, VersionRepository::INDEX_UNSUPPORTED ) ) {
				$this->log_failure( sprintf( 'Index status could not be updated for version %d.', $version_id ) );
			}
			return;
		}

		$text = $extractor->extract( $absolute );
		if ( is_wp_error( $text ) ) {
			if ( ! $versions->set_index_status( $version_id, VersionRepository::INDEX_FAILED ) ) {
				$this->log_failure( sprintf( 'Index status could not be updated for version %d.', $version_id ) );
			}
			$this->log_failure( sprintf( 'Indexing failed for version %d: %s', $version_id, $text->get_error_message() ) );
			return;
		}

		if ( ! $this->content->upsert( $document_id, $version_id, (string) $text ) ) {
			$this->log_failure( sprintf( 'Indexed content could not be saved for version %d.', $version_id ) );
			return;
		}
		if ( ! $versions->set_index_status( $version_id, VersionRepository::INDEX_DONE ) ) {
			$this->log_failure( sprintf( 'Index status could not be updated for version %d.', $version_id ) );
			return;
		}
		if ( ! $this->plugin->audit()->log( AuditLogger::ACTION_INDEXED, $document_id, $version_id, array( 'chars' => strlen( (string) $text ) ) ) ) {
			$this->log_failure( sprintf( 'Index audit entry could not be saved for version %d.', $version_id ) );
		}
	}

	/**
	 * Logs background failures even when debug logging is disabled.
	 *
	 * @param string $message Error description.
	 */
	private function log_failure( string $message ): void {
		if ( function_exists( 'ahx_wp_core_log' ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			$this->plugin->log( 'warning', $message );
			return;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Background indexing has no interactive error channel.
		error_log( '[ahx_wp_dms] [warning] ' . $message );
	}
}
