<?php
/**
 * Combined metadata and full-text search.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

use AHX\DMS\Domain\DocumentRepository;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Mail\OriginalMessage;
use AHX\DMS\Security\DocumentAccessPolicy;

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
	 * Applies the current user's document visibility constraints.
	 *
	 * @var DocumentAccessPolicy
	 */
	private DocumentAccessPolicy $document_access;

	/**
	 * Creates the search service.
	 *
	 * @param DocumentAccessPolicy|null $document_access Document visibility policy.
	 */
	public function __construct( ?DocumentAccessPolicy $document_access = null ) {
		$this->document_access = $document_access ?? new DocumentAccessPolicy();
	}

	/**
	 * Returns ids of documents matching the term.
	 *
	 * @param string $term              Search term.
	 * @param string $view              Document or archived e-mail view.
	 * @param string $folder_assignment Folder assignment filter.
	 * @return int[]
	 */
	public function document_ids_matching( string $term, string $view = 'documents', string $folder_assignment = 'all' ): array {
		global $wpdb;
		$term = trim( $term );
		if ( '' === $term ) {
			return array();
		}
		$like         = '%' . $wpdb->esc_like( $term ) . '%';
		$visibility   = $this->document_access->sql_visibility_clause( 'p' );
		$mail_scope   = OriginalMessage::search_sql( $view );
		$folder_scope = self::folder_assignment_sql( $folder_assignment );

		// Title match.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Visibility SQL is a fixed internal fragment paired with its values.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed visibility SQL is paired with its bound values.
		$title_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_title LIKE %s AND {$visibility['sql']} AND {$mail_scope} AND {$folder_scope} LIMIT %d",
				array_merge(
					array( PostTypes::POST_TYPE, $like ),
					$visibility['values'],
					array( self::LIMIT )
				)
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		// Metadata match (reference, notes).
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Visibility SQL is a fixed internal fragment paired with its values.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed visibility SQL is paired with its bound values.
		$meta_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->postmeta} pm
				 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = %s
				 WHERE pm.meta_key IN (%s, %s) AND pm.meta_value LIKE %s AND {$visibility['sql']} AND {$mail_scope} AND {$folder_scope} LIMIT %d",
				array_merge(
					array(
						PostTypes::POST_TYPE,
						DocumentRepository::META_REFERENCE,
						DocumentRepository::META_NOTES,
						$like,
					),
					$visibility['values'],
					array( self::LIMIT )
				)
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		// Correspondent term name match.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Visibility SQL is a fixed internal fragment paired with its values.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed visibility SQL is paired with its bound values.
		$term_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->term_relationships} tr
				 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
				 INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				 INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = %s
				 WHERE t.name LIKE %s AND {$visibility['sql']} AND {$mail_scope} AND {$folder_scope} LIMIT %d",
				array_merge(
					array( PostTypes::TAX_CORRESPONDENT, PostTypes::POST_TYPE, $like ),
					$visibility['values'],
					array( self::LIMIT )
				)
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		// Full-text content match.
		$content_ids = ( new ContentRepository() )->search_document_ids( $term, self::LIMIT, $this->document_access, $view, $folder_assignment );

		$all = array_merge(
			is_array( $title_ids ) ? $title_ids : array(),
			is_array( $meta_ids ) ? $meta_ids : array(),
			is_array( $term_ids ) ? $term_ids : array(),
			$content_ids
		);

		return array_values( array_unique( array_map( 'intval', $all ) ) );
	}

	/**
	 * Builds the folder-assignment predicate for search queries using post alias p.
	 *
	 * @param string $assignment Folder assignment filter.
	 */
	public static function folder_assignment_sql( string $assignment ): string {
		if ( ! in_array( $assignment, array( 'assigned', 'unassigned' ), true ) ) {
			return '1=1';
		}
		global $wpdb;
		$exists = $wpdb->prepare(
			"EXISTS (SELECT 1 FROM {$wpdb->term_relationships} ahx_folder_rel INNER JOIN {$wpdb->term_taxonomy} ahx_folder_tax ON ahx_folder_tax.term_taxonomy_id = ahx_folder_rel.term_taxonomy_id WHERE ahx_folder_rel.object_id = p.ID AND ahx_folder_tax.taxonomy = %s)",
			PostTypes::TAX_FOLDER
		);
		return 'unassigned' === $assignment ? 'NOT ' . $exists : $exists;
	}
}
