<?php
/**
 * Repository for extracted document content.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

use AHX\DMS\Database\Schema;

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
	 */
	public function upsert( int $document_id, int $version_id, string $content ): void {
		global $wpdb;
		$table = Schema::table( 'content' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->delete().
		$wpdb->delete( $table, array( 'version_id' => $version_id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->insert().
		$wpdb->insert(
			$table,
			array(
				'document_id'  => $document_id,
				'version_id'   => $version_id,
				'content'      => $content,
				'extracted_at' => current_time( 'mysql', true ),
			)
		);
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
	 * @param string $term  Search term.
	 * @param int    $limit Maximum ids.
	 * @return int[]
	 */
	public function search_document_ids( string $term, int $limit = 500 ): array {
		global $wpdb;
		$table = Schema::table( 'content' );
		$term  = trim( $term );
		if ( '' === $term ) {
			return array();
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name; values prepared.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT document_id FROM {$table} WHERE MATCH(content) AGAINST(%s IN NATURAL LANGUAGE MODE) LIMIT %d",
				$term,
				$limit
			)
		);
		if ( ! is_array( $ids ) || array() === $ids ) {
			// Fallback for very short terms or stopwords that full-text ignores.
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			$ids  = $wpdb->get_col(
				$wpdb->prepare( "SELECT DISTINCT document_id FROM {$table} WHERE content LIKE %s LIMIT %d", $like, $limit )
			);
		}
		// phpcs:enable
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}
}
