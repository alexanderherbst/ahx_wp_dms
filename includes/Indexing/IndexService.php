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
		$version_id  = (int) $version['id'];
		$document_id = (int) $version['document_id'];
		$versions    = $this->plugin->versions();

		$absolute = $this->plugin->storage()->absolute_path( (string) $version['file_path'] );
		if ( is_wp_error( $absolute ) || ! is_readable( $absolute ) ) {
			$versions->set_index_status( $version_id, VersionRepository::INDEX_FAILED );
			return;
		}

		$extension = strtolower( (string) pathinfo( (string) $version['file_path'], PATHINFO_EXTENSION ) );
		$extractor = $this->plugin->extractors()->find( (string) $version['mime_type'], $extension );
		if ( null === $extractor ) {
			$versions->set_index_status( $version_id, VersionRepository::INDEX_UNSUPPORTED );
			return;
		}

		$text = $extractor->extract( $absolute );
		if ( is_wp_error( $text ) ) {
			$versions->set_index_status( $version_id, VersionRepository::INDEX_FAILED );
			$this->plugin->log( 'warning', sprintf( 'Indexing failed for version %d: %s', $version_id, $text->get_error_message() ) );
			return;
		}

		$this->content->upsert( $document_id, $version_id, (string) $text );
		$versions->set_index_status( $version_id, VersionRepository::INDEX_DONE );
		$this->plugin->audit()->log( AuditLogger::ACTION_INDEXED, $document_id, $version_id, array( 'chars' => strlen( (string) $text ) ) );
	}
}
