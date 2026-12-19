<?php
/**
 * Document visibility and query access policy.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Security;

use AHX\DMS\Domain\DocumentRepository;
use AHX\DMS\Domain\PostTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Restricts explicitly private documents to their owner and site administrators.
 */
final class DocumentAccessPolicy {

	public const SHARED  = 'shared';
	public const PRIVATE = 'private';

	/**
	 * Whether scalar term query results are being rebuilt.
	 *
	 * @var bool
	 */
	private bool $rebuilding_terms = false;

	/**
	 * Registers the query-level visibility constraint.
	 */
	public function register_hooks(): void {
		add_action( 'pre_get_posts', array( $this, 'filter_document_queries' ) );
		add_filter( 'wp_count_posts', array( $this, 'filter_post_counts' ), 10, 3 );
		add_filter( 'terms_clauses', array( $this, 'filter_term_clauses' ), 10, 2 );
		add_filter( 'get_terms', array( $this, 'filter_terms' ), 10, 3 );
		add_filter( 'map_meta_cap', array( $this, 'restrict_document_capabilities' ), 10, 4 );
	}

	/**
	 * Whether a user may read a document.
	 *
	 * Only published documents are generally readable; trash requires delete access.
	 * Documents without a visibility marker remain shared for compatibility.
	 *
	 * @param int      $document_id Document identifier.
	 * @param int|null $user_id User identifier; defaults to the current user.
	 */
	public function can_read( int $document_id, ?int $user_id = null ): bool {
		if ( PostTypes::POST_TYPE !== get_post_type( $document_id ) ) {
			return false;
		}
		$user_id = null === $user_id ? get_current_user_id() : $user_id;
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		$status = get_post_status( $document_id );
		if ( 'publish' !== $status && ( 'trash' !== $status || ! user_can( $user_id, Capabilities::DELETE ) ) ) {
			return false;
		}

		$visibility = get_post_meta( $document_id, DocumentRepository::META_VISIBILITY, true );
		if ( '' === $visibility || self::SHARED === $visibility ) {
			return true;
		}
		if ( self::PRIVATE !== $visibility ) {
			return false;
		}
		$owner_id = absint( get_post_meta( $document_id, DocumentRepository::META_OWNER_ID, true ) );
		return $owner_id > 0 && $owner_id === $user_id && user_can( $user_id, Capabilities::READ );
	}

	/**
	 * Prevents core object-capability checks from bypassing DMS visibility.
	 *
	 * @param string[] $caps    Primitive capabilities.
	 * @param string   $cap     Requested capability.
	 * @param int      $user_id User identifier.
	 * @param array    $args    Capability arguments.
	 * @return string[] Required capabilities.
	 */
	public function restrict_document_capabilities( array $caps, string $cap, int $user_id, array $args ): array {
		$document_caps = array(
			'read_post',
			'edit_post',
			'delete_post',
			'edit_post_meta',
			'add_post_meta',
			'delete_post_meta',
			Capabilities::READ,
			Capabilities::EDIT,
			Capabilities::DELETE,
		);
		if ( ! in_array( $cap, $document_caps, true ) || empty( $args[0] ) ) {
			return $caps;
		}

		$document_id = absint( $args[0] );
		if ( PostTypes::POST_TYPE === get_post_type( $document_id ) && ! $this->can_read( $document_id, $user_id ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	/**
	 * Resolves a taxonomy term only when it is visible to the current user.
	 *
	 * @param int    $term_id Term identifier.
	 * @param string $taxonomy Taxonomy name.
	 * @return \WP_Term|\WP_Error|null
	 */
	public function visible_term( int $term_id, string $taxonomy ) {
		if ( $term_id < 1 ) {
			return null;
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'include'    => array( $term_id ),
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		global $wpdb;
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_term_query_failed', __( 'Document filters could not be loaded.', 'ahx-wp-dms' ) );
		}
		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term && (int) $term->term_id === $term_id ) {
				return $term;
			}
		}
		return null;
	}

	/**
	 * Builds a SQL predicate matching document status and visibility for a post alias.
	 *
	 * @param string $post_alias SQL alias for the posts table.
	 * @return array{sql:string,values:array<int,int|string>}
	 * @throws \InvalidArgumentException When the SQL alias is invalid.
	 */
	public function sql_visibility_clause( string $post_alias ): array {
		global $wpdb;

		if ( ! preg_match( '/^[a-z][a-z0-9_]*$/D', $post_alias ) ) {
			throw new \InvalidArgumentException( 'Invalid SQL table alias.' );
		}
		if ( current_user_can( 'manage_options' ) ) {
			return array(
				'sql'    => '1=1',
				'values' => array(),
			);
		}

		$status_sql    = "{$post_alias}.post_status = %s";
		$status_values = array( 'publish' );
		if ( current_user_can( Capabilities::DELETE ) ) {
			$status_sql     = '(' . $status_sql . " OR {$post_alias}.post_status = %s)";
			$status_values[] = 'trash';
		}

		$sql    = "NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} ahx_visibility WHERE ahx_visibility.post_id = {$post_alias}.ID AND ahx_visibility.meta_key = %s)"
			. " OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} ahx_visibility WHERE ahx_visibility.post_id = {$post_alias}.ID AND ahx_visibility.meta_key = %s AND ahx_visibility.meta_value = %s)";
		$values = array(
			DocumentRepository::META_VISIBILITY,
			DocumentRepository::META_VISIBILITY,
			self::SHARED,
		);

		$user_id = get_current_user_id();
		if ( $user_id > 0 && current_user_can( Capabilities::READ ) ) {
			$sql     .= " OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} ahx_visibility WHERE ahx_visibility.post_id = {$post_alias}.ID AND ahx_visibility.meta_key = %s AND ahx_visibility.meta_value = %s AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} ahx_owner WHERE ahx_owner.post_id = {$post_alias}.ID AND ahx_owner.meta_key = %s AND ahx_owner.meta_value = %d))";
			$values[] = DocumentRepository::META_VISIBILITY;
			$values[] = self::PRIVATE;
			$values[] = DocumentRepository::META_OWNER_ID;
			$values[] = $user_id;
		}

		return array(
			'sql'    => '(' . $status_sql . ') AND (' . $sql . ')',
			'values' => array_merge( $status_values, $values ),
		);
	}

	/**
	 * Recounts DMS documents after visibility filtering.
	 *
	 * @param object $counts Counts returned by WordPress.
	 * @param string $type   Post type.
	 * @param string $perm   Permission mode.
	 * @return object Filtered status counts.
	 */
	public function filter_post_counts( $counts, string $type, string $perm ): object {
		if ( PostTypes::POST_TYPE !== $type || current_user_can( 'manage_options' ) ) {
			return $counts;
		}

		global $wpdb;
		$visibility = $this->sql_visibility_clause( 'p' );
		$where      = array(
			'p.post_type = %s',
			$visibility['sql'],
		);
		$values     = array_merge( array( PostTypes::POST_TYPE ), $visibility['values'] );

		if ( 'readable' === $perm && is_user_logged_in() && ! current_user_can( get_post_type_object( $type )->cap->read_private_posts ) ) {
			$where[]  = "(p.post_status != 'private' OR (p.post_status = 'private' AND p.post_author = %d))";
			$values[] = get_current_user_id();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Visibility counts require a custom aggregate before WordPress pagination.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The fixed visibility builder supplies only internal SQL fragments; all variable values are bound.
				"SELECT p.post_status, COUNT(*) AS num_posts FROM {$wpdb->posts} p WHERE " . implode( ' AND ', $where ) . ' GROUP BY p.post_status',
				$values
			),
			ARRAY_A
		);
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			wp_die( esc_html__( 'Document counts could not be loaded. Please try again later.', 'ahx-wp-dms' ), '', array( 'response' => 500 ) );
		}

		$filtered_counts = clone $counts;
		foreach ( $filtered_counts as $status => $count ) {
			$filtered_counts->{$status} = 0;
		}
		foreach ( $rows as $row ) {
			if ( property_exists( $filtered_counts, $row['post_status'] ) ) {
				$filtered_counts->{$row['post_status']} = (int) $row['num_posts'];
			}
		}
		return $filtered_counts;
	}

	/**
	 * Hides private-only DMS terms and replaces term counts with visible counts.
	 *
	 * @param mixed                $terms      Terms returned by WordPress.
	 * @param array<string>|string $taxonomies Taxonomy names.
	 * @param array<string, mixed> $args       Term query arguments.
	 * @return mixed Filtered terms.
	 */
	public function filter_terms( $terms, $taxonomies, $args = array() ) {
		if ( $this->rebuilding_terms || current_user_can( 'manage_options' ) ) {
			return $terms;
		}

		$dms_taxonomies = array(
			PostTypes::TAX_CATEGORY,
			PostTypes::TAX_TAG,
			PostTypes::TAX_CORRESPONDENT,
			PostTypes::TAX_FOLDER,
		);
		$taxonomies     = array_values( array_intersect( $dms_taxonomies, (array) $taxonomies ) );
		if ( array() === $taxonomies ) {
			return $terms;
		}

		$fields           = $args['fields'] ?? 'all';
		$has_term_objects = is_array( $terms ) && array() !== $terms && reset( $terms ) instanceof \WP_Term;
		if ( in_array( $fields, array( 'count', 'ids', 'tt_ids', 'names', 'slugs', 'id=>parent', 'id=>name', 'id=>slug' ), true ) &&
			( 'count' === $fields || ( ! empty( $terms ) && ! $has_term_objects ) ) ) {
			$query_args           = $args;
			$query_args['fields'] = 'all';
			if ( 'count' === $fields ) {
				unset( $query_args['number'], $query_args['offset'] );
			}
			$this->rebuilding_terms = true;
			try {
				$expanded_terms = get_terms( $query_args );
			} finally {
				$this->rebuilding_terms = false;
			}
			if ( is_wp_error( $expanded_terms ) || ! is_array( $expanded_terms ) ) {
				wp_die( esc_html__( 'Document filters could not be loaded. Please try again later.', 'ahx-wp-dms' ), '', array( 'response' => 500 ) );
			}
			$filtered_terms = $this->filter_term_objects( $expanded_terms, $taxonomies );
			return $this->format_visible_terms( $filtered_terms, $fields );
		}

		if ( ! is_array( $terms ) || array() === $terms ) {
			return $terms;
		}
		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				return $terms;
			}
		}

		return $this->filter_term_objects( $terms, $taxonomies );
	}

	/**
	 * Filters DMS taxonomy rows in SQL, including scalar and count term queries.
	 *
	 * @param array<string, string> $clauses   SQL clauses.
	 * @param string[]              $taxonomies Taxonomy names.
	 * @return array<string, string> Filtered SQL clauses.
	 */
	public function filter_term_clauses( array $clauses, array $taxonomies ): array {
		if ( current_user_can( 'manage_options' ) ) {
			return $clauses;
		}

		$dms_taxonomies = array(
			PostTypes::TAX_CATEGORY,
			PostTypes::TAX_TAG,
			PostTypes::TAX_CORRESPONDENT,
			PostTypes::TAX_FOLDER,
		);
		$taxonomies     = array_values( array_intersect( $dms_taxonomies, $taxonomies ) );
		if ( array() === $taxonomies ) {
			return $clauses;
		}

		global $wpdb;
		$visibility = $this->sql_visibility_clause( 'ahx_visible_post' );
		$condition  = " AND (NOT EXISTS (
			SELECT 1 FROM {$wpdb->term_relationships} ahx_any_relationship
			INNER JOIN {$wpdb->posts} ahx_any_post ON ahx_any_post.ID = ahx_any_relationship.object_id AND ahx_any_post.post_type = %s
			WHERE ahx_any_relationship.term_taxonomy_id = tt.term_taxonomy_id
		) OR EXISTS (
			SELECT 1 FROM {$wpdb->term_relationships} ahx_visible_relationship
			INNER JOIN {$wpdb->posts} ahx_visible_post ON ahx_visible_post.ID = ahx_visible_relationship.object_id AND ahx_visible_post.post_type = %s
			WHERE ahx_visible_relationship.term_taxonomy_id = tt.term_taxonomy_id AND {$visibility['sql']}
		))";
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- This generated clause contains fixed fragments and placeholders from sql_visibility_clause().
		$prepared = $wpdb->prepare(
			$condition,
			array_merge(
				array( PostTypes::POST_TYPE, PostTypes::POST_TYPE ),
				$visibility['values']
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
		if ( ! is_string( $prepared ) ) {
			wp_die( esc_html__( 'Document filters could not be loaded. Please try again later.', 'ahx-wp-dms' ), '', array( 'response' => 500 ) );
		}
		$clauses['where'] .= $prepared;
		return $clauses;
	}

	/**
	 * Filters term objects by visible document relationships.
	 *
	 * @param array<int|string, \WP_Term> $terms Terms.
	 * @param string[]                    $taxonomies Taxonomy names.
	 * @return array<int|string, \WP_Term>
	 */
	private function filter_term_objects( array $terms, array $taxonomies ): array {
		if ( array() === $terms ) {
			return $terms;
		}

		global $wpdb;
		$visibility   = $this->sql_visibility_clause( 'p' );
		$placeholders = implode( ', ', array_fill( 0, count( $taxonomies ), '%s' ) );
		$sql          = "SELECT tt.taxonomy, tt.term_id, COUNT(DISTINCT p.ID) AS total_posts,
			COUNT(DISTINCT CASE WHEN {$visibility['sql']} THEN p.ID END) AS visible_posts
			FROM {$wpdb->term_taxonomy} tt
			LEFT JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
			LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = %s AND p.post_status = %s
			WHERE tt.taxonomy IN ({$placeholders})
			GROUP BY tt.taxonomy, tt.term_id";
		$values       = array_merge( $visibility['values'], array( PostTypes::POST_TYPE, 'publish' ), $taxonomies );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The visible counts must be calculated across all document relationships.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared -- The query uses a fixed SQL template and binds all visibility values.
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- This fixed query binds its generated placeholders and visibility values.
			$wpdb->prepare( $sql, $values ),
			ARRAY_A
		);
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			wp_die( esc_html__( 'Document filters could not be loaded. Please try again later.', 'ahx-wp-dms' ), '', array( 'response' => 500 ) );
		}

		$visible_counts = array();
		foreach ( $rows as $row ) {
			$visible_counts[ $row['taxonomy'] ][ (int) $row['term_id'] ] = array(
				'total'   => (int) $row['total_posts'],
				'visible' => (int) $row['visible_posts'],
			);
		}

		$filtered_terms = array();
		foreach ( $terms as $key => $term ) {
			if ( ! in_array( $term->taxonomy, $taxonomies, true ) ) {
				$filtered_terms[ $key ] = $term;
				continue;
			}
			$counts = $visible_counts[ $term->taxonomy ][ $term->term_id ] ?? array(
				'total'   => 0,
				'visible' => 0,
			);
			if ( 0 === $counts['visible'] && 0 < $counts['total'] ) {
				continue;
			}
			$term                   = clone $term;
			$term->count            = $counts['visible'];
			$filtered_terms[ $key ] = $term;
		}

		$visible_term_ids = array();
		foreach ( $filtered_terms as $term ) {
			$visible_term_ids[ $term->taxonomy ][ (int) $term->term_id ] = true;
		}
		foreach ( $filtered_terms as $term ) {
			if ( $term->parent > 0 && ! isset( $visible_term_ids[ $term->taxonomy ][ (int) $term->parent ] ) ) {
				$term->parent = 0;
			}
		}
		return $filtered_terms;
	}

	/**
	 * Formats filtered terms using WordPress' scalar term query formats.
	 *
	 * @param array<int|string, \WP_Term> $terms Terms.
	 * @param string                      $fields Requested format.
	 * @return mixed Formatted terms.
	 */
	private function format_visible_terms( array $terms, string $fields ) {
		if ( 'count' === $fields ) {
			return count( $terms );
		}

		$formatted = array();
		$term_ids  = array();
		foreach ( $terms as $term ) {
			$term_ids[ (int) $term->term_id ] = true;
		}
		foreach ( $terms as $term ) {
			switch ( $fields ) {
				case 'ids':
					$formatted[] = (int) $term->term_id;
					break;
				case 'tt_ids':
					$formatted[] = (int) $term->term_taxonomy_id;
					break;
				case 'names':
					$formatted[] = $term->name;
					break;
				case 'slugs':
					$formatted[] = $term->slug;
					break;
				case 'id=>parent':
					$parent                            = (int) $term->parent;
					$formatted[ (int) $term->term_id ] = $parent > 0 && ! isset( $term_ids[ $parent ] ) ? 0 : $parent;
					break;
				case 'id=>name':
					$formatted[ (int) $term->term_id ] = $term->name;
					break;
				case 'id=>slug':
					$formatted[ (int) $term->term_id ] = $term->slug;
					break;
			}
		}
		return $formatted;
	}

	/**
	 * Adds an owner-aware visibility constraint before query pagination/counting.
	 *
	 * @param \WP_Query $query WordPress query.
	 */
	public function filter_document_queries( \WP_Query $query ): void {
		$post_types = $query->get( 'post_type' );
		if ( PostTypes::POST_TYPE !== $post_types &&
			( ! is_array( $post_types ) || ! in_array( PostTypes::POST_TYPE, $post_types, true ) ) ) {
			return;
		}
		if ( $query->get( '_ahx_dms_access_filtered' ) || current_user_can( 'manage_options' ) ) {
			return;
		}

		$allowed_statuses = current_user_can( Capabilities::DELETE ) ? array( 'publish', 'trash' ) : array( 'publish' );
		$post_status      = $query->get( 'post_status' );
		if ( 'any' === $post_status ) {
			$query->set( 'post_status', $allowed_statuses );
		} elseif ( empty( $post_status ) ) {
			$query->set( 'post_status', 'publish' );
		} elseif ( is_array( $post_status ) ) {
			$post_status = array_values( array_intersect( $post_status, $allowed_statuses ) );
			if ( array() === $post_status ) {
				$query->set( 'post__in', array( 0 ) );
			} else {
				$query->set( 'post_status', $post_status );
			}
		} elseif ( ! in_array( $post_status, $allowed_statuses, true ) ) {
			$query->set( 'post__in', array( 0 ) );
		}

		$visibility = array(
			'relation' => 'OR',
			array(
				'key'     => DocumentRepository::META_VISIBILITY,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => DocumentRepository::META_VISIBILITY,
				'value'   => self::SHARED,
				'compare' => '=',
			),
		);
		$user_id    = get_current_user_id();
		if ( $user_id > 0 && current_user_can( Capabilities::READ ) ) {
			$visibility[] = array(
				'relation' => 'AND',
				array(
					'key'   => DocumentRepository::META_VISIBILITY,
					'value' => self::PRIVATE,
				),
				array(
					'key'   => DocumentRepository::META_OWNER_ID,
					'value' => $user_id,
				),
			);
		}

		$meta_query = $query->get( 'meta_query' );
		$query->set(
			'meta_query',
			empty( $meta_query )
				? $visibility
				: array(
					'relation' => 'AND',
					$meta_query,
					$visibility,
				)
		);
		$query->set( '_ahx_dms_access_filtered', true );
	}
}
