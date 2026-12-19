<?php
/**
 * Applies automatic filing rules to shared documents.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Plugin;
use AHX\DMS\Security\DocumentAccessPolicy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves filing paths, tracks their ownership, and reconciles folder links.
 */
final class FilingService {
	public const META_PENDING = '_ahx_dms_filing_pending';
	public const BATCH_SIZE   = 25;

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Reconciles automatic folder assignments for a published document.
	 *
	 * Private documents are intentionally left unchanged until private empty
	 * folder paths can be created without exposing their names.
	 *
	 * @param int $document_id Document identifier.
	 * @return true|\WP_Error
	 */
	public function reconcile( int $document_id ) {
		return $this->plugin->storage()->with_folder_write_lock(
			function () use ( $document_id ) {
				$result = $this->reconcile_locked( $document_id );
				global $wpdb;
				$wpdb->last_error = '';
				if ( is_wp_error( $result ) ) {
					if ( $this->plugin->documents()->is_document( $document_id ) ) {
						if ( is_wp_error( $this->mark_pending( $document_id ) ) ) {
							$this->plugin->log( 'error', 'A filing error could not be marked for document ' . $document_id . ': ' . $result->get_error_message() );
							return $this->filing_error( 'ahx_dms_filing_pending_state', __( 'Automatic filing failed and its attention status could not be recorded. Check the document and its folders.', 'ahx-wp-dms' ) );
						}
					}
					$this->plugin->log( 'error', 'Automatic filing failed for document ' . $document_id . ': ' . $result->get_error_message() );
					return $result;
				}
				if ( $this->plugin->documents()->is_document( $document_id ) ) {
					delete_post_meta( $document_id, self::META_PENDING );
					$delete_failed = '' !== $wpdb->last_error;
					wp_cache_delete( $document_id, 'post_meta' );
					$pending = get_post_meta( $document_id, self::META_PENDING, false );
					if ( $delete_failed || '' !== $wpdb->last_error || ! is_array( $pending ) || in_array( '1', $pending, true ) ) {
						return $this->filing_error( 'ahx_dms_filing_pending_state', __( 'Automatic filing was applied, but its attention status could not be cleared. Check the document before retrying.', 'ahx-wp-dms' ) );
					}
				}
				return true;
			}
		);
	}

	/**
	 * Records and verifies the attention marker under the folder lock.
	 *
	 * The caller must authorize access to the document.
	 *
	 * @return true|\WP_Error
	 */
	public function mark_pending( int $document_id ) {
		return $this->plugin->storage()->with_folder_write_lock(
			function () use ( $document_id ) {
				global $wpdb;
				$wpdb->last_error = '';
				if ( ! $this->plugin->documents()->is_document( $document_id ) || '' !== $wpdb->last_error ) {
					return $this->filing_error( 'ahx_dms_filing_pending_state', __( 'The automatic filing attention status could not be recorded.', 'ahx-wp-dms' ) );
				}
				update_post_meta( $document_id, self::META_PENDING, '1' );
				$write_failed = '' !== $wpdb->last_error;
				wp_cache_delete( $document_id, 'post_meta' );
				$pending = get_post_meta( $document_id, self::META_PENDING, true );
				if ( $write_failed || '' !== $wpdb->last_error || '1' !== $pending ) {
					$this->plugin->log( 'error', 'The filing attention status could not be recorded for document ' . $document_id . '.' );
					return $this->filing_error( 'ahx_dms_filing_pending_state', __( 'The automatic filing attention status could not be recorded.', 'ahx-wp-dms' ) );
				}
				return true;
			}
		);
	}

	/**
	 * Reconciles the next bounded batch of published shared documents.
	 *
	 * Private documents are excluded by the query even for administrators.
	 *
	 * @param int $after_id Only consider document IDs greater than this value.
	 * @return array{checked:int, failed:int, last_id:int, has_more:bool}|\WP_Error
	 */
	public function reconcile_batch( int $after_id ) {
		global $wpdb;

		if ( $after_id < 0 ) {
			return new \WP_Error( 'ahx_dms_filing_batch_cursor', __( 'The automatic filing batch cursor is invalid.', 'ahx-wp-dms' ) );
		}

		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table names are provided by wpdb; every variable value is prepared.
		$query = $wpdb->prepare(
			"SELECT p.ID
			FROM {$wpdb->posts} p
			WHERE p.ID > %d
				AND p.post_type = %s
				AND p.post_status = %s
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} ahx_private_filing
					WHERE ahx_private_filing.post_id = p.ID
						AND ahx_private_filing.meta_key = %s
						AND ahx_private_filing.meta_value = %s
				)
				AND (
					NOT EXISTS (
						SELECT 1 FROM {$wpdb->postmeta} ahx_filing_visibility
						WHERE ahx_filing_visibility.post_id = p.ID
							AND ahx_filing_visibility.meta_key = %s
					)
					OR EXISTS (
						SELECT 1 FROM {$wpdb->postmeta} ahx_filing_shared
						WHERE ahx_filing_shared.post_id = p.ID
							AND ahx_filing_shared.meta_key = %s
							AND ahx_filing_shared.meta_value = %s
					)
				)
			ORDER BY p.ID ASC
			LIMIT %d",
			$after_id,
			PostTypes::POST_TYPE,
			'publish',
			DocumentRepository::META_VISIBILITY,
			DocumentAccessPolicy::PRIVATE,
			DocumentRepository::META_VISIBILITY,
			DocumentRepository::META_VISIBILITY,
			DocumentAccessPolicy::SHARED,
			self::BATCH_SIZE + 1
		);
		if ( ! is_string( $query ) ) {
			$this->plugin->log( 'error', 'Published shared documents could not be queried for automatic filing reconciliation.' );
			return new \WP_Error( 'ahx_dms_filing_batch_read', __( 'Shared documents could not be loaded for automatic filing reconciliation.', 'ahx-wp-dms' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A bounded cursor query is needed to continue large runs safely.
		$document_ids = $wpdb->get_col( $query );
		if ( '' !== $wpdb->last_error || ! is_array( $document_ids ) ) {
			$this->plugin->log( 'error', 'Published shared documents could not be loaded for automatic filing reconciliation.' );
			return new \WP_Error( 'ahx_dms_filing_batch_read', __( 'Shared documents could not be loaded for automatic filing reconciliation.', 'ahx-wp-dms' ) );
		}
		$document_ids = array_map( 'intval', $document_ids );
		$has_more     = count( $document_ids ) > self::BATCH_SIZE;
		if ( $has_more ) {
			array_pop( $document_ids );
		}

		$last_id = $after_id;
		$failed  = 0;
		foreach ( $document_ids as $document_id ) {
			if ( $document_id < 1 ) {
				$this->plugin->log( 'error', 'An invalid document ID was returned during automatic filing reconciliation.' );
				return new \WP_Error( 'ahx_dms_filing_batch_read', __( 'Shared documents could not be loaded for automatic filing reconciliation.', 'ahx-wp-dms' ) );
			}
			$last_id = $document_id;
			if ( is_wp_error( $this->reconcile( $document_id ) ) ) {
				++$failed;
			}
		}

		return array(
			'checked'  => count( $document_ids ),
			'failed'   => $failed,
			'last_id'  => $last_id,
			'has_more' => $has_more,
		);
	}

	/**
	 * Performs reconciliation while holding the shared folder lock.
	 *
	 * @param int $document_id Document identifier.
	 * @return true|\WP_Error
	 */
	private function reconcile_locked( int $document_id ) {
		global $wpdb;

		$wpdb->last_error = '';
		$is_document      = $this->plugin->documents()->is_document( $document_id );
		$can_read         = $this->plugin->document_access()->can_read( $document_id );
		$status           = get_post_status( $document_id );
		if ( '' !== $wpdb->last_error ) {
			return $this->filing_error( 'ahx_dms_filing_document', __( 'The document could not be checked for automatic filing.', 'ahx-wp-dms' ) );
		}
		if ( ! $is_document || ! $can_read || 'publish' !== $status ) {
			return $this->filing_error( 'ahx_dms_filing_document', __( 'The document could not be checked for automatic filing.', 'ahx-wp-dms' ) );
		}
		$wpdb->last_error = '';
		$visibility = get_post_meta( $document_id, DocumentRepository::META_VISIBILITY, false );
		if ( '' !== $wpdb->last_error || ! is_array( $visibility ) || count( $visibility ) > 1 ) {
			return $this->filing_error( 'ahx_dms_filing_document', __( 'The document could not be checked for automatic filing.', 'ahx-wp-dms' ) );
		}
		if ( array( DocumentAccessPolicy::PRIVATE ) === $visibility ) {
			return true;
		}
		if ( $visibility && ! in_array( $visibility[0], array( '', DocumentAccessPolicy::SHARED ), true ) ) {
			return $this->filing_error( 'ahx_dms_filing_document', __( 'The document could not be checked for automatic filing.', 'ahx-wp-dms' ) );
		}

		$wpdb->last_error = '';
		$document = $this->plugin->documents()->get( $document_id );
		if ( null === $document || '' !== $wpdb->last_error ) {
			return $this->filing_error( 'ahx_dms_filing_document', __( 'The document could not be checked for automatic filing.', 'ahx-wp-dms' ) );
		}
		$wpdb->last_error = '';
		$types = $this->plugin->document_types()->all();
		if ( is_wp_error( $types ) || '' !== $wpdb->last_error ) {
			if ( is_wp_error( $types ) ) {
				return $types;
			}
			return $this->filing_error( 'ahx_dms_filing_types', __( 'Document type definitions could not be loaded. No folder assignments were changed.', 'ahx-wp-dms' ) );
		}
		if ( ! is_array( $types ) ) {
			return $this->filing_error( 'ahx_dms_filing_types', __( 'Document type definitions could not be loaded. No folder assignments were changed.', 'ahx-wp-dms' ) );
		}
		$type = $document['document_type'] ?? '';
		$rules = is_string( $type ) && isset( $types[ $type ]['filing_rules'] ) ? $types[ $type ]['filing_rules'] : array();

		$wpdb->last_error = '';
		$fields           = $this->plugin->fields()->all( true );
		if ( '' !== $wpdb->last_error ) {
			return $this->filing_error( 'ahx_dms_filing_fields', __( 'Custom field definitions could not be loaded. No folder assignments were changed.', 'ahx-wp-dms' ) );
		}
		$primary = ( new PrimaryCorrespondent( $this->plugin->storage() ) )->get( $document_id );
		if ( is_wp_error( $primary ) ) {
			return $primary;
		}
		$document['primary_correspondent'] = $primary;
		$type_labels                       = array();
		foreach ( $types as $key => $definition ) {
			if ( isset( $definition['label'] ) && is_string( $definition['label'] ) ) {
				$type_labels[ $key ] = $definition['label'];
			}
		}
		$plans = ( new FilingPlan() )->calculate( $rules, $document, $fields, $type_labels );
		if ( is_wp_error( $plans ) ) {
			return $plans;
		}

		$states = new FilingStateRepository( $this->plugin->storage() );
		$loaded = $states->read( $document_id );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$state         = $loaded['state'];
		$previous_paths = array();
		foreach ( $state['automatic'] as $entry ) {
			$previous_paths[] = array(
				'rule_id' => $entry['rule_id'],
				'root'    => $entry['root'],
				'segments' => $entry['segments'],
			);
		}
		$exceptions = array();
		$reconciler = new FilingReconciliation();
		foreach ( $state['exceptions'] as $exception ) {
			$key = $reconciler->path_key( $exception['root'], $exception['segments'] );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			$exceptions[] = $key;
		}
		$reconciled = $reconciler->calculate( $plans, $previous_paths, $exceptions );
		if ( is_wp_error( $reconciled ) ) {
			return $reconciled;
		}

		$previous_by_path = array();
		foreach ( $state['automatic'] as $entry ) {
			$key = $reconciler->path_key( $entry['root'], $entry['segments'] );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			$previous_by_path[ $entry['rule_id'] ][ $key ] = $entry;
		}

		$pending = $this->mark_pending( $document_id );
		if ( is_wp_error( $pending ) ) {
			return $pending;
		}

		$new_automatic = array();
		$created       = array();
		$resolved      = array();
		foreach ( $reconciled['paths'] as $path ) {
			$key         = $reconciler->path_key( $path['root'], $path['segments'] );
			$folder_ids  = null;
			$needs_folder = false;
			foreach ( $path['rules'] as $status ) {
				if ( 'ready' === $status ) {
					$needs_folder = true;
					break;
				}
			}
			if ( $needs_folder ) {
				if ( ! isset( $resolved[ $key ] ) ) {
					$folder_ids = $this->resolve_path( $path['root'], $path['segments'], $created );
					if ( is_wp_error( $folder_ids ) ) {
						$this->remove_empty_created_folders( $created );
						return $folder_ids;
					}
					$resolved[ $key ] = $folder_ids;
				}
				$folder_ids = $resolved[ $key ];
			}

			foreach ( $path['rules'] as $rule_id => $status ) {
				if ( 'ready' === $status ) {
					$new_automatic[] = array(
						'rule_id'  => $rule_id,
						'root'     => $path['root'],
						'segments' => $path['segments'],
						'folder_id' => (int) end( $folder_ids ),
						'status'   => 'ready',
					);
					continue;
				}
				if ( isset( $previous_by_path[ $rule_id ][ $key ] ) ) {
					$stale                  = $previous_by_path[ $rule_id ][ $key ];
					$stale['status']        = 'stale';
					$new_automatic[]        = $stale;
				} else {
					$this->remove_empty_created_folders( $created );
					return $this->filing_error( 'ahx_dms_filing_state', __( 'An earlier automatic folder assignment could not be verified. No folder assignments were changed.', 'ahx-wp-dms' ) );
				}
			}
		}
		$new_automatic = $this->sort_automatic( $new_automatic );

		$current = $this->folder_ids( $document_id );
		if ( is_wp_error( $current ) ) {
			$this->remove_empty_created_folders( $created );
			return $current;
		}
		$previous_ids = array_values( array_unique( array_map( 'intval', array_column( $state['automatic'], 'folder_id' ) ) ) );
		$desired_ids  = array_values( array_unique( array_map( 'intval', array_column( $new_automatic, 'folder_id' ) ) ) );
		sort( $previous_ids, SORT_NUMERIC );
		sort( $desired_ids, SORT_NUMERIC );
		$changes = ( new FilingFolderChanges() )->calculate( $current, $previous_ids, $desired_ids, $state['manual'] );
		if ( is_wp_error( $changes ) ) {
			$this->remove_empty_created_folders( $created );
			return $changes;
		}

		$prepared_state             = $state;
		$prepared_state['manual']   = $changes['manual'];
		$saved                      = $states->save( $document_id, $prepared_state, $loaded['revision'] );
		if ( is_wp_error( $saved ) ) {
			$this->remove_empty_created_folders( $created );
			return $saved;
		}
		$prepared = $states->read( $document_id );
		if ( is_wp_error( $prepared ) ) {
			$this->remove_empty_created_folders( $created );
			return $prepared;
		}

		$changed_folder_ids = array();
		if ( $changes['add'] ) {
			$result = wp_set_object_terms( $document_id, $changes['add'], PostTypes::TAX_FOLDER, true );
			if ( is_wp_error( $result ) || false === $result ) {
				$this->remove_empty_created_folders( $created );
				return $this->filing_error( 'ahx_dms_filing_link', __( 'The document was saved, but automatic folder assignments could not be added. Reload the document and check its folders.', 'ahx-wp-dms' ) );
			}
			$changed_folder_ids = array_merge( $changed_folder_ids, $changes['add'] );
		}
		foreach ( $changes['remove'] as $folder_id ) {
			$result = wp_remove_object_terms( $document_id, array( $folder_id ), PostTypes::TAX_FOLDER );
			if ( is_wp_error( $result ) || false === $result ) {
				return $this->filing_error( 'ahx_dms_filing_unlink', __( 'The document was saved, but outdated automatic folder assignments could not be removed. Reload the document and check its folders.', 'ahx-wp-dms' ) );
			}
			$changed_folder_ids[] = $folder_id;
		}

		$verified_current = $this->folder_ids( $document_id );
		if ( is_wp_error( $verified_current ) ) {
			return $verified_current;
		}
		$expected_current = array_values( array_diff( $current, $changes['remove'] ) );
		$expected_current = array_values( array_unique( array_merge( $expected_current, $changes['add'] ) ) );
		sort( $expected_current, SORT_NUMERIC );
		if ( $verified_current !== $expected_current ) {
			return $this->filing_error( 'ahx_dms_filing_link', __( 'The document was saved, but its folder assignments could not be verified. Reload the document and check its folders.', 'ahx-wp-dms' ) );
		}

		$final_state                = $prepared['state'];
		$final_state['automatic']   = $new_automatic;
		$final_state['manual']      = $changes['manual'];
		$final_state['exceptions']  = $state['exceptions'];
		$saved                      = $states->save( $document_id, $final_state, $prepared['revision'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		foreach ( $created as $folder_id ) {
			if ( ! $this->plugin->audit()->log( AuditLogger::ACTION_FOLDER_CREATED, $document_id, 0, array( 'folder_id' => $folder_id, 'automatic' => true ) ) ) {
				$this->plugin->log( 'error', 'An automatic filing folder was created but its audit entry could not be saved.' );
				return $this->filing_error( 'ahx_dms_filing_audit', __( 'Automatic filing was applied, but its audit entry could not be saved. Contact an administrator before retrying.', 'ahx-wp-dms' ) );
			}
		}
		foreach ( $changed_folder_ids as $folder_id ) {
			$action = in_array( $folder_id, $changes['add'], true ) ? AuditLogger::ACTION_FOLDER_LINKED : AuditLogger::ACTION_FOLDER_UNLINKED;
			if ( ! $this->plugin->audit()->log( $action, $document_id, 0, array( 'folder_id' => $folder_id, 'automatic' => true ) ) ) {
				$this->plugin->log( 'error', 'An automatic filing assignment changed but its audit entry could not be saved.' );
				return $this->filing_error( 'ahx_dms_filing_audit', __( 'Automatic filing was applied, but its audit entry could not be saved. Contact an administrator before retrying.', 'ahx-wp-dms' ) );
			}
		}
		return true;
	}

	/**
	 * Resolves and creates one shared-folder path.
	 *
	 * @param int                            $root Root folder.
	 * @param array<int, array<string,mixed>> $segments Path segments.
	 * @param array<int, int>                $created Created folder IDs.
	 * @return array<int, int>|\WP_Error Folder IDs for each path level.
	 */
	private function resolve_path( int $root, array $segments, array &$created ) {
		$root_term = $this->plugin->document_access()->visible_term( $root, PostTypes::TAX_FOLDER );
		if ( is_wp_error( $root_term ) ) {
			return $root_term;
		}
		if ( ! $root_term instanceof \WP_Term ) {
			return $this->filing_error( 'ahx_dms_filing_root', __( 'A filing rule refers to a folder that is not available for shared documents.', 'ahx-wp-dms' ) );
		}
		$root_visible = $this->visible_to_shared_documents( $root );
		if ( is_wp_error( $root_visible ) ) {
			return $root_visible;
		}
		if ( ! $root_visible ) {
			return $this->filing_error( 'ahx_dms_filing_root', __( 'A filing rule refers to a folder that is not available for shared documents.', 'ahx-wp-dms' ) );
		}

		$ids       = array();
		$parent_id = $root;
		foreach ( $segments as $segment ) {
			global $wpdb;
			$wpdb->last_error = '';
			$children         = get_terms(
				array(
					'taxonomy'   => PostTypes::TAX_FOLDER,
					'parent'     => $parent_id,
					'name'       => $segment['label'],
					'hide_empty' => false,
				)
			);
			if ( is_wp_error( $children ) || '' !== $wpdb->last_error || ! is_array( $children ) ) {
				return $this->filing_error( 'ahx_dms_filing_folders', __( 'Folders could not be checked for automatic filing. No folder assignments were changed.', 'ahx-wp-dms' ) );
			}
			$matches = array();
			foreach ( $children as $child ) {
				if ( ! $child instanceof \WP_Term || $child->name !== $segment['label'] ) {
					continue;
				}
				$visible = $this->visible_to_shared_documents( (int) $child->term_id );
				if ( is_wp_error( $visible ) ) {
					return $visible;
				}
				if ( $visible ) {
					$matches[] = $child;
				}
			}
			if ( count( $matches ) > 1 ) {
				return $this->filing_error( 'ahx_dms_filing_ambiguous', __( 'More than one visible folder has the same name at this filing level. Rename a folder before continuing.', 'ahx-wp-dms' ) );
			}
			if ( $matches ) {
				$parent_id = (int) $matches[0]->term_id;
				$ids[]     = $parent_id;
				continue;
			}

			$created_term = wp_insert_term( $segment['label'], PostTypes::TAX_FOLDER, array( 'parent' => $parent_id ) );
			if ( is_wp_error( $created_term ) ) {
				return $this->filing_error( 'ahx_dms_filing_create', __( 'A folder path could not be created. Check its name and existing folder visibility.', 'ahx-wp-dms' ) );
			}
			$parent_id = (int) $created_term['term_id'];
			$created[] = $parent_id;
			$ids[]     = $parent_id;
		}
		return $ids ? $ids : array( $root );
	}

	/**
	 * Checks whether a folder is visible to shared-document readers.
	 *
	 * @param int $folder_id Folder term ID.
	 */
	private function visible_to_shared_documents( int $folder_id ) {
		global $wpdb;

		$wpdb->last_error = '';
		$row              = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) AS total,
					COUNT(DISTINCT CASE WHEN p.post_status = 'publish' AND (
						NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} ahx_visibility WHERE ahx_visibility.post_id = p.ID AND ahx_visibility.meta_key = %s)
						OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} ahx_shared WHERE ahx_shared.post_id = p.ID AND ahx_shared.meta_key = %s AND ahx_shared.meta_value = %s)
					) THEN p.ID END) AS visible
				FROM {$wpdb->term_taxonomy} tt
				LEFT JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
				LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = %s
				WHERE tt.term_id = %d AND tt.taxonomy = %s",
				DocumentRepository::META_VISIBILITY,
				DocumentRepository::META_VISIBILITY,
				DocumentAccessPolicy::SHARED,
				PostTypes::POST_TYPE,
				$folder_id,
				PostTypes::TAX_FOLDER
			)
		);
		if ( '' !== $wpdb->last_error || ! is_object( $row ) || ! isset( $row->total, $row->visible ) ) {
			return $this->filing_error( 'ahx_dms_filing_visibility', __( 'Folder visibility could not be checked. No folder assignments were changed.', 'ahx-wp-dms' ) );
		}
		return 0 === (int) $row->total || 0 < (int) $row->visible;
	}

	/**
	 * Reads folder relationships without converting database errors to an empty list.
	 *
	 * @param int $document_id Document identifier.
	 * @return array<int, int>|\WP_Error
	 */
	private function folder_ids( int $document_id ) {
		global $wpdb;
		$wpdb->last_error = '';
		$terms            = wp_get_object_terms( $document_id, PostTypes::TAX_FOLDER, array( 'fields' => 'ids' ) );
		if ( '' !== $wpdb->last_error || is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return $this->filing_error( 'ahx_dms_filing_folder_read', __( 'The document folders could not be loaded. No automatic folder assignments were changed.', 'ahx-wp-dms' ) );
		}
		$ids = array_map( 'intval', $terms );
		if ( count( $ids ) !== count( array_unique( $ids ) ) || in_array( 0, $ids, true ) ) {
			return $this->filing_error( 'ahx_dms_filing_folder_read', __( 'The document folders could not be loaded. No automatic folder assignments were changed.', 'ahx-wp-dms' ) );
		}
		sort( $ids, SORT_NUMERIC );
		return $ids;
	}

	/**
	 * Removes newly created folders only when they remain empty.
	 *
	 * @param array<int, int> $folder_ids Created folder IDs.
	 */
	private function remove_empty_created_folders( array $folder_ids ): void {
		global $wpdb;
		foreach ( array_reverse( $folder_ids ) as $folder_id ) {
			$wpdb->last_error = '';
			$children = get_terms(
				array(
					'taxonomy'   => PostTypes::TAX_FOLDER,
					'parent'     => $folder_id,
					'hide_empty' => false,
					'fields'     => 'ids',
					'number'     => 1,
				)
			);
			if ( '' !== $wpdb->last_error || is_wp_error( $children ) || ! is_array( $children ) ) {
				$this->plugin->log( 'error', 'A folder created by failed automatic filing could not be checked for cleanup.' );
				continue;
			}
			if ( $children ) {
				continue;
			}
			$wpdb->last_error = '';
			$has_relationship = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT 1 FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.term_id = %d AND tt.taxonomy = %s LIMIT 1",
					$folder_id,
					PostTypes::TAX_FOLDER
				)
			);
			if ( '' !== $wpdb->last_error ) {
				$this->plugin->log( 'error', 'A folder created by failed automatic filing could not be checked for cleanup.' );
				continue;
			}
			if ( null !== $has_relationship ) {
				continue;
			}
			$deleted = wp_delete_term( $folder_id, PostTypes::TAX_FOLDER );
			if ( is_wp_error( $deleted ) || ! $deleted ) {
				$this->plugin->log( 'error', 'An empty folder created by failed automatic filing could not be removed.' );
			}
		}
	}

	/**
	 * Sorts provenance entries for stable state revisions.
	 *
	 * @param array<int, array<string, mixed>> $entries Provenance entries.
	 * @return array<int, array<string, mixed>>
	 */
	private function sort_automatic( array $entries ): array {
		usort(
			$entries,
			static function ( array $left, array $right ): int {
				return array( $left['rule_id'], $left['root'], serialize( $left['segments'] ) )
					<=> array( $right['rule_id'], $right['root'], serialize( $right['segments'] ) );
			}
		);
		return $entries;
	}

	private function filing_error( string $code, string $message ): \WP_Error {
		return new \WP_Error( $code, $message );
	}
}
