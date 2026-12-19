<?php
/**
 * Persistent document type definitions.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages type definitions under the shared document mutation lock.
 */
final class DocumentTypes {
	public const OPTION = 'ahx_dms_document_types';
	public const META   = '_ahx_dms_document_type';

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Returns stored definitions or the initial invoice type.
	 *
	 * @return array<string, array<string, mixed>>|\WP_Error
	 */
	public function all() {
		$types = get_option( self::OPTION, null );
		if ( null === $types ) {
			return array( 'invoice' => DocumentTypeRules::invoice() );
		}
		if ( ! is_array( $types ) ) {
			return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
		}
		foreach ( $types as $key => $type ) {
			if ( ! is_string( $key ) || '' === $key || sanitize_key( $key ) !== $key || ! is_array( $type ) ) {
				return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
			}
			if ( array_key_exists( 'filing_rules', $type ) && ( ! is_array( $type['filing_rules'] ) || ! array_is_list( $type['filing_rules'] ) || count( $type['filing_rules'] ) > FilingPlan::MAX_RULES ) ) {
				return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
			}
			if ( array_key_exists( 'conditional_required', $type ) ) {
				$condition = $type['conditional_required'];
				if (
					! is_array( $condition ) ||
					! isset( $condition['field'], $condition['source'] ) ||
					! is_string( $condition['field'] ) ||
					! is_string( $condition['source'] ) ||
					( array_key_exists( 'value', $condition ) === array_key_exists( 'values', $condition ) )
				) {
					return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
				}
				$values = array_key_exists( 'values', $condition ) ? $condition['values'] : array( $condition['value'] );
				if ( ! is_array( $values ) || ! array_is_list( $values ) || ! $values || count( array_filter( $values, 'is_string' ) ) !== count( $values ) ) {
					return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
				}
			}
		}
		return $types;
	}

	/**
	 * Saves a definition, rejecting stale edits and invalid fields.
	 *
	 * @param string               $key Type key.
	 * @param array<string, mixed> $definition Definition.
	 * @param string               $expected Hash of the displayed definition, or empty for a new type.
	 * @return true|\WP_Error
	 */
	public function save( string $key, array $definition, string $expected ) {
		if ( '' === $key || strlen( $key ) > 64 || sanitize_key( $key ) !== $key ) {
			return new \WP_Error( 'ahx_dms_type_key', __( 'Enter a valid document type key.', 'ahx-wp-dms' ) );
		}
		return $this->plugin->storage()->with_folder_write_lock(
			function () use ( $key, $definition, $expected ) {
				global $wpdb;
				wp_cache_delete( self::OPTION, 'options' );
				wp_cache_delete( 'notoptions', 'options' );
				$types = $this->all();
				if ( is_wp_error( $types ) ) {
					return $types;
				}
				$old = isset( $types[ $key ] ) ? $this->revision( $types[ $key ] ) : '';
				if ( ! hash_equals( $old, $expected ) ) {
					return new \WP_Error( 'ahx_dms_type_conflict', __( 'This document type changed. Reload the page before saving.', 'ahx-wp-dms' ) );
				}
				$fields = $this->plugin->fields()->all( false );
				if ( '' !== $wpdb->last_error ) {
					return new \WP_Error( 'ahx_dms_fields_read', __( 'Custom fields could not be loaded.', 'ahx-wp-dms' ) );
				}
				$clean = ( new DocumentTypeRules() )->validate_definition( $definition, $fields );
				if ( is_wp_error( $clean ) ) {
					return $clean;
				}
				if ( isset( $clean['filing_rules'] ) ) {
					$filing_rules = ( new FilingRuleValidator() )->validate( $clean['filing_rules'], $fields );
					if ( is_wp_error( $filing_rules ) ) {
						return $filing_rules;
					}
					$clean['filing_rules'] = $filing_rules;
				}
				foreach ( $clean['filing_rules'] ?? array() as $rule ) {
					$folder = $this->plugin->document_access()->visible_term( $rule['root'], PostTypes::TAX_FOLDER );
					if ( is_wp_error( $folder ) ) {
						return new \WP_Error( 'ahx_dms_filing_root_read', __( 'The automatic filing root could not be checked. Try again.', 'ahx-wp-dms' ) );
					}
					if ( ! $folder instanceof \WP_Term ) {
						return new \WP_Error( 'ahx_dms_filing_root', __( 'Choose an existing folder visible to you as the automatic filing root.', 'ahx-wp-dms' ) );
					}
				}
				$types[ $key ] = $clean;
				if ( ! update_option( self::OPTION, $types, false ) && get_option( self::OPTION, null ) !== $types ) {
					return new \WP_Error( 'ahx_dms_types_save', __( 'Document type definitions could not be saved.', 'ahx-wp-dms' ) );
				}
				return true;
			}
		);
	}

	/**
	 * Checks whether a folder is referenced as an automatic filing root.
	 *
	 * @param int $folder_id Folder term ID.
	 * @return bool|\WP_Error
	 */
	public function references_folder( int $folder_id ) {
		$types = $this->all();
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		foreach ( $types as $type ) {
			$rules = $type['filing_rules'] ?? array();
			if ( ! is_array( $rules ) || ! array_is_list( $rules ) ) {
				return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
			}
			foreach ( $rules as $rule ) {
				if ( ! is_array( $rule ) || ! isset( $rule['root'] ) || ! is_int( $rule['root'] ) ) {
					return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
				}
				if ( $folder_id === $rule['root'] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Returns a stable revision for optimistic concurrency checks.
	 *
	 * @param array<string, mixed> $definition Definition.
	 */
	public function revision( array $definition ): string {
		return hash( 'sha256', serialize( $definition ) );
	}

	/**
	 * Revisions only the type settings returned to document editors.
	 *
	 * @param array<string, mixed> $definition Definition.
	 */
	public function document_revision( array $definition ): string {
		unset( $definition['filing_rules'] );
		return $this->revision( $definition );
	}

	/**
	 * Checks whether a custom field is explicitly referenced by any type.
	 *
	 * @return bool|\WP_Error
	 */
	public function references_field( string $field_key ) {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$types = $this->all();
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		foreach ( $types as $type ) {
			if ( ! isset( $type['fields'] ) || ! is_array( $type['fields'] ) ) {
				return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
			}
			if ( array_key_exists( 'custom.' . $field_key, $type['fields'] ) ) {
				return true;
			}
			foreach ( $type['filing_rules'] ?? array() as $rule ) {
				if ( ! is_array( $rule ) || ! isset( $rule['levels'] ) || ! is_array( $rule['levels'] ) ) {
					return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
				}
				foreach ( $rule['levels'] as $level ) {
					if ( is_array( $level ) && ( $level['source'] ?? null ) === 'custom.' . $field_key ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Prevents edits that would invalidate an existing conditional rule.
	 *
	 * The caller must hold the shared field/type write lock.
	 *
	 * @param int                  $id Field id.
	 * @param array<string, mixed> $data Proposed field data.
	 * @return true|\WP_Error
	 */
	public function validate_field_update( int $id, array $data ) {
		global $wpdb;
		$proposed = $this->plugin->fields()->preview_update( $id, $data );
		if ( is_wp_error( $proposed ) ) {
			return $proposed;
		}
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$types = $this->all();
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		$fields = $this->plugin->fields()->all( false );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_fields_read', __( 'Custom fields could not be loaded.', 'ahx-wp-dms' ) );
		}
		$current = null;
		foreach ( $fields as $index => $field ) {
			if ( $id === $field['id'] ) {
				$current = $field;
				$fields[ $index ] = $proposed;
				break;
			}
		}
		if ( null === $current ) {
			return new \WP_Error( 'ahx_dms_field_not_found', __( 'Custom field not found.', 'ahx-wp-dms' ) );
		}
		$key = 'custom.' . $current['field_key'];
		foreach ( $types as $type ) {
			if ( array_key_exists( 'conditional_required', $type ) && ! is_array( $type['conditional_required'] ) ) {
				return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
			}
			$condition = $type['conditional_required'] ?? null;
			if (
				is_array( $condition ) &&
				( ( $condition['field'] ?? null ) === $key || ( $condition['source'] ?? null ) === $key ) &&
				( $current['field_type'] !== $proposed['field_type'] || is_wp_error( ( new DocumentTypeRules() )->validate_definition( $type, $fields ) ) )
			) {
				return new \WP_Error( 'ahx_dms_field_condition', __( 'This change would invalidate a document type condition. Adjust the condition first.', 'ahx-wp-dms' ) );
			}
			$rules = $type['filing_rules'] ?? array();
			if ( ! is_array( $rules ) || ! array_is_list( $rules ) ) {
				return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
			}
			$references_filing_source = false;
			foreach ( $rules as $rule ) {
				if ( ! is_array( $rule ) || ! isset( $rule['levels'] ) || ! is_array( $rule['levels'] ) ) {
					return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
				}
				foreach ( $rule['levels'] as $level ) {
					if ( ! is_array( $level ) ) {
						return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
					}
					if ( ( $level['source'] ?? null ) === $key ) {
						$references_filing_source = true;
					}
				}
			}
			if ( $references_filing_source && is_wp_error( ( new FilingRuleValidator() )->validate( $rules, $fields ) ) ) {
				return new \WP_Error( 'ahx_dms_field_filing', __( 'This change would invalidate an automatic filing rule. Adjust the document type rule first.', 'ahx-wp-dms' ) );
			}
		}
		return true;
	}
}
