<?php
/**
 * Repository for document posts and their metadata.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Plugin;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Security\DocumentAccessPolicy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD access to documents (CPT + postmeta + taxonomies).
 */
final class DocumentRepository {

	public const META_DOC_DATE        = '_ahx_dms_doc_date';
	public const META_REFERENCE       = '_ahx_dms_reference';
	public const META_AMOUNT          = '_ahx_dms_amount';
	public const META_CURRENCY        = '_ahx_dms_currency';
	public const META_DUE_DATE        = '_ahx_dms_due_date';
	public const META_NOTES           = '_ahx_dms_notes';
	public const META_RETENTION_UNTIL = '_ahx_dms_retention_until';
	public const META_SOURCE          = '_ahx_dms_source';
	public const META_CF_PREFIX       = '_ahx_dms_cf_';
	public const META_VISIBILITY      = '_ahx_dms_visibility';
	public const META_OWNER_ID        = '_ahx_dms_owner_id';

	/**
	 * Creates a document.
	 *
	 * @param array<string, mixed> $data Document data (title, meta, terms).
	 * @return int|\WP_Error New post id.
	 */
	public function create( array $data ) {
		if ( ( isset( $data['document_type'] ) && '' !== $data['document_type'] ) || array_key_exists( 'custom_fields', $data ) ) {
			return Plugin::instance()->storage()->with_folder_write_lock(
				function () use ( $data ) {
					$prepared = $this->prepare_type( $data, array() );
					return is_wp_error( $prepared ) ? $prepared : $this->create_prepared( $prepared );
				}
			);
		}
		return $this->create_prepared( $data );
	}

	/** Creates a document after any type validation. */
	private function create_prepared( array $data ) {
		$data = $this->prepare_custom_fields( $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$visibility = $data['visibility'] ?? DocumentAccessPolicy::SHARED;
		if ( ! is_string( $visibility ) || ! in_array( $visibility, array( DocumentAccessPolicy::SHARED, DocumentAccessPolicy::PRIVATE ), true ) ) {
			return new \WP_Error( 'ahx_dms_invalid_visibility', __( 'Invalid document visibility.', 'ahx-wp-dms' ) );
		}

		$typed     = ! empty( $data['document_type'] );
		$title     = sanitize_text_field( (string) ( $data['title'] ?? __( 'Untitled document', 'ahx-wp-dms' ) ) );
		$post_data = array(
			'post_type'   => PostTypes::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $typed ? wp_slash( $title ) : $title,
			'post_author' => get_current_user_id(),
		);
		if ( DocumentAccessPolicy::PRIVATE === $visibility ) {
			$owner_id = get_current_user_id();
			if ( $owner_id < 1 || ! current_user_can( Capabilities::READ ) ) {
				return new \WP_Error( 'ahx_dms_private_visibility_forbidden', __( 'You are not allowed to create private documents.', 'ahx-wp-dms' ) );
			}
			$post_data['meta_input'] = array(
				self::META_VISIBILITY => DocumentAccessPolicy::PRIVATE,
				self::META_OWNER_ID   => $owner_id,
			);
		}

		$post_id = wp_insert_post(
			$post_data,
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$this->apply_meta_and_terms( (int) $post_id, $data, $typed );
		if ( $typed ) {
			$verified = $this->verify_type_metadata( (int) $post_id, $data );
			if ( is_wp_error( $verified ) ) {
				if ( ! wp_delete_post( (int) $post_id, true ) ) {
					error_log( '[ahx_wp_dms] A document could not be removed after its metadata failed to save.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A failed cleanup requires operator attention.
				}
				return $verified;
			}
			$filing = Plugin::instance()->filing()->reconcile( (int) $post_id );
			if ( is_wp_error( $filing ) ) {
				return (int) $post_id;
			}
		}
		return (int) $post_id;
	}

	/**
	 * Updates a document.
	 *
	 * @param int                  $post_id Document id.
	 * @param array<string, mixed> $data    Partial document data.
	 * @return true|\WP_Error
	 */
	public function update( int $post_id, array $data ) {
		if ( ! $this->is_document( $post_id ) ) {
			return new \WP_Error( 'ahx_dms_not_found', __( 'Document not found.', 'ahx-wp-dms' ) );
		}
		if ( array_key_exists( 'document_type', $data ) || array_key_exists( 'custom_fields', $data ) || array_key_exists( 'correspondents', $data ) || '' !== (string) get_post_meta( $post_id, DocumentTypes::META, true ) ) {
			return Plugin::instance()->storage()->with_folder_write_lock(
				function () use ( $post_id, $data ) {
					wp_cache_delete( $post_id, 'post_meta' );
					$current = $this->get( $post_id );
					if ( null === $current ) {
						return new \WP_Error( 'ahx_dms_not_found', __( 'Document not found.', 'ahx-wp-dms' ) );
					}
					$prepared = $this->prepare_type( $data, $current );
					if ( is_wp_error( $prepared ) ) {
						return $prepared;
					}
					$result = $this->update_prepared( $post_id, $prepared );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
					$filing = Plugin::instance()->filing()->reconcile( $post_id );
					return is_wp_error( $filing ) ? $this->filing_partial_error( $post_id, $filing ) : true;
				}
			);
		}
		return $this->update_prepared( $post_id, $data );
	}

	/** Updates a document after any type validation. */
	private function update_prepared( int $post_id, array $data ) {
		if ( array_key_exists( 'correspondents', $data ) ) {
			$protected = ( new PrimaryCorrespondent( Plugin::instance()->storage() ) )->require_retained( $post_id, (array) $data['correspondents'] );
			if ( is_wp_error( $protected ) ) {
				return $protected;
			}
		}
		$data = $this->prepare_custom_fields( $data );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$typed = array_key_exists( 'document_type', $data )
			? '' !== $data['document_type']
			: '' !== (string) get_post_meta( $post_id, DocumentTypes::META, true );
		if ( array_key_exists( 'title', $data ) ) {
			$title = sanitize_text_field( (string) $data['title'] );
			$result = wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => $typed ? wp_slash( $title ) : $title,
				),
				true
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		$this->apply_meta_and_terms( $post_id, $data, $typed );
		if ( array_key_exists( 'document_type', $data ) && (string) get_post_meta( $post_id, DocumentTypes::META, true ) !== $data['document_type'] ) {
			return new \WP_Error( 'ahx_dms_type_save', __( 'The document type could not be saved. Other changes may have been saved; reload and check the document.', 'ahx-wp-dms' ) );
		}
		if ( '' !== (string) get_post_meta( $post_id, DocumentTypes::META, true ) ) {
			$verified = $this->verify_type_metadata( $post_id, $data );
			if ( is_wp_error( $verified ) ) {
				return $verified;
			}
		}
		return true;
	}

	/**
	 * Reports a filing failure without implying that document metadata was rolled back.
	 *
	 * @param int       $post_id Document identifier.
	 * @param \WP_Error $error Filing error.
	 */
	private function filing_partial_error( int $post_id, \WP_Error $error ): \WP_Error {
		$message = sprintf(
			/* translators: 1: document ID, 2: filing error message */
			__( 'Document #%1$d was saved, but automatic filing could not be completed: %2$s', 'ahx-wp-dms' ),
			$post_id,
			$error->get_error_message()
		);
		return new \WP_Error(
			'ahx_dms_filing_partial',
			$message,
			array(
				'status'      => 500,
				'document_id' => $post_id,
			)
		);
	}

	/**
	 * Validates supplied IBAN and payment status fields even without a type.
	 *
	 * @param array<string, mixed> $data Partial document data.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function prepare_custom_fields( array $data ) {
		if ( ! array_key_exists( 'custom_fields', $data ) ) {
			return $data;
		}
		if ( ! is_array( $data['custom_fields'] ) ) {
			return new \WP_Error( 'ahx_dms_type_field', __( 'A document field has an invalid value.', 'ahx-wp-dms' ) );
		}
		foreach ( $data['custom_fields'] as $key => $value ) {
			if ( '' === (string) $key || sanitize_key( (string) $key ) !== (string) $key ) {
				return new \WP_Error( 'ahx_dms_type_field', __( 'A document field has an invalid value.', 'ahx-wp-dms' ) );
			}
		}
		if ( ! $data['custom_fields'] ) {
			return $data;
		}
		global $wpdb;
		$fields = Plugin::instance()->fields()->all( false );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_fields_read', __( 'Custom fields could not be loaded.', 'ahx-wp-dms' ) );
		}
		foreach ( $fields as $field ) {
			$key = $field['field_key'];
			if ( ! in_array( $field['field_type'], array( 'iban', 'payment_status' ), true ) || ! array_key_exists( $key, $data['custom_fields'] ) ) {
				continue;
			}
			$value = $data['custom_fields'][ $key ];
			if ( 'payment_status' === $field['field_type'] ) {
				if ( ! is_string( $value ) || ( '' !== $value && ! in_array( $value, $field['field_options'], true ) ) ) {
					return new \WP_Error( 'ahx_dms_invalid_payment_status', __( 'Select a valid payment status.', 'ahx-wp-dms' ) );
				}
				continue;
			}
			if ( ! is_string( $value ) ) {
				return new \WP_Error( 'ahx_dms_invalid_iban', __( 'The IBAN has an invalid format or checksum.', 'ahx-wp-dms' ) );
			}
			$value = Iban::normalize( $value );
			if ( '' !== $value && ! Iban::is_valid( $value ) ) {
				return new \WP_Error( 'ahx_dms_invalid_iban', __( 'The IBAN has an invalid format or checksum.', 'ahx-wp-dms' ) );
			}
			$data['custom_fields'][ $key ] = $value;
		}
		return $data;
	}

	/** Checks typed document metadata writes without treating unchanged values as failures. */
	private function verify_type_metadata( int $post_id, array $data ) {
		$meta_map = array(
			'document_type' => array( DocumentTypes::META, 'key' ),
			'doc_date'      => array( self::META_DOC_DATE, 'date' ),
			'reference'     => array( self::META_REFERENCE, 'text' ),
			'amount'        => array( self::META_AMOUNT, 'amount' ),
			'currency'      => array( self::META_CURRENCY, 'currency' ),
			'due_date'      => array( self::META_DUE_DATE, 'date' ),
			'notes'         => array( self::META_NOTES, 'multiline' ),
		);
		wp_cache_delete( $post_id, 'post_meta' );
		foreach ( $meta_map as $key => list( $meta_key, $type ) ) {
			if ( array_key_exists( $key, $data ) && (string) get_post_meta( $post_id, $meta_key, true ) !== $this->sanitize_meta( $data[ $key ], $type ) ) {
				return new \WP_Error( 'ahx_dms_type_save', __( 'Document metadata could not be saved. Other changes may have been saved; reload and check the document.', 'ahx-wp-dms' ) );
			}
		}
		foreach ( $data['custom_fields'] ?? array() as $key => $value ) {
			$meta_key = self::META_CF_PREFIX . sanitize_key( (string) $key );
			if ( (string) get_post_meta( $post_id, $meta_key, true ) !== sanitize_text_field( (string) $value ) ) {
				return new \WP_Error( 'ahx_dms_type_save', __( 'Document metadata could not be saved. Other changes may have been saved; reload and check the document.', 'ahx-wp-dms' ) );
			}
		}
		return true;
	}

	/**
	 * Validates the effective document type and derives the stored title.
	 *
	 * @param array<string, mixed> $data Partial update.
	 * @param array<string, mixed> $current Existing values.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function prepare_type( array $data, array $current ) {
		$type = $data['document_type'] ?? ( $current['document_type'] ?? '' );
		if ( ! is_string( $type ) || ( '' !== $type && sanitize_key( $type ) !== $type ) ) {
			return new \WP_Error( 'ahx_dms_type_key', __( 'Enter a valid document type key.', 'ahx-wp-dms' ) );
		}
		if ( '' === $type ) {
			return $data;
		}
		wp_cache_delete( DocumentTypes::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$types = Plugin::instance()->document_types()->all();
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		if ( ! isset( $types[ $type ] ) ) {
			return new \WP_Error( 'ahx_dms_type_not_found', __( 'Document type not found.', 'ahx-wp-dms' ) );
		}
		if ( isset( $data['expected_type_revision'] ) && ( ! is_string( $data['expected_type_revision'] ) || ! hash_equals( Plugin::instance()->document_types()->document_revision( $types[ $type ] ), $data['expected_type_revision'] ) ) ) {
			return new \WP_Error( 'ahx_dms_type_conflict', __( 'This document type changed. Reload the page before saving.', 'ahx-wp-dms' ) );
		}
		global $wpdb;
		$fields = Plugin::instance()->fields()->all( false );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_fields_read', __( 'Custom fields could not be loaded.', 'ahx-wp-dms' ) );
		}
		return ( new DocumentTypeRules() )->prepare( $types[ $type ], $fields, $current, $data );
	}

	/**
	 * Applies metadata and taxonomy terms from a data array.
	 *
	 * @param int                  $post_id Document id.
	 * @param array<string, mixed> $data    Document data.
	 */
	private function apply_meta_and_terms( int $post_id, array $data, bool $slash_values = false ): void {
		$meta_map = array(
			'doc_date'        => array( self::META_DOC_DATE, 'date' ),
			'reference'       => array( self::META_REFERENCE, 'text' ),
			'amount'          => array( self::META_AMOUNT, 'amount' ),
			'currency'        => array( self::META_CURRENCY, 'currency' ),
			'due_date'        => array( self::META_DUE_DATE, 'date' ),
			'notes'           => array( self::META_NOTES, 'multiline' ),
			'retention_until' => array( self::META_RETENTION_UNTIL, 'date' ),
			'source'          => array( self::META_SOURCE, 'key' ),
			'document_type'   => array( DocumentTypes::META, 'key' ),
		);
		foreach ( $meta_map as $key => list( $meta_key, $type ) ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			$value = $this->sanitize_meta( $data[ $key ], $type );
			if ( '' === $value ) {
				delete_post_meta( $post_id, $meta_key );
			} else {
				update_post_meta( $post_id, $meta_key, $slash_values ? wp_slash( $value ) : $value );
			}
		}

		if ( array_key_exists( 'custom_fields', $data ) && is_array( $data['custom_fields'] ) ) {
			foreach ( $data['custom_fields'] as $field_key => $value ) {
				$field_key = sanitize_key( (string) $field_key );
				if ( '' === $field_key ) {
					continue;
				}
				$value = sanitize_text_field( (string) $value );
				if ( '' === $value ) {
					delete_post_meta( $post_id, self::META_CF_PREFIX . $field_key );
				} else {
					update_post_meta( $post_id, self::META_CF_PREFIX . $field_key, $slash_values ? wp_slash( $value ) : $value );
				}
			}
		}

		$tax_map = array(
			'categories'     => PostTypes::TAX_CATEGORY,
			'tags'           => PostTypes::TAX_TAG,
			'correspondents' => PostTypes::TAX_CORRESPONDENT,
		);
		foreach ( $tax_map as $key => $taxonomy ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			$terms = $this->normalize_terms( $data[ $key ], $taxonomy );
			wp_set_object_terms( $post_id, $terms, $taxonomy, false );
		}
	}

	/**
	 * Normalizes a term list: ints stay ids, strings become (new) terms.
	 *
	 * @param mixed  $raw      Raw term input.
	 * @param string $taxonomy Taxonomy name.
	 * @return int[] Term ids.
	 */
	private function normalize_terms( $raw, string $taxonomy ): array {
		$result = array();
		foreach ( (array) $raw as $item ) {
			if ( is_numeric( $item ) ) {
				$term_id = absint( $item );
				if ( $term_id > 0 && term_exists( $term_id, $taxonomy ) ) {
					$result[] = $term_id;
				}
				continue;
			}
			$name = sanitize_text_field( (string) $item );
			if ( '' === $name ) {
				continue;
			}
			$existing = get_term_by( 'name', $name, $taxonomy );
			if ( $existing instanceof \WP_Term ) {
				$result[] = (int) $existing->term_id;
				continue;
			}
			$created = wp_insert_term( $name, $taxonomy );
			if ( ! is_wp_error( $created ) ) {
				$result[] = (int) $created['term_id'];
			}
		}
		return $result;
	}

	/**
	 * Sanitizes a meta value by logical type.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $type  Logical type.
	 */
	private function sanitize_meta( $value, string $type ): string {
		$value = (string) $value;
		switch ( $type ) {
			case 'date':
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
			case 'amount':
				$value = str_replace( ',', '.', trim( $value ) );
				return is_numeric( $value ) ? sprintf( '%.2F', (float) $value ) : '';
			case 'currency':
				$value = strtoupper( sanitize_text_field( $value ) );
				return preg_match( '/^[A-Z]{3}$/', $value ) ? $value : '';
			case 'multiline':
				return sanitize_textarea_field( $value );
			case 'key':
				return sanitize_key( $value );
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Returns a document with metadata and terms, or null.
	 *
	 * @param int $post_id Document id.
	 * @return array<string, mixed>|null
	 */
	public function get( int $post_id ): ?array {
		if ( ! $this->is_document( $post_id ) ) {
			return null;
		}
		$post = get_post( $post_id );

		$custom_fields = array();
		$all_meta      = get_post_meta( $post_id );
		foreach ( $all_meta as $meta_key => $values ) {
			if ( 0 === strpos( $meta_key, self::META_CF_PREFIX ) ) {
				$custom_fields[ substr( $meta_key, strlen( self::META_CF_PREFIX ) ) ] = (string) ( $values[0] ?? '' );
			}
		}

		return array(
			'id'              => $post_id,
			'title'           => $post->post_title,
			'document_type'   => (string) get_post_meta( $post_id, DocumentTypes::META, true ),
			'status'          => $post->post_status,
			'created_at'      => $post->post_date_gmt,
			'author'          => (int) $post->post_author,
			'doc_date'        => (string) get_post_meta( $post_id, self::META_DOC_DATE, true ),
			'reference'       => (string) get_post_meta( $post_id, self::META_REFERENCE, true ),
			'amount'          => (string) get_post_meta( $post_id, self::META_AMOUNT, true ),
			'currency'        => (string) get_post_meta( $post_id, self::META_CURRENCY, true ),
			'due_date'        => (string) get_post_meta( $post_id, self::META_DUE_DATE, true ),
			'notes'           => (string) get_post_meta( $post_id, self::META_NOTES, true ),
			'retention_until' => (string) get_post_meta( $post_id, self::META_RETENTION_UNTIL, true ),
			'source'          => (string) get_post_meta( $post_id, self::META_SOURCE, true ),
			'custom_fields'   => $custom_fields,
			'categories'      => $this->terms_of( $post_id, PostTypes::TAX_CATEGORY ),
			'tags'            => $this->terms_of( $post_id, PostTypes::TAX_TAG ),
			'correspondents'  => $this->terms_of( $post_id, PostTypes::TAX_CORRESPONDENT ),
		);
	}

	/**
	 * Returns id/name pairs of assigned terms.
	 *
	 * @param int    $post_id  Document id.
	 * @param string $taxonomy Taxonomy name.
	 * @return array<int, array{id: int, name: string}>
	 */
	private function terms_of( int $post_id, string $taxonomy ): array {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		return array_map(
			static fn( \WP_Term $term ): array => array(
				'id'   => (int) $term->term_id,
				'name' => $term->name,
			),
			$terms
		);
	}

	/**
	 * Checks whether a post id refers to a DMS document.
	 *
	 * @param int $post_id Post id.
	 */
	public function is_document( int $post_id ): bool {
		return PostTypes::POST_TYPE === get_post_type( $post_id );
	}

	/**
	 * Moves a document to trash (soft delete).
	 *
	 * @param int $post_id Document id.
	 */
	public function trash( int $post_id ): bool {
		if ( ! EMPTY_TRASH_DAYS ) {
			return false;
		}
		return (bool) wp_trash_post( $post_id );
	}

	/**
	 * Restores a document from trash.
	 *
	 * @param int $post_id Document id.
	 */
	public function restore( int $post_id ): bool {
		$restore_status = static function ( string $status, int $id, string $previous ) use ( $post_id ): string {
			if ( $id === $post_id && 'publish' === $previous && PostTypes::POST_TYPE === get_post_type( $id ) ) {
				return 'publish';
			}
			return $status;
		};
		add_filter( 'wp_untrash_post_status', $restore_status, 10, 3 );
		try {
			return (bool) wp_untrash_post( $post_id );
		} finally {
			remove_filter( 'wp_untrash_post_status', $restore_status, 10 );
		}
	}

	/**
	 * Permanently deletes a document post.
	 *
	 * @param int $post_id Document id.
	 */
	public function delete_permanently( int $post_id ): bool {
		return (bool) wp_delete_post( $post_id, true );
	}
}
