<?php
/**
 * Releases one currently previewed automatic filing exception.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Plugin;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Security\DocumentAccessPolicy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FilingExceptionRelease {
	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Releases a currently calculated exception and reconciles the document.
	 *
	 * State, folder links and audit entries are not transactional.
	 *
	 * @return true|\WP_Error
	 */
	public function release( int $document_id, string $token ) {
		if ( ! current_user_can( Capabilities::READ ) || ! current_user_can( Capabilities::EDIT ) || ! current_user_can( Capabilities::MANAGE_FIELDS ) ) {
			return new \WP_Error( 'ahx_dms_filing_release_forbidden', __( 'You are not allowed to perform this action.', 'ahx-wp-dms' ) );
		}
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
			return $this->conflict();
		}
		return $this->plugin->storage()->with_folder_write_lock(
			function () use ( $document_id, $token ) {
				global $wpdb;
				$wpdb->last_error = '';
				$readable = $this->plugin->documents()->is_document( $document_id ) &&
					$this->plugin->document_access()->can_read( $document_id ) &&
					'publish' === get_post_status( $document_id );
				$visibility = get_post_meta( $document_id, DocumentRepository::META_VISIBILITY, false );
				if ( '' !== $wpdb->last_error || ! is_array( $visibility ) || count( $visibility ) > 1 ) {
					return new \WP_Error( 'ahx_dms_filing_release_read', __( 'The document could not be checked for automatic filing.', 'ahx-wp-dms' ) );
				}
				if ( ! $readable || ( $visibility && ! in_array( $visibility[0], array( '', DocumentAccessPolicy::SHARED ), true ) ) ) {
					return new \WP_Error( 'ahx_dms_filing_release_document', __( 'Document not found.', 'ahx-wp-dms' ) );
				}
				$wpdb->last_error = '';
				$document = $this->plugin->documents()->get( $document_id );
				$types    = $this->plugin->document_types()->all();
				if ( is_wp_error( $types ) ) {
					return $types;
				}
				if ( null === $document || ! is_array( $types ) || '' !== $wpdb->last_error ) {
					return new \WP_Error( 'ahx_dms_filing_release_read', __( 'The document could not be checked for automatic filing.', 'ahx-wp-dms' ) );
				}
				$primary = ( new PrimaryCorrespondent( $this->plugin->storage() ) )->get( $document_id );
				if ( is_wp_error( $primary ) ) {
					return $primary;
				}
				$preview = ( new FilingPreview( $this->plugin ) )->calculate( $document, $types, $primary );
				if ( is_wp_error( $preview ) ) {
					return $preview;
				}
				$matches_preview = false;
				foreach ( $preview as $rule ) {
					foreach ( $rule['release_tokens'] as $candidate ) {
						if ( '' !== $candidate && hash_equals( $candidate, $token ) ) {
							$matches_preview = true;
						}
					}
				}
				if ( ! $matches_preview ) {
					return $this->conflict();
				}
				$states = new FilingStateRepository( $this->plugin->storage() );
				$loaded = $states->read( $document_id );
				if ( is_wp_error( $loaded ) ) {
					return $loaded;
				}
				$reconciliation = new FilingReconciliation();
				$index = null;
				foreach ( $loaded['state']['exceptions'] as $i => $exception ) {
					$key = $reconciliation->path_key( $exception['root'], $exception['segments'] );
					if ( is_wp_error( $key ) ) {
						return $key;
					}
					if ( hash_equals( FilingPreview::release_token( $document_id, $loaded['revision'], $key ), $token ) ) {
						$index = $i;
						break;
					}
				}
				if ( null === $index ) {
					return $this->conflict();
				}
				$pending = $this->plugin->filing()->mark_pending( $document_id );
				if ( is_wp_error( $pending ) ) {
					return new \WP_Error( 'ahx_dms_filing_release_pending', __( 'The automatic filing attention status could not be recorded. No exception was changed.', 'ahx-wp-dms' ) );
				}
				$state = $loaded['state'];
				array_splice( $state['exceptions'], $index, 1 );
				$saved = $states->save( $document_id, $state, $loaded['revision'] );
				if ( is_wp_error( $saved ) ) {
					if ( 'ahx_dms_filing_conflict' === $saved->get_error_code() ) {
						return $this->conflict();
					}
					$this->plugin->log( 'error', 'A filing exception release could not be confirmed for document ' . $document_id . ': ' . $saved->get_error_message() );
					return new \WP_Error( 'ahx_dms_filing_release_save', __( 'The filing exception change could not be confirmed. Reload and check the document before retrying.', 'ahx-wp-dms' ) );
				}
				if ( ! $this->plugin->audit()->log( AuditLogger::ACTION_FILING_EXCEPTION_RELEASED, $document_id ) ) {
					$this->plugin->log( 'error', 'A filing exception was released but its audit entry could not be saved for document ' . $document_id . '.' );
					return new \WP_Error( 'ahx_dms_filing_release_audit', __( 'The filing exception was removed, but the audit entry could not be saved. Check the document before reconciling.', 'ahx-wp-dms' ) );
				}
				$result = $this->plugin->filing()->reconcile( $document_id );
				if ( is_wp_error( $result ) ) {
					return new \WP_Error( 'ahx_dms_filing_release_partial', __( 'The filing exception was removed, but automatic filing could not be completed. Check the document and its folders before retrying.', 'ahx-wp-dms' ) );
				}
				return true;
			}
		);
	}

	private function conflict(): \WP_Error {
		return new \WP_Error( 'ahx_dms_filing_release_conflict', __( 'The filing exception or document changed. Reload the document before retrying.', 'ahx-wp-dms' ) );
	}
}
