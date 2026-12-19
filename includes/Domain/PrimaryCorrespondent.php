<?php
/**
 * Manages the optional primary correspondent of a document.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Storage\FileStorage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Requires a primary correspondent to be assigned to the document.
 */
final class PrimaryCorrespondent {
	public const META = '_ahx_dms_primary_correspondent';

	/**
	 * Shared write-lock provider.
	 *
	 * @var FileStorage
	 */
	private FileStorage $storage;

	/**
	 * Creates the service.
	 *
	 * @param FileStorage $storage Shared write-lock provider.
	 */
	public function __construct( FileStorage $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Reads the stored ID, or zero when none is selected.
	 *
	 * Callers must authorize access to the document before exposing the ID.
	 *
	 * @param int $document_id Document ID.
	 * @return int|\WP_Error
	 */
	public function get( int $document_id ) {
		global $wpdb;
		if ( $document_id < 1 || PostTypes::POST_TYPE !== get_post_type( $document_id ) ) {
			return $this->read_error();
		}
		wp_cache_delete( $document_id, 'post_meta' );
		$wpdb->last_error = '';
		$rows             = get_post_meta( $document_id, self::META, false );
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 1 ) {
			return $this->read_error();
		}
		if ( ! $rows ) {
			return 0;
		}
		$value = $rows[0];
		if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/D', $value ) || (string) (int) $value !== $value ) {
			return $this->read_error();
		}
		return (int) $value;
	}

	/**
	 * Describes a selection without exposing an ID that is no longer assigned.
	 *
	 * @param int $document_id Document ID.
	 * @return array{primary: int, unavailable: bool, revision: string}|\WP_Error
	 */
	public function describe( int $document_id ) {
		$current = $this->get( $document_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$assigned = $this->assigned( $document_id );
		if ( is_wp_error( $assigned ) ) {
			return $assigned;
		}
		$unavailable = $current > 0 && ! in_array( $current, $assigned, true );
		return array(
			'primary'     => $unavailable ? 0 : $current,
			'unavailable' => $unavailable,
			'revision'    => $this->revision( $document_id, $current ),
		);
	}

	/**
	 * Sets an assigned correspondent with optimistic concurrency checking.
	 *
	 * Callers must authorize document access and hold the folder lock while
	 * coordinating this operation with other changes or audit entries.
	 *
	 * @param int    $document_id Document ID.
	 * @param int    $primary     Assigned term ID, or zero to clear.
	 * @param string $expected    Expected revision.
	 * @return true|\WP_Error
	 */
	public function set( int $document_id, int $primary, string $expected ) {
		if ( $primary < 0 || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) {
			return $this->invalid();
		}
		return $this->storage->with_folder_write_lock(
			function () use ( $document_id, $primary, $expected ) {
				$current = $this->get( $document_id );
				if ( is_wp_error( $current ) ) {
					return $current;
				}
				if ( ! hash_equals( $this->revision( $document_id, $current ), $expected ) ) {
					return new \WP_Error( 'ahx_dms_primary_conflict', __( 'The primary correspondent changed. Reload the document before retrying.', 'ahx-wp-dms' ) );
				}
				if ( $primary > 0 ) {
					$assigned = $this->assigned( $document_id );
					if ( is_wp_error( $assigned ) ) {
						return $assigned;
					}
					if ( ! in_array( $primary, $assigned, true ) ) {
						return $this->invalid();
					}
				}
				if ( $current === $primary ) {
					return true;
				}
				if ( 0 === $primary ) {
					delete_post_meta( $document_id, self::META );
				} else {
					update_post_meta( $document_id, self::META, (string) $primary );
				}
				$saved = $this->get( $document_id );
				if ( is_wp_error( $saved ) || $saved !== $primary ) {
					return new \WP_Error( 'ahx_dms_primary_save', __( 'The primary correspondent could not be saved. Reload and check the document before retrying.', 'ahx-wp-dms' ) );
				}
				return true;
			}
		);
	}

	/**
	 * Returns assigned IDs, distinguishing database failures from no terms.
	 *
	 * @param int $document_id Document ID.
	 * @return int[]|\WP_Error
	 */
	private function assigned( int $document_id ) {
		global $wpdb;
		$wpdb->last_error = '';
		$terms            = wp_get_object_terms( $document_id, PostTypes::TAX_CORRESPONDENT, array( 'fields' => 'ids' ) );
		if ( '' !== $wpdb->last_error || is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return $this->read_error();
		}
		return array_map( 'intval', $terms );
	}

	/**
	 * Creates an opaque revision that does not reveal a removed term ID.
	 *
	 * @param int $document_id Document ID.
	 * @param int $primary     Stored term ID.
	 * @return string
	 */
	private function revision( int $document_id, int $primary ): string {
		return hash_hmac( 'sha256', $document_id . ':' . $primary, wp_salt( 'auth' ) );
	}

	/**
	 * Prevents removal of the primary correspondent in participating write paths.
	 *
	 * Accepts the same IDs and names as DocumentRepository::normalize_terms().
	 * The caller must hold the shared folder lock.
	 *
	 * @param int               $document_id Document ID.
	 * @param array<int, mixed> $terms       Proposed assignments.
	 * @return true|\WP_Error
	 */
	public function require_retained( int $document_id, array $terms ) {
		$primary = $this->get( $document_id );
		if ( is_wp_error( $primary ) || 0 === $primary ) {
			return is_wp_error( $primary ) ? $primary : true;
		}
		global $wpdb;
		foreach ( $terms as $term ) {
			if ( is_numeric( $term ) ) {
				if ( absint( $term ) === $primary ) {
					return true;
				}
				continue;
			}
			if ( ! is_string( $term ) ) {
				return $this->invalid();
			}
			$name = sanitize_text_field( $term );
			if ( '' === $name ) {
				continue;
			}
			$wpdb->last_error = '';
			$resolved         = get_term_by( 'name', $name, PostTypes::TAX_CORRESPONDENT );
			if ( '' !== $wpdb->last_error || is_wp_error( $resolved ) ) {
				return $this->read_error();
			}
			if ( $resolved instanceof \WP_Term && (int) $resolved->term_id === $primary ) {
				return true;
			}
		}
		return new \WP_Error( 'ahx_dms_primary_retained', __( 'Change or clear the primary correspondent before removing its assignment.', 'ahx-wp-dms' ) );
	}

	/**
	 * Creates an invalid selection error.
	 *
	 * @return \WP_Error
	 */
	private function invalid(): \WP_Error {
		return new \WP_Error( 'ahx_dms_primary_invalid', __( 'Select a correspondent assigned to this document.', 'ahx-wp-dms' ) );
	}

	/**
	 * Creates a read error.
	 *
	 * @return \WP_Error
	 */
	private function read_error(): \WP_Error {
		return new \WP_Error( 'ahx_dms_primary_read', __( 'The primary correspondent could not be loaded.', 'ahx-wp-dms' ) );
	}
}
