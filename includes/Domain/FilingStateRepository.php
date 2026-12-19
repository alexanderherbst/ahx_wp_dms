<?php
/**
 * Stores document-specific automatic filing provenance.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Storage\FileStorage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores one validated state per document under the shared folder lock.
 *
 * This repository does not change folder terms or make those changes
 * transactional. Callers must separately handle partial operations.
 */
final class FilingStateRepository {
	public const META = '_ahx_dms_filing_state';
	private const VERSION = 1;

	private FileStorage $storage;

	public function __construct( FileStorage $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Loads the state and a revision that also distinguishes an absent state.
	 *
	 * This method does not authorize the caller. Document access must be checked
	 * before returning the state or its labels to a user.
	 *
	 * @return array{state: array<string, mixed>, revision: string}|\WP_Error
	 */
	public function read( int $document_id ) {
		global $wpdb;
		if ( $document_id < 1 || PostTypes::POST_TYPE !== get_post_type( $document_id ) ) {
			return $this->read_error();
		}
		wp_cache_delete( $document_id, 'post_meta' );
		$wpdb->last_error = '';
		$rows = get_post_meta( $document_id, self::META, false );
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 1 ) {
			return $this->read_error();
		}
		$state = $rows ? $rows[0] : self::empty_state();
		if ( ! is_array( $state ) || is_wp_error( $this->validate( $state ) ) ) {
			return $this->read_error();
		}
		return array(
			'state'    => $state,
			'revision' => hash( 'sha256', serialize( $rows ) ),
		);
	}

	/**
	 * Saves a state if the last-read revision still matches.
	 *
	 * @param int                  $document_id Document ID.
	 * @param array<string, mixed> $state Complete state.
	 * @param string               $expected Expected revision.
	 * @return true|\WP_Error
	 */
	public function save( int $document_id, array $state, string $expected ) {
		$valid = $this->validate( $state );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) {
			return $this->conflict();
		}
		return $this->storage->with_folder_write_lock(
			function () use ( $document_id, $state, $expected ) {
				$current = $this->read( $document_id );
				if ( is_wp_error( $current ) ) {
					return $current;
				}
				if ( ! hash_equals( $current['revision'], $expected ) ) {
					return $this->conflict();
				}
				if ( $state === $current['state'] ) {
					return true;
				}
				update_post_meta( $document_id, self::META, wp_slash( $state ) );
				$saved = $this->read( $document_id );
				if ( is_wp_error( $saved ) || $saved['state'] !== $state ) {
					return new \WP_Error( 'ahx_dms_filing_save', __( 'The automatic filing state could not be saved. Check the document before retrying.', 'ahx-wp-dms' ) );
				}
				return true;
			}
		);
	}

	/**
	 * Returns the initial state for a document without recorded provenance.
	 *
	 * Existing relationships are not recorded here: callers must classify
	 * unknown relationships as manual before recording automatic ownership.
	 *
	 * @return array<string, mixed>
	 */
	public static function empty_state(): array {
		return array(
			'version'    => self::VERSION,
			'manual'     => array(),
			'automatic'  => array(),
			'exceptions' => array(),
		);
	}

	/**
	 * Checks complete state without looking up or modifying folder terms.
	 *
	 * @param array<string, mixed> $state State to validate.
	 * @return true|\WP_Error
	 */
	private function validate( array $state ) {
		if (
			! $this->has_keys( $state, array( 'version', 'manual', 'automatic', 'exceptions' ) ) ||
			self::VERSION !== $state['version'] ||
			! is_array( $state['manual'] ) ||
			! is_array( $state['automatic'] ) ||
			! is_array( $state['exceptions'] ) ||
			! array_is_list( $state['exceptions'] )
		) {
			return $this->invalid();
		}
		$manual = ( new FilingFolderChanges() )->calculate( array(), array(), array(), $state['manual'] );
		if ( is_wp_error( $manual ) ) {
			return $this->invalid();
		}
		foreach ( $state['automatic'] as $entry ) {
			if (
				! is_array( $entry ) ||
				! $this->has_keys( $entry, array( 'rule_id', 'root', 'segments', 'folder_id', 'status' ) ) ||
				! is_int( $entry['folder_id'] ) ||
				$entry['folder_id'] < 1 ||
				! in_array( $entry['status'], array( 'ready', 'stale' ), true ) ||
				! $this->valid_segments( $entry['segments'] )
			) {
				return $this->invalid();
			}
		}
		$reconciliation = new FilingReconciliation();
		$checked = $reconciliation->calculate( array(), $state['automatic'], array() );
		if ( is_wp_error( $checked ) ) {
			return $this->invalid();
		}
		$seen = array();
		foreach ( $state['exceptions'] as $exception ) {
			if (
				! is_array( $exception ) ||
				! $this->has_keys( $exception, array( 'root', 'segments' ) ) ||
				! is_int( $exception['root'] ) ||
				! $this->valid_segments( $exception['segments'] )
			) {
				return $this->invalid();
			}
			$key = $reconciliation->path_key( $exception['root'], $exception['segments'] );
			if ( is_wp_error( $key ) || isset( $seen[ $key ] ) ) {
				return $this->invalid();
			}
			$seen[ $key ] = true;
		}
		return true;
	}

	/** Checks the stored segment shape before path validation. */
	private function valid_segments( $segments ): bool {
		if ( ! is_array( $segments ) || ! array_is_list( $segments ) ) {
			return false;
		}
		foreach ( $segments as $segment ) {
			if ( ! is_array( $segment ) || ! $this->has_keys( $segment, array( 'key', 'label' ) ) ) {
				return false;
			}
		}
		return true;
	}

	/** Rejects unexpected keys so incompatible future state cannot be lost. */
	private function has_keys( array $value, array $keys ): bool {
		$actual = array_keys( $value );
		sort( $actual );
		sort( $keys );
		return $actual === $keys;
	}

	private function invalid(): \WP_Error {
		return new \WP_Error( 'ahx_dms_filing_state', __( 'The automatic filing state is invalid. No folder assignments were changed.', 'ahx-wp-dms' ) );
	}

	private function read_error(): \WP_Error {
		return new \WP_Error( 'ahx_dms_filing_read', __( 'The automatic filing state could not be loaded. No folder assignments were changed.', 'ahx-wp-dms' ) );
	}

	private function conflict(): \WP_Error {
		return new \WP_Error( 'ahx_dms_filing_conflict', __( 'The automatic filing state changed. Reload the document before retrying.', 'ahx-wp-dms' ) );
	}
}
