<?php
/**
 * Repository for file versions of documents.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access to the ahx_dms_versions table.
 */
final class VersionRepository {

	public const INDEX_PENDING     = 'pending';
	public const INDEX_DONE        = 'done';
	public const INDEX_FAILED      = 'failed';
	public const INDEX_UNSUPPORTED = 'unsupported';

	/**
	 * Inserts a new version row.
	 *
	 * @param int                  $document_id Document id.
	 * @param array<string, mixed> $data        Version data.
	 * @return int|\WP_Error New version id.
	 */
	public function insert( int $document_id, array $data ) {
		global $wpdb;
		$row = array(
			'document_id'       => $document_id,
			'version_no'        => $this->next_version_no( $document_id ),
			'file_path'         => (string) $data['file_path'],
			'original_filename' => sanitize_file_name( (string) $data['original_filename'] ),
			'mime_type'         => sanitize_text_field( (string) $data['mime_type'] ),
			'file_size'         => absint( $data['file_size'] ?? 0 ),
			'sha256'            => preg_match( '/^[0-9a-f]{64}$/', (string) ( $data['sha256'] ?? '' ) ) ? (string) $data['sha256'] : '',
			'index_status'      => self::INDEX_PENDING,
			'created_by'        => get_current_user_id(),
			'created_at'        => current_time( 'mysql', true ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->insert().
		$result = $wpdb->insert( Schema::table( 'versions' ), $row );
		if ( false === $result ) {
			return new \WP_Error( 'ahx_dms_version_insert', __( 'The file version could not be saved.', 'ahx-wp-dms' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Returns the next version number for a document.
	 *
	 * @param int $document_id Document id.
	 */
	public function next_version_no( int $document_id ): int {
		global $wpdb;
		$table = Schema::table( 'versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name, value prepared.
		$max = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(version_no) FROM {$table} WHERE document_id = %d", $document_id ) );
		return ( (int) $max ) + 1;
	}

	/**
	 * Returns one version row or null.
	 *
	 * @param int $version_id Version id.
	 * @return array<string, mixed>|null
	 */
	public function get( int $version_id ): ?array {
		global $wpdb;
		$table = Schema::table( 'versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name, value prepared.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $version_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Returns the latest version of a document or null.
	 *
	 * @param int $document_id Document id.
	 * @return array<string, mixed>|null
	 */
	public function latest( int $document_id ): ?array {
		global $wpdb;
		$table = Schema::table( 'versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name, value prepared.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE document_id = %d ORDER BY version_no DESC LIMIT 1", $document_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Returns all versions of a document, newest first.
	 *
	 * @param int $document_id Document id.
	 * @return array<int, array<string, mixed>>
	 */
	public function for_document( int $document_id ): array {
		global $wpdb;
		$table = Schema::table( 'versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name, value prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE document_id = %d ORDER BY version_no DESC", $document_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Updates the index status of a version.
	 *
	 * @param int    $version_id Version id.
	 * @param string $status     New status.
	 * @return bool Whether the status was updated.
	 */
	public function set_index_status( int $version_id, string $status ): bool {
		global $wpdb;
		$valid = array( self::INDEX_PENDING, self::INDEX_DONE, self::INDEX_FAILED, self::INDEX_UNSUPPORTED );
		if ( ! in_array( $status, $valid, true ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->update().
		return 1 === $wpdb->update( Schema::table( 'versions' ), array( 'index_status' => $status ), array( 'id' => $version_id ) );
	}

	/**
	 * Requeues a failed version if it still belongs to the published document.
	 *
	 * @return int|\WP_Error Number of changed rows or a database error.
	 */
	public function requeue_failed( int $document_id, int $version_id ) {
		global $wpdb;
		$table = Schema::table( 'versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin and WordPress table names are controlled; values are bound.
		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} v INNER JOIN {$wpdb->posts} p ON p.ID = v.document_id
				SET v.index_status = %s
				WHERE v.id = %d AND v.document_id = %d AND v.index_status = %s AND p.post_type = %s AND p.post_status = %s",
				self::INDEX_PENDING,
				$version_id,
				$document_id,
				self::INDEX_FAILED,
				PostTypes::POST_TYPE,
				'publish'
			)
		);
		if ( false === $result ) {
			return new \WP_Error( 'ahx_dms_index_retry_write', __( 'The retry could not be confirmed. Reload and check the version before trying again.', 'ahx-wp-dms' ) );
		}
		return $result;
	}

	/**
	 * Returns pending versions for the index queue.
	 *
	 * @param int      $limit      Maximum rows.
	 * @param int      $after_id   Return versions after this id.
	 * @param int|null $through_id Optional inclusive upper id.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public function pending( int $limit = 5, int $after_id = 0, ?int $through_id = null ) {
		global $wpdb;
		$table = Schema::table( 'versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name, values prepared.
		$query = null === $through_id
			? $wpdb->prepare( "SELECT * FROM {$table} WHERE index_status = %s AND id > %d ORDER BY id ASC LIMIT %d", self::INDEX_PENDING, $after_id, $limit )
			: $wpdb->prepare( "SELECT * FROM {$table} WHERE index_status = %s AND id > %d AND id <= %d ORDER BY id ASC LIMIT %d", self::INDEX_PENDING, $after_id, $through_id, $limit );
		$rows = $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared -- Both branches use prepared SQL.
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			return new \WP_Error( 'ahx_dms_index_queue_read', __( 'The indexing queue could not be read.', 'ahx-wp-dms' ) );
		}
		return $rows;
	}

	/**
	 * Returns the greatest currently pending version id, or zero when the queue is empty.
	 *
	 * @return int|\WP_Error
	 */
	public function highest_pending_id() {
		global $wpdb;
		$table = Schema::table( 'versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is controlled, status is bound.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM {$table} WHERE index_status = %s", self::INDEX_PENDING ) );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_index_queue_read', __( 'The indexing queue could not be read.', 'ahx-wp-dms' ) );
		}
		if ( null === $value ) {
			return 0;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/D', $value ) || (string) (int) $value !== $value ) {
			return new \WP_Error( 'ahx_dms_index_queue_read', __( 'The indexing queue could not be read.', 'ahx-wp-dms' ) );
		}
		return (int) $value;
	}

	/**
	 * Reads a still-pending version whose document still exists.
	 *
	 * @param int $version_id Version id.
	 * @return array<string, mixed>|null|\WP_Error
	 */
	public function pending_for_indexing( int $version_id ) {
		global $wpdb;
		$table = Schema::table( 'versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are controlled; values are bound.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT v.* FROM {$table} v INNER JOIN {$wpdb->posts} p ON p.ID = v.document_id
				WHERE v.id = %d AND v.index_status = %s AND p.post_type = %s",
				$version_id,
				self::INDEX_PENDING,
				PostTypes::POST_TYPE
			),
			ARRAY_A
		);
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_index_version_read', __( 'The indexing version could not be read.', 'ahx-wp-dms' ) );
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Finds versions with the given file hash (duplicate detection).
	 *
	 * @param string $sha256 File hash.
	 * @return array<int, array<string, mixed>>
	 */
	public function find_by_hash( string $sha256 ): array {
		global $wpdb;
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $sha256 ) ) {
			return array();
		}
		$table = Schema::table( 'versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name, value prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE sha256 = %s", $sha256 ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Deletes all version rows of a document and returns them.
	 *
	 * @param int $document_id Document id.
	 * @return array<int, array<string, mixed>> The removed rows (for file cleanup).
	 */
	public function delete_for_document( int $document_id ): array {
		global $wpdb;
		$rows = $this->for_document( $document_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->delete().
		$wpdb->delete( Schema::table( 'versions' ), array( 'document_id' => $document_id ), array( '%d' ) );
		return $rows;
	}
}
