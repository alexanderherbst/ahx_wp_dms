<?php
/**
 * Combined metadata and full-text search.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

use AHX\DMS\Domain\DocumentRepository;
use AHX\DMS\Domain\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves a free-text query to matching document ids
 * (title, reference, notes, correspondent and full-text content).
 */
final class SearchService {

	private const LIMIT = 500;

	/**
	 * Returns ids of documents matching the term.
	 *
	 * @param string $term Search term.
	 * @return int[]
	 */
	public function document_ids_matching( string $term ): array {
		global $wpdb;
		$term = trim( $term );
		if ( '' === $term ) {
			return array();
		}
		$like = '%' . $wpdb->esc_like( $term ) . '%';

		// Title match.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Performance-critical search across core tables; values prepared.
		$title_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title LIKE %s LIMIT %d",
				PostTypes::POST_TYPE,
				$like,
				self::LIMIT
			)
		);

		// Metadata match (reference, notes).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Performance-critical search across core tables; values prepared.
		$meta_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = %s
				 WHERE pm.meta_key IN (%s, %s) AND pm.meta_value LIKE %s LIMIT %d",
				PostTypes::POST_TYPE,
				DocumentRepository::META_REFERENCE,
				DocumentRepository::META_NOTES,
				$like,
				self::LIMIT
			)
		);

		// Correspondent term name match.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Performance-critical search across core tables; values prepared.
		$term_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT tr.object_id FROM {$wpdb->term_relationships} tr
				 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
				 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				 WHERE t.name LIKE %s LIMIT %d",
				PostTypes::TAX_CORRESPONDENT,
				$like,
				self::LIMIT
			)
		);

		// Full-text content match.
		$content_ids = ( new ContentRepository() )->search_document_ids( $term, self::LIMIT );

		$all = array_merge(
			is_array( $title_ids ) ? $title_ids : array(),
			is_array( $meta_ids ) ? $meta_ids : array(),
			is_array( $term_ids ) ? $term_ids : array(),
			$content_ids
		);

		return array_values( array_unique( array_map( 'intval', $all ) ) );
	}
}
