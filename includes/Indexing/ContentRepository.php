<?php
/**
 * Repository for extracted document content.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

use AHX\DMS\Database\Schema;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Mail\OriginalMessage;
use AHX\DMS\Security\DocumentAccessPolicy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access to the ahx_dms_content table (full-text index).
 */
final class ContentRepository {

	/**
	 * Inserts or replaces the content of a version.
	 *
	 * @param int    $document_id Document id.
	 * @param int    $version_id  Version id.
	 * @param string $content     Extracted text.
	 * @return bool Whether the content was stored.
	 */
	public function upsert( int $document_id, int $version_id, string $content ): bool {
		global $wpdb;
		$table        = Schema::table( 'content' );
		$extracted_at = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name is controlled by Schema; all values are bound.
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (document_id, version_id, content, extracted_at)
				VALUES (%d, %d, %s, %s)
				ON DUPLICATE KEY UPDATE document_id = %d, content = %s, extracted_at = %s",
				$document_id,
				$version_id,
				$content,
				$extracted_at,
				$document_id,
				$content,
				$extracted_at
			)
		);
		return false !== $result;
	}

	/**
	 * Deletes all content rows of a document.
	 *
	 * @param int $document_id Document id.
	 */
	public function delete_for_document( int $document_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->delete().
		$wpdb->delete( Schema::table( 'content' ), array( 'document_id' => $document_id ), array( '%d' ) );
	}

	/**
	 * Returns document ids whose content matches the search term.
	 *
	 * @param string                    $term  Search term.
	 * @param int                       $limit Maximum ids.
	 * @param DocumentAccessPolicy|null $document_access Document visibility policy.
	 * @param string                    $view Document or archived e-mail view.
	 * @param string                    $folder_assignment Folder assignment filter.
	 * @return int[]
	 */
	public function search_document_ids( string $term, int $limit = 500, ?DocumentAccessPolicy $document_access = null, string $view = 'documents', string $folder_assignment = 'all' ): array {
		global $wpdb;
		$table = Schema::table( 'content' );
		$term  = trim( $term );
		if ( '' === $term ) {
			return array();
		}
		$document_access = $document_access ?? new DocumentAccessPolicy();
		$visibility      = $document_access->sql_visibility_clause( 'p' );
		$mail_scope      = OriginalMessage::search_sql( $view );
		$folder_scope    = SearchService::folder_assignment_sql( $folder_assignment );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table and visibility SQL are fixed; all external values are bound.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT c.document_id FROM {$table} c
				 INNER JOIN {$wpdb->posts} p ON p.ID = c.document_id AND p.post_type = %s
				 WHERE MATCH(c.content) AGAINST(%s IN NATURAL LANGUAGE MODE) AND {$visibility['sql']} AND {$mail_scope} AND {$folder_scope} LIMIT %d",
				array_merge(
					array( PostTypes::POST_TYPE, $term ),
					$visibility['values'],
					array( $limit )
				)
			)
		);
		if ( ! is_array( $ids ) || array() === $ids ) {
			// Fallback for very short terms or stopwords that full-text ignores.
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table and visibility SQL are fixed; all external values are bound.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT c.document_id FROM {$table} c
					 INNER JOIN {$wpdb->posts} p ON p.ID = c.document_id AND p.post_type = %s
					 WHERE c.content LIKE %s AND {$visibility['sql']} AND {$mail_scope} AND {$folder_scope} LIMIT %d",
					array_merge(
						array( PostTypes::POST_TYPE, $like ),
						$visibility['values'],
						array( $limit )
					)
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}
}
