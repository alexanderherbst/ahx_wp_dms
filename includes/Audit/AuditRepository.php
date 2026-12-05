<?php
/**
 * Repository for audit log entries.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Audit;

use AHX\DMS\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access to the ahx_dms_audit table.
 */
final class AuditRepository {

	/**
	 * Inserts an audit entry.
	 *
	 * @param array<string, mixed> $row Prepared row.
	 */
	public function insert( array $row ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->insert().
		$wpdb->insert( Schema::table( 'audit' ), $row );
	}

	/**
	 * Queries audit entries.
	 *
	 * @param array<string, mixed> $args document_id, action, user_id, paged, per_page.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function query( array $args = array() ): array {
		global $wpdb;
		$table    = Schema::table( 'audit' );
		$where    = array( '1=1' );
		$values   = array();
		$per_page = max( 1, min( 200, absint( $args['per_page'] ?? 50 ) ) );
		$paged    = max( 1, absint( $args['paged'] ?? 1 ) );

		if ( ! empty( $args['document_id'] ) ) {
			$where[]  = 'document_id = %d';
			$values[] = absint( $args['document_id'] );
		}
		if ( ! empty( $args['action'] ) ) {
			$where[]  = 'action = %s';
			$values[] = sanitize_key( (string) $args['action'] );
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'user_id = %d';
			$values[] = absint( $args['user_id'] );
		}

		$where_sql = implode( ' AND ', $where );
		$offset    = ( $paged - 1 ) * $per_page;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Custom table name; conditions and placeholders are built and prepared above.
		if ( array() === $values ) {
			$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}" );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, $offset ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $values ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $values, array( $per_page, $offset ) ) ), ARRAY_A );
		}
		// phpcs:enable

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Anonymizes audit entries of a user (privacy eraser).
	 *
	 * @param int $user_id User id.
	 * @return int Number of anonymized rows.
	 */
	public function anonymize_user( int $user_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->update().
		$updated = $wpdb->update( Schema::table( 'audit' ), array( 'user_id' => 0 ), array( 'user_id' => $user_id ), array( '%d' ), array( '%d' ) );
		return (int) $updated;
	}

	/**
	 * Returns audit entries of a user (privacy exporter).
	 *
	 * @param int $user_id User id.
	 * @param int $paged   Page number (1-based).
	 * @param int $per_page Page size.
	 * @return array<int, array<string, mixed>>
	 */
	public function for_user( int $user_id, int $paged = 1, int $per_page = 100 ): array {
		$result = $this->query(
			array(
				'user_id'  => $user_id,
				'paged'    => $paged,
				'per_page' => $per_page,
			)
		);
		return $result['rows'];
	}
}
