<?php
/**
 * Repository for audit log entries.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Audit;

use AHX\DMS\Database\Schema;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Security\DocumentAccessPolicy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access to the ahx_dms_audit table.
 */
final class AuditRepository {

	/**
	 * Visibility policy used for document-scoped audit queries.
	 *
	 * @var DocumentAccessPolicy|null
	 */
	private ?DocumentAccessPolicy $document_access;

	/**
	 * Creates the audit repository.
	 *
	 * @param DocumentAccessPolicy|null $document_access Document visibility policy.
	 */
	public function __construct( ?DocumentAccessPolicy $document_access = null ) {
		$this->document_access = $document_access;
	}

	/**
	 * Inserts an audit entry.
	 *
	 * @param array<string, mixed> $row Prepared row.
	 * @return bool Whether the entry was saved.
	 */
	public function insert( array $row ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->insert().
		return false !== $wpdb->insert( Schema::table( 'audit' ), $row );
	}

	/**
	 * Queries audit entries.
	 *
	 * @param array<string, mixed> $args document_id, action, user_id, paged, per_page.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}|\WP_Error
	 */
	public function query( array $args = array() ): array|\WP_Error {
		global $wpdb;
		$table    = Schema::table( 'audit' );
		$where    = array( '1=1' );
		$values   = array();
		$per_page = max( 1, min( 200, absint( $args['per_page'] ?? 50 ) ) );
		$paged    = max( 1, absint( $args['paged'] ?? 1 ) );

		if ( ! empty( $args['document_id'] ) ) {
			$where[]  = 'a.document_id = %d';
			$values[] = absint( $args['document_id'] );
		}
		if ( ! empty( $args['action'] ) ) {
			$where[]  = 'a.action = %s';
			$values[] = sanitize_key( (string) $args['action'] );
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'a.user_id = %d';
			$values[] = absint( $args['user_id'] );
		}
		if ( ! empty( $args['visible_documents'] ) && ! current_user_can( 'manage_options' ) ) {
			$document_access = $this->document_access ?? new DocumentAccessPolicy();
			$visibility      = $document_access->sql_visibility_clause( 'p' );
			$where[]         = "(a.document_id = 0 OR EXISTS (SELECT 1 FROM {$wpdb->posts} p WHERE p.ID = a.document_id AND p.post_type = %s AND {$visibility['sql']}))";
			$values[]        = PostTypes::POST_TYPE;
			$values          = array_merge( $values, $visibility['values'] );
		}

		$where_sql = implode( ' AND ', $where );
		$offset    = ( $paged - 1 ) * $per_page;

		$suppression = $wpdb->suppress_errors( true );
		try {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Conditions and placeholders are built from validated internal fragments.
			if ( array() === $values ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The table and empty condition are plugin-controlled; there are no values to bind.
				$total = $wpdb->get_var( "SELECT COUNT(*) FROM {$table} a WHERE {$where_sql}" );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This custom-table aggregate uses the prepared condition values.
				$total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} a WHERE {$where_sql}", $values ) );
			}
			if ( null === $total || '' !== $wpdb->last_error ) {
				return new \WP_Error( 'ahx_dms_audit_read', __( 'The audit log could not be read.', 'ahx-wp-dms' ) );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The bounded audit page uses a plugin-owned table and prepared filters.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT a.* FROM {$table} a WHERE {$where_sql} ORDER BY a.id DESC LIMIT %d OFFSET %d",
					array_merge( $values, array( $per_page, $offset ) )
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
				return new \WP_Error( 'ahx_dms_audit_read', __( 'The audit log could not be read.', 'ahx-wp-dms' ) );
			}
		} finally {
			$wpdb->suppress_errors( $suppression );
		}

		return array(
			'rows'  => $rows,
			'total' => (int) $total,
		);
	}

	/**
	 * Anonymizes audit entries of a user (privacy eraser).
	 *
	 * @param int $user_id User id.
	 * @return int|\WP_Error Number of anonymized rows.
	 */
	public function anonymize_user( int $user_id ) {
		global $wpdb;
		if ( $user_id < 1 ) {
			return new \WP_Error( 'ahx_dms_audit_identity', __( 'The audit log could not be updated.', 'ahx-wp-dms' ) );
		}
		$suppression = $wpdb->suppress_errors( true );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table, values prepared by $wpdb->update().
			$updated = $wpdb->update( Schema::table( 'audit' ), array( 'user_id' => 0 ), array( 'user_id' => $user_id ), array( '%d' ), array( '%d' ) );
		} finally {
			$wpdb->suppress_errors( $suppression );
		}
		if ( false === $updated ) {
			return new \WP_Error( 'ahx_dms_audit_update', __( 'The audit log could not be updated.', 'ahx-wp-dms' ) );
		}
		return (int) $updated;
	}

	/**
	 * Returns audit entries of a user (privacy exporter).
	 *
	 * @param int $user_id User id.
	 * @param int $paged   Page number (1-based).
	 * @param int $per_page Page size.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public function for_user( int $user_id, int $paged = 1, int $per_page = 100 ) {
		global $wpdb;
		if ( $user_id < 1 || $paged < 1 || $per_page < 1 ) {
			return new \WP_Error( 'ahx_dms_audit_identity', __( 'The audit log could not be read.', 'ahx-wp-dms' ) );
		}
		$paged       = min( 1000000, $paged );
		$per_page    = min( 200, $per_page );
		$offset      = ( $paged - 1 ) * $per_page;
		$table       = Schema::table( 'audit' );
		$suppression = $wpdb->suppress_errors( true );
		try {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, document_id, version_id, action, details, created_at FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT %d OFFSET %d",
					$user_id,
					$per_page,
					$offset
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} finally {
			$wpdb->suppress_errors( $suppression );
		}
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			return new \WP_Error( 'ahx_dms_audit_read', __( 'The audit log could not be read.', 'ahx-wp-dms' ) );
		}
		return $rows;
	}
}
