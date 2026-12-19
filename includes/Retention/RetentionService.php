<?php
/**
 * Retention rules, trash lifecycle and file cleanup.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Retention;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Domain\DocumentRepository;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Indexing\ContentRepository;
use AHX\DMS\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enforces retention periods (no permanent deletion before expiry),
 * audits trash/restore events and cleans up files on deletion.
 */
final class RetentionService {

	public const REVIEW_OPTION = 'ahx_dms_retention_review';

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
	 * Registers lifecycle hooks.
	 */
	public function register_hooks(): void {
		add_filter( 'pre_delete_post', array( $this, 'guard_permanent_delete' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'cleanup_on_delete' ), 10, 2 );
		add_action( 'trashed_post', array( $this, 'audit_trashed' ) );
		add_action( 'untrashed_post', array( $this, 'audit_restored' ) );
	}

	/**
	 * Returns the retention date of a document ('' when none).
	 *
	 * @param int $post_id Document id.
	 */
	public function retention_until( int $post_id ): string {
		return (string) get_post_meta( $post_id, DocumentRepository::META_RETENTION_UNTIL, true );
	}

	/**
	 * Whether a document is currently protected against permanent deletion.
	 *
	 * @param int $post_id Document id.
	 */
	public function is_protected( int $post_id ): bool {
		$until = $this->retention_until( $post_id );
		if ( '' === $until ) {
			return false;
		}
		$protected = $until >= gmdate( 'Y-m-d' );

		/**
		 * Filters whether a document is protected by its retention period.
		 *
		 * @param bool   $protected Protection state.
		 * @param int    $post_id   Document id.
		 * @param string $until     Retention date (Y-m-d).
		 */
		return (bool) apply_filters( 'ahx_dms_retention_is_protected', $protected, $post_id, $until );
	}

	/**
	 * Applies the default retention period to a new document when configured.
	 *
	 * @param int $post_id Document id.
	 * @return bool Whether the configured default is present.
	 */
	public function apply_default_retention( int $post_id ): bool {
		$years = (int) $this->plugin->options()->get( 'retention_default_years', 0 );
		if ( $years <= 0 || '' !== $this->retention_until( $post_id ) ) {
			return true;
		}
		$until = gmdate( 'Y-m-d', strtotime( sprintf( '+%d years', $years ) ) );
		update_post_meta( $post_id, DocumentRepository::META_RETENTION_UNTIL, $until );
		$values = get_post_meta( $post_id, DocumentRepository::META_RETENTION_UNTIL, false );
		return is_array( $values ) && array( $until ) === $values;
	}

	/**
	 * Blocks permanent deletion of protected documents.
	 *
	 * @param \WP_Post|false|null $delete      Short-circuit value.
	 * @param \WP_Post            $post        Post object.
	 * @param bool                $force_delete Whether this is a permanent deletion.
	 * @return \WP_Post|false|null
	 */
	public function guard_permanent_delete( $delete, $post, $force_delete ) {
		if ( ! $post instanceof \WP_Post || PostTypes::POST_TYPE !== $post->post_type ) {
			return $delete;
		}
		if ( defined( 'AHX_DMS_UNINSTALLING' ) ) {
			return $delete;
		}
		if ( $force_delete && $this->is_protected( (int) $post->ID ) ) {
			return false;
		}
		if ( is_wp_error( $this->plugin->storage()->begin_write() ) ) {
			return false;
		}
		if ( is_wp_error( $this->plugin->storage()->begin_folder_write() ) ) {
			return false;
		}
		return $delete;
	}

	/**
	 * Removes files, versions and index content when a document is deleted.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post object.
	 */
	public function cleanup_on_delete( int $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || PostTypes::POST_TYPE !== $post->post_type ) {
			return;
		}
		$versions = $this->plugin->versions()->delete_for_document( $post_id );
		foreach ( $versions as $version ) {
			$this->plugin->storage()->delete( (string) $version['file_path'] );
		}
		( new ContentRepository() )->delete_for_document( $post_id );
		// The audit trail is kept on purpose (traceability of deletions).
		$this->plugin->audit()->log( AuditLogger::ACTION_DELETED, $post_id, 0, array( 'versions_removed' => count( $versions ) ) );
		$this->remove_from_review( $post_id );
	}

	/**
	 * Audits trash events.
	 *
	 * @param int $post_id Post id.
	 */
	public function audit_trashed( int $post_id ): void {
		if ( PostTypes::POST_TYPE === get_post_type( $post_id ) ) {
			$this->plugin->audit()->log( AuditLogger::ACTION_TRASHED, $post_id );
		}
	}

	/**
	 * Audits restore events.
	 *
	 * @param int $post_id Post id.
	 */
	public function audit_restored( int $post_id ): void {
		if ( PostTypes::POST_TYPE === get_post_type( $post_id ) ) {
			$this->plugin->audit()->log( AuditLogger::ACTION_RESTORED, $post_id );
		}
	}

	/**
	 * Daily cron: collects documents whose retention expired for review.
	 */
	public function run_daily_check(): void {
		$today   = gmdate( 'Y-m-d' );
		$query   = new \WP_Query(
			array(
				'post_type'                => PostTypes::POST_TYPE,
				'post_status'              => array( 'publish', 'trash' ),
				'posts_per_page'           => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded daily cron batch.
				'fields'                   => 'ids',
				'no_found_rows'            => true,
				'_ahx_dms_access_filtered' => true,
				'meta_query'               => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded daily cron query.
					array(
						'key'     => DocumentRepository::META_RETENTION_UNTIL,
						'value'   => $today,
						'compare' => '<',
						'type'    => 'DATE',
					),
				),
			)
		);
		$expired = array_map( 'intval', $query->posts );
		update_option( self::REVIEW_OPTION, $expired, false );
	}

	/**
	 * Returns document ids whose retention period has expired.
	 *
	 * @return int[]
	 */
	public function review_list(): array {
		$list = $this->stored_review_list();
		return array_values(
			array_filter(
				$list,
				array( $this->plugin->document_access(), 'can_read' )
			)
		);
	}

	/**
	 * Removes a document from the review list.
	 *
	 * @param int $post_id Document id.
	 */
	private function remove_from_review( int $post_id ): void {
		$list = $this->stored_review_list();
		$new  = array_values( array_diff( $list, array( $post_id ) ) );
		if ( $new !== $list ) {
			update_option( self::REVIEW_OPTION, $new, false );
		}
	}

	/**
	 * Returns the unfiltered persisted review list for internal updates.
	 *
	 * @return int[]
	 */
	private function stored_review_list(): array {
		$list = get_option( self::REVIEW_OPTION, array() );
		return is_array( $list ) ? array_map( 'intval', $list ) : array();
	}
}
