<?php
/**
 * Virtual folder REST endpoints.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Rest;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Domain\FilingReconciliation;
use AHX\DMS\Domain\FilingStateRepository;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Plugin;
use AHX\DMS\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages hierarchical folder terms and document associations.
 */
final class FolderApi {
	/** Plugin container.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Creates the folder API.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/** Registers the folder routes. */
	public function register_routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/folders',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_folders' ),
					'permission_callback' => $this->permission( Capabilities::READ ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_folder' ),
					'permission_callback' => $this->permission( Capabilities::EDIT, true ),
					'args'                => array(
						'name'   => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'parent' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
					),
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/folders/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'rename_folder' ),
					'permission_callback' => $this->permission( Capabilities::EDIT, true ),
					'args'                => array(
						'name' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_folder' ),
					'permission_callback' => $this->permission( Capabilities::MANAGE_SETTINGS, true, true ),
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/folders/(?P<id>\d+)/documents/(?P<document>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'link_document' ),
					'permission_callback' => $this->permission( Capabilities::EDIT, true ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'unlink_document' ),
					'permission_callback' => $this->permission( Capabilities::EDIT, true ),
				),
			)
		);
	}

	/**
	 * Builds a permission callback for folder operations.
	 *
	 * @param string $capability Required capability.
	 * @param bool   $write           Whether to rate-limit mutations.
	 * @param bool   $site_admin_only Whether to require site-administrator access.
	 */
	private function permission( string $capability, bool $write = false, bool $site_admin_only = false ): callable {
		return function () use ( $capability, $write, $site_admin_only ) {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'ahx_dms_unauthorized', __( 'Authentication required.', 'ahx-wp-dms' ), array( 'status' => 401 ) );
			}
			if ( ! current_user_can( $capability ) || ( $site_admin_only && ! current_user_can( 'manage_options' ) ) ) {
				return false;
			}
			if ( $write && ! $this->plugin->rate_limiter()->allow( 'folders', 120, 300 ) ) {
				return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ), array( 'status' => 429 ) );
			}
			return true;
		};
	}

	/** Lists folders.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_folders() {
		$terms = get_terms(
			array(
				'taxonomy'   => PostTypes::TAX_FOLDER,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $this->error( 'ahx_dms_folder_read', __( 'Folders could not be loaded.', 'ahx-wp-dms' ), 500 );
		}
		$folders = array_map( array( $this, 'format_folder' ), $terms );
		return new \WP_REST_Response( array( 'folders' => $folders ) );
	}

	/**
	 * Creates a folder.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_folder( \WP_REST_Request $request ) {
		$locked = $this->lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		$name   = trim( (string) $request['name'] );
		$parent = (int) $request['parent'];
		if ( '' === $name ) {
			return $this->error( 'ahx_dms_folder_name', __( 'Enter a folder name.', 'ahx-wp-dms' ), 400 );
		}
		if ( $parent > 0 ) {
			$parent_folder = $this->folder( $parent );
			if ( is_wp_error( $parent_folder ) ) {
				return $parent_folder;
			}
		}
		$created = wp_insert_term( $name, PostTypes::TAX_FOLDER, array( 'parent' => $parent ) );
		if ( is_wp_error( $created ) ) {
			return $this->error( 'ahx_dms_folder_create', __( 'The folder could not be created. Check its name and parent.', 'ahx-wp-dms' ), 400 );
		}
		$audit = $this->audit( AuditLogger::ACTION_FOLDER_CREATED, (int) $created['term_id'], 0, array( 'parent_id' => $parent ) );
		if ( is_wp_error( $audit ) ) {
			return $audit;
		}
		$term = $this->folder( (int) $created['term_id'] );
		if ( is_wp_error( $term ) ) {
			return $this->error( 'ahx_dms_folder_read', __( 'The folder was created but could not be loaded. Refresh before retrying.', 'ahx-wp-dms' ), 500 );
		}
		return new \WP_REST_Response( $this->format_folder( $term ), 201 );
	}

	/**
	 * Renames a folder.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rename_folder( \WP_REST_Request $request ) {
		$locked = $this->lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		$folder = $this->folder( (int) $request['id'] );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		$name = trim( (string) $request['name'] );
		if ( '' === $name ) {
			return $this->error( 'ahx_dms_folder_name', __( 'Enter a folder name.', 'ahx-wp-dms' ), 400 );
		}
		$updated = wp_update_term( $folder->term_id, PostTypes::TAX_FOLDER, array( 'name' => $name ) );
		if ( is_wp_error( $updated ) ) {
			return $this->error( 'ahx_dms_folder_update', __( 'The folder could not be renamed.', 'ahx-wp-dms' ), 400 );
		}
		$audit = $this->audit( AuditLogger::ACTION_FOLDER_RENAMED, (int) $folder->term_id );
		if ( is_wp_error( $audit ) ) {
			return $audit;
		}
		$folder = $this->folder( (int) $folder->term_id );
		if ( is_wp_error( $folder ) ) {
			return $this->error( 'ahx_dms_folder_read', __( 'The folder was renamed but could not be loaded. Refresh before retrying.', 'ahx-wp-dms' ), 500 );
		}
		return new \WP_REST_Response( $this->format_folder( $folder ) );
	}

	/**
	 * Deletes an empty folder.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_folder( \WP_REST_Request $request ) {
		global $wpdb;
		$locked = $this->lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		$folder = $this->folder( (int) $request['id'] );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		$children = get_terms(
			array(
				'taxonomy'   => PostTypes::TAX_FOLDER,
				'hide_empty' => false,
				'parent'     => (int) $folder->term_id,
				'fields'     => 'ids',
				'number'     => 1,
			)
		);
		if ( is_wp_error( $children ) ) {
			return $this->error( 'ahx_dms_folder_read', __( 'Folders could not be loaded.', 'ahx-wp-dms' ), 500 );
		}
		// Check relationships directly because term counts exclude trashed documents.
		$has_documents = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d LIMIT 1", (int) $folder->term_taxonomy_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Check all statuses against the live relationships table.
		if ( '' !== $wpdb->last_error ) {
			return $this->error( 'ahx_dms_folder_read', __( 'Folders could not be loaded.', 'ahx-wp-dms' ), 500 );
		}
		if ( array() !== $children || null !== $has_documents ) {
			return $this->error( 'ahx_dms_folder_not_empty', __( 'Only empty folders can be deleted.', 'ahx-wp-dms' ), 409 );
		}
		$referenced = $this->plugin->document_types()->references_folder( (int) $folder->term_id );
		if ( is_wp_error( $referenced ) ) {
			return $this->error( 'ahx_dms_folder_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ), 500 );
		}
		if ( $referenced ) {
			return $this->error( 'ahx_dms_folder_filing_root', __( 'A folder used as an automatic filing root cannot be deleted.', 'ahx-wp-dms' ), 409 );
		}
		$deleted = wp_delete_term( (int) $folder->term_id, PostTypes::TAX_FOLDER );
		if ( is_wp_error( $deleted ) || ! $deleted ) {
			return $this->error( 'ahx_dms_folder_delete', __( 'The folder could not be deleted.', 'ahx-wp-dms' ), 500 );
		}
		$audit = $this->audit( AuditLogger::ACTION_FOLDER_DELETED, (int) $folder->term_id );
		if ( is_wp_error( $audit ) ) {
			return $audit;
		}
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * Adds a document assignment.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function link_document( \WP_REST_Request $request ) {
		return $this->change_link( $request, true );
	}

	/**
	 * Removes a document assignment.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function unlink_document( \WP_REST_Request $request ) {
		return $this->change_link( $request, false );
	}

	/**
	 * Changes a folder assignment under the folder lock.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param bool             $link Add or remove association.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function change_link( \WP_REST_Request $request, bool $link ) {
		$locked = $this->lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		$folder   = $this->folder( (int) $request['id'] );
		$document = (int) $request['document'];
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		if ( ! $this->plugin->documents()->is_document( $document ) || ! $this->plugin->document_access()->can_read( $document ) || 'publish' !== get_post_status( $document ) ) {
			return $this->not_found();
		}
		$states = new FilingStateRepository( $this->plugin->storage() );
		$loaded = $states->read( $document );
		if ( is_wp_error( $loaded ) ) {
			return $this->error( 'ahx_dms_filing_read', $loaded->get_error_message(), 500 );
		}
		$old_state = $loaded['state'];
		$new_state = $old_state;
		if ( $link ) {
			$new_state['manual'][] = (int) $folder->term_id;
			$new_state['manual']   = array_values( array_unique( array_map( 'intval', $new_state['manual'] ) ) );
			sort( $new_state['manual'], SORT_NUMERIC );
		} else {
			$new_state['manual'] = array_values(
				array_diff(
					$old_state['manual'],
					array( (int) $folder->term_id )
				)
			);
			$reconciliation = new FilingReconciliation();
			foreach ( $old_state['automatic'] as $entry ) {
				if ( (int) $entry['folder_id'] !== (int) $folder->term_id ) {
					continue;
				}
				$exception_key = $reconciliation->path_key( $entry['root'], $entry['segments'] );
				if ( is_wp_error( $exception_key ) ) {
					return $this->error( 'ahx_dms_filing_state', $exception_key->get_error_message(), 500 );
				}
				$already_saved = false;
				foreach ( $new_state['exceptions'] as $exception ) {
					$existing_key = $reconciliation->path_key( $exception['root'], $exception['segments'] );
					if ( is_wp_error( $existing_key ) ) {
						return $this->error( 'ahx_dms_filing_state', $existing_key->get_error_message(), 500 );
					}
					if ( hash_equals( $exception_key, $existing_key ) ) {
						$already_saved = true;
						break;
					}
				}
				if ( ! $already_saved ) {
					$new_state['exceptions'][] = array(
						'root'     => $entry['root'],
						'segments' => $entry['segments'],
					);
				}
			}
		}
		$provenance_changed = $new_state !== $old_state;
		if ( $provenance_changed ) {
			$saved = $states->save( $document, $new_state, $loaded['revision'] );
			if ( is_wp_error( $saved ) ) {
				return $this->error( 'ahx_dms_filing_state', $saved->get_error_message(), 500 );
			}
		}

		$has_link = is_object_in_term( $document, PostTypes::TAX_FOLDER, (int) $folder->term_id );
		if ( is_wp_error( $has_link ) ) {
			$restored = $this->restore_filing_state( $states, $document, $old_state, $provenance_changed );
			if ( is_wp_error( $restored ) ) {
				return $this->error( 'ahx_dms_filing_rollback', $restored->get_error_message(), 500 );
			}
			return $this->error( 'ahx_dms_folder_link', __( 'The folder assignment could not be changed.', 'ahx-wp-dms' ), 500 );
		}
		if ( $link && ! $has_link ) {
			$result = wp_set_object_terms( $document, array( (int) $folder->term_id ), PostTypes::TAX_FOLDER, true );
		} elseif ( ! $link && $has_link ) {
			$result = wp_remove_object_terms( $document, array( (int) $folder->term_id ), PostTypes::TAX_FOLDER );
		} else {
			$result = true;
		}
		if ( is_wp_error( $result ) || false === $result ) {
			$restored = $this->restore_filing_state( $states, $document, $old_state, $provenance_changed );
			if ( is_wp_error( $restored ) ) {
				return $this->error( 'ahx_dms_filing_rollback', $restored->get_error_message(), 500 );
			}
			return $this->error( 'ahx_dms_folder_link', __( 'The folder assignment could not be changed.', 'ahx-wp-dms' ), 500 );
		}
		$confirmed = is_object_in_term( $document, PostTypes::TAX_FOLDER, (int) $folder->term_id );
		if ( is_wp_error( $confirmed ) || $link !== $confirmed ) {
			$restored = $this->restore_filing_state( $states, $document, $old_state, $provenance_changed );
			if ( is_wp_error( $restored ) ) {
				return $this->error( 'ahx_dms_filing_rollback', $restored->get_error_message(), 500 );
			}
			return $this->error( 'ahx_dms_folder_link', __( 'The folder assignment could not be confirmed. Reload the document before retrying.', 'ahx-wp-dms' ), 500 );
		}
		if ( $link !== $has_link ) {
			$action = $link ? AuditLogger::ACTION_FOLDER_LINKED : AuditLogger::ACTION_FOLDER_UNLINKED;
			$audit  = $this->audit( $action, (int) $folder->term_id, $document );
			if ( is_wp_error( $audit ) ) {
				return $audit;
			}
		}
		return new \WP_REST_Response( array( 'linked' => $link ) );
	}

	/**
	 * Restores provenance when a requested folder mutation fails.
	 *
	 * @param FilingStateRepository $states State repository.
	 * @param int                   $document_id Document ID.
	 * @param array<string, mixed>  $old_state Previous state.
	 * @param bool                  $changed Whether the state was changed.
	 * @return true|\WP_Error
	 */
	private function restore_filing_state( FilingStateRepository $states, int $document_id, array $old_state, bool $changed ) {
		if ( ! $changed ) {
			return true;
		}
		$current = $states->read( $document_id );
		if ( is_wp_error( $current ) ) {
			$this->plugin->log( 'error', 'A failed folder change could not restore its previous automatic filing state.' );
			return new \WP_Error( 'ahx_dms_filing_rollback', __( 'The folder assignment failed and its previous automatic filing state could not be restored. Contact an administrator before retrying.', 'ahx-wp-dms' ) );
		}
		$restored = $states->save( $document_id, $old_state, $current['revision'] );
		if ( is_wp_error( $restored ) ) {
			$this->plugin->log( 'error', 'A failed folder change could not restore its previous automatic filing state.' );
			return new \WP_Error( 'ahx_dms_filing_rollback', __( 'The folder assignment failed and its previous automatic filing state could not be restored. Contact an administrator before retrying.', 'ahx-wp-dms' ) );
		}
		return true;
	}

	/**
	 * Records a completed change and reports an incomplete audit explicitly.
	 *
	 * @param string               $action Audit action.
	 * @param int                  $folder_id Folder term ID.
	 * @param int                  $document_id Document ID, or zero.
	 * @param array<string, mixed> $details Additional context.
	 * @return true|\WP_Error
	 */
	private function audit( string $action, int $folder_id, int $document_id = 0, array $details = array() ) {
		$details['folder_id'] = $folder_id;
		if ( $this->plugin->audit()->log( $action, $document_id, 0, $details ) ) {
			return true;
		}
		$this->plugin->log( 'error', 'A folder change succeeded but its audit entry could not be saved.' );
		return $this->error(
			'ahx_dms_folder_audit_failed',
			__( 'The folder change was made, but its audit entry could not be saved. Contact an administrator before retrying.', 'ahx-wp-dms' ),
			500
		);
	}

	/** Acquires the folder mutation lock.
	 *
	 * @return true|\WP_Error
	 */
	private function lock() {
		$result = $this->plugin->storage()->begin_folder_write();
		if ( is_wp_error( $result ) ) {
			return $this->error( 'ahx_dms_folder_busy', __( 'Folders are busy. Please try again later.', 'ahx-wp-dms' ), 409 );
		}
		return true;
	}

	/**
	 * Resolves a folder or returns an error.
	 *
	 * @param int $id Folder term ID.
	 * @return \WP_Term|\WP_Error
	 */
	private function folder( int $id ) {
		$term = $this->plugin->document_access()->visible_term( $id, PostTypes::TAX_FOLDER );
		if ( is_wp_error( $term ) ) {
			return $this->error( 'ahx_dms_folder_read', __( 'Folders could not be loaded.', 'ahx-wp-dms' ), 500 );
		}
		return $term instanceof \WP_Term ? $term : $this->not_found();
	}

	/**
	 * Formats a folder for the response.
	 *
	 * @param \WP_Term $term Folder term.
	 * @return array{id:int,parent:int,name:string}
	 */
	private function format_folder( \WP_Term $term ): array {
		return array(
			'id'     => (int) $term->term_id,
			'parent' => (int) $term->parent,
			'name'   => $term->name,
		);
	}

	/** Returns a not-found error.
	 *
	 * @return \WP_Error
	 */
	private function not_found(): \WP_Error {
		return $this->error( 'ahx_dms_folder_not_found', __( 'Folder or document not found.', 'ahx-wp-dms' ), 404 );
	}

	/**
	 * Constructs an API error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param int    $status HTTP status.
	 */
	private function error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
