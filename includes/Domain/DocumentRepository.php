<?php
/**
 * Repository for document posts and their metadata.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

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

	/**
	 * Creates a document.
	 *
	 * @param array<string, mixed> $data Document data (title, meta, terms).
	 * @return int|\WP_Error New post id.
	 */
	public function create( array $data ) {
		$post_id = wp_insert_post(
			array(
				'post_type'   => PostTypes::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( (string) ( $data['title'] ?? __( 'Untitled document', 'ahx-wp-dms' ) ) ),
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$this->apply_meta_and_terms( (int) $post_id, $data );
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
		if ( array_key_exists( 'title', $data ) ) {
			$result = wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => sanitize_text_field( (string) $data['title'] ),
				),
				true
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		$this->apply_meta_and_terms( $post_id, $data );
		return true;
	}

	/**
	 * Applies metadata and taxonomy terms from a data array.
	 *
	 * @param int                  $post_id Document id.
	 * @param array<string, mixed> $data    Document data.
	 */
	private function apply_meta_and_terms( int $post_id, array $data ): void {
		$meta_map = array(
			'doc_date'        => array( self::META_DOC_DATE, 'date' ),
			'reference'       => array( self::META_REFERENCE, 'text' ),
			'amount'          => array( self::META_AMOUNT, 'amount' ),
			'currency'        => array( self::META_CURRENCY, 'currency' ),
			'due_date'        => array( self::META_DUE_DATE, 'date' ),
			'notes'           => array( self::META_NOTES, 'multiline' ),
			'retention_until' => array( self::META_RETENTION_UNTIL, 'date' ),
			'source'          => array( self::META_SOURCE, 'key' ),
		);
		foreach ( $meta_map as $key => list( $meta_key, $type ) ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			$value = $this->sanitize_meta( $data[ $key ], $type );
			if ( '' === $value ) {
				delete_post_meta( $post_id, $meta_key );
			} else {
				update_post_meta( $post_id, $meta_key, $value );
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
					update_post_meta( $post_id, self::META_CF_PREFIX . $field_key, $value );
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
		return (bool) wp_trash_post( $post_id );
	}

	/**
	 * Restores a document from trash.
	 *
	 * @param int $post_id Document id.
	 */
	public function restore( int $post_id ): bool {
		return (bool) wp_untrash_post( $post_id );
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
