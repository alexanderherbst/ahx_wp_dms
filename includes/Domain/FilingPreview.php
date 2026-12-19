<?php
/**
 * Produces a read-only automatic filing preview for one document.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves configured rules without creating folders or changing assignments.
 */
final class FilingPreview {
	/** @var Plugin */
	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Calculates paths for an authorized document and verifies root visibility.
	 *
	 * The caller must authorize access to the document and its filing rules.
	 * Exception indicators describe the stored state at the time it was read.
	 *
	 * @param array<string, mixed> $document Document data.
	 * @param array<string, array<string, mixed>> $types Document type definitions.
	 * @param int                  $primary_correspondent Primary correspondent ID.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public function calculate( array $document, array $types, int $primary_correspondent ) {
		$type_key = $document['document_type'] ?? '';
		if ( ! is_string( $type_key ) || '' === $type_key || ! isset( $types[ $type_key ] ) ) {
			return array();
		}
		$type = $types[ $type_key ];
		if ( empty( $type['filing_rules'] ) ) {
			return array();
		}

		global $wpdb;
		$wpdb->last_error = '';
		$fields           = $this->plugin->fields()->all( true );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_filing_preview_fields', __( 'Custom field definitions could not be loaded.', 'ahx-wp-dms' ) );
		}

		$type_labels = array();
		foreach ( $types as $key => $definition ) {
			if ( isset( $definition['label'] ) && is_string( $definition['label'] ) ) {
				$type_labels[ $key ] = $definition['label'];
			}
		}
		$document['primary_correspondent'] = $primary_correspondent;
		$plans = ( new FilingPlan() )->calculate( $type['filing_rules'], $document, $fields, $type_labels );
		if ( is_wp_error( $plans ) ) {
			return $plans;
		}

		$document_id = $document['id'] ?? null;
		if ( ! is_int( $document_id ) || $document_id < 1 ) {
			return new \WP_Error( 'ahx_dms_filing_preview_document', __( 'The automatic filing state could not be loaded. No folder assignments were changed.', 'ahx-wp-dms' ) );
		}
		$loaded = ( new FilingStateRepository( $this->plugin->storage() ) )->read( $document_id );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		$reconciliation = new FilingReconciliation();
		$exceptions     = array();
		foreach ( $loaded['state']['exceptions'] as $exception ) {
			$key = $reconciliation->path_key( $exception['root'], $exception['segments'] );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			$exceptions[ $key ] = true;
		}

		foreach ( $plans as &$plan ) {
			$root = $this->plugin->document_access()->visible_term( $plan['root'], PostTypes::TAX_FOLDER );
			if ( is_wp_error( $root ) ) {
				return $root;
			}
			if ( ! $root instanceof \WP_Term ) {
				return new \WP_Error( 'ahx_dms_filing_preview_root', __( 'A filing rule refers to a folder that is not available to you.', 'ahx-wp-dms' ) );
			}
			$plan['root_name'] = $root->name;
			$plan['suppressed'] = array();
			$plan['release_tokens'] = array();
			foreach ( $plan['paths'] as &$path ) {
				$key = $reconciliation->path_key( $plan['root'], $path );
				if ( is_wp_error( $key ) ) {
					return $key;
				}
				$plan['suppressed'][] = isset( $exceptions[ $key ] );
				$plan['release_tokens'][] = isset( $exceptions[ $key ] ) ? self::release_token( $document_id, $loaded['revision'], $key ) : '';
				$parent_id = (int) $root->term_id;
				foreach ( $path as &$segment ) {
					$matches = array();
					if ( $parent_id > 0 ) {
						global $wpdb;
						$wpdb->last_error = '';
						$children         = get_terms(
							array(
								'taxonomy'   => PostTypes::TAX_FOLDER,
								'parent'     => $parent_id,
								'name'       => $segment['label'],
								'hide_empty' => false,
								'number'     => 2,
							)
						);
						if ( is_wp_error( $children ) || '' !== $wpdb->last_error || ! is_array( $children ) ) {
							return new \WP_Error( 'ahx_dms_filing_preview_folders', __( 'Folders could not be checked for the filing preview.', 'ahx-wp-dms' ) );
						}
						$matches = array_values(
							array_filter(
								$children,
								static fn( $child ): bool => $child instanceof \WP_Term && $child->name === $segment['label']
							)
						);
					}
					if ( count( $matches ) > 1 ) {
						return new \WP_Error( 'ahx_dms_filing_preview_ambiguous', __( 'More than one visible folder has the same name at this filing level. Rename a folder before continuing.', 'ahx-wp-dms' ) );
					}
					$segment['folder_exists'] = 1 === count( $matches );
					$parent_id                = $matches ? (int) $matches[0]->term_id : 0;
				}
				unset( $segment );
			}
			unset( $path );
		}
		unset( $plan );
		return $plans;
	}

	/**
	 * Binds a path and state revision to a document without exposing either.
	 */
	public static function release_token( int $document_id, string $revision, string $path_key ): string {
		return hash_hmac( 'sha256', $document_id . ':' . $revision . ':' . $path_key, wp_salt( 'auth' ) );
	}
}
