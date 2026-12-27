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
use AHX\DMS\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Processes pending file versions and stores their extracted text.
 */
final class IndexService {

	private const BATCH_SIZE       = 5;
	private const TIME_BUDGET_SECS = 20;

	public const CURSOR_OPTION = 'ahx_dms_index_cursor';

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
	 * Requeues one failed version without changing its stored content.
	 *
	 * @return true|\WP_Error
	 */
	public function retry_failed( int $document_id, int $version_id ) {
		if ( ! current_user_can( Capabilities::READ ) || ! current_user_can( Capabilities::EDIT ) ) {
			return new \WP_Error( 'ahx_dms_index_retry_forbidden', __( 'You are not allowed to perform this action.', 'ahx-wp-dms' ) );
		}
		$storage = $this->plugin->storage();
		$locked  = $storage->begin_write();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		return $storage->with_folder_write_lock(
			function () use ( $document_id, $version_id ) {
				if (
					! $this->plugin->documents()->is_document( $document_id ) ||
					! $this->plugin->document_access()->can_read( $document_id ) ||
					'publish' !== get_post_status( $document_id )
				) {
					return new \WP_Error( 'ahx_dms_index_retry_document', __( 'Document not found.', 'ahx-wp-dms' ) );
				}
				$updated = $this->plugin->versions()->requeue_failed( $document_id, $version_id );
				if ( is_wp_error( $updated ) ) {
					return $updated;
				}
				if ( 1 !== $updated ) {
					return new \WP_Error( 'ahx_dms_index_retry_conflict', __( 'The version is no longer eligible for retry. Reload the document.', 'ahx-wp-dms' ) );
				}
				if ( ! $this->plugin->audit()->log( AuditLogger::ACTION_INDEX_RETRY, $document_id, $version_id ) ) {
					$this->log_failure( sprintf( 'Index retry audit entry could not be saved for version %d.', $version_id ) );
					return new \WP_Error( 'ahx_dms_index_retry_audit', __( 'The version was queued, but its audit entry could not be saved. Check the version before trying again.', 'ahx-wp-dms' ) );
				}
				return true;
			}
		);
	}

	/**
	 * Processes a batch of pending versions (cron callback).
	 */
	public function process_queue(): void {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'index-queue' );
		if ( is_wp_error( $lock ) ) {
			$this->log_failure( 'Indexing queue lock unavailable.' );
			return;
		}
		try {
			wp_cache_delete( self::CURSOR_OPTION, 'options' );
			$state = $this->read_cursor();
			if ( is_wp_error( $state ) ) {
				$this->log_failure( 'Indexing queue cursor could not be read: ' . $state->get_error_code() );
				return;
			}
			$started = time();
			if ( 0 === $state['through'] ) {
				$state['through'] = $this->plugin->versions()->highest_pending_id();
				if ( is_wp_error( $state['through'] ) ) {
					$this->log_failure( 'Indexing queue could not be read.' );
					return;
				}
				if ( $state['cursor'] > $state['through'] ) {
					$state['cursor'] = 0;
				}
			}
			$pending = $this->plugin->versions()->pending( self::BATCH_SIZE, $state['cursor'], $state['through'] );
			if ( is_wp_error( $pending ) ) {
				$this->log_failure( 'Indexing queue could not be read.' );
				return;
			}
			if ( array() === $pending && 0 !== $state['cursor'] ) {
				$state = array(
					'cursor'  => 0,
					'through' => $this->plugin->versions()->highest_pending_id(),
				);
				if ( is_wp_error( $state['through'] ) ) {
					$this->log_failure( 'Indexing queue could not be read.' );
					return;
				}
				$pending = $this->plugin->versions()->pending( self::BATCH_SIZE, 0, $state['through'] );
				if ( is_wp_error( $pending ) ) {
					$this->log_failure( 'Indexing queue could not be read.' );
					return;
				}
			}
			foreach ( $pending as $version ) {
				if ( ( time() - $started ) > self::TIME_BUDGET_SECS ) {
					break;
				}
				$version_id = (int) $version['id'];
				$state['cursor'] = $version_id;
				update_option( self::CURSOR_OPTION, $state['cursor'] . ':' . $state['through'], false );
				$saved_cursor = $this->read_cursor();
				if ( is_wp_error( $saved_cursor ) || $saved_cursor !== $state ) {
					$this->log_failure( 'Indexing queue cursor could not be saved.' );
					return;
				}
				$this->index_version( $version );
			}
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the queue lock.
		}
	}

	/**
	 * Reads and validates the persisted cycle state, including legacy numeric cursors.
	 *
	 * @return array{cursor:int, through:int}|\WP_Error
	 */
	private function read_cursor() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The queue needs to distinguish an absent option from a read failure.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::CURSOR_OPTION ) );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_index_cursor_read' );
		}
		if ( null === $value ) {
			return array( 'cursor' => 0, 'through' => 0 );
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(0|[1-9][0-9]*)(?::(0|[1-9][0-9]*))?$/D', $value, $matches ) ) {
			return new \WP_Error( 'ahx_dms_index_cursor_invalid' );
		}
		$cursor  = (int) $matches[1];
		$through = isset( $matches[2] ) ? (int) $matches[2] : 0;
		if ( (string) $cursor !== $matches[1] || ( isset( $matches[2] ) && ( (string) $through !== $matches[2] || $cursor > $through ) ) ) {
			return new \WP_Error( 'ahx_dms_index_cursor_invalid' );
		}
		return array( 'cursor' => $cursor, 'through' => $through );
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
