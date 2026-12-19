<?php
/**
 * Computes automatic filing ownership without mutating folder relationships.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reconciles rule-owned logical paths while retaining incomplete rule results.
 */
final class FilingReconciliation {
	/**
	 * Reconciles automatic paths only; manual links are managed separately.
	 *
	 * A consumer must resolve logical paths to actual folders and union all
	 * automatic and manual owners before changing any folder relationship.
	 *
	 * @param array<int, array<string, mixed>> $plans Output of FilingPlan.
	 * @param array<int, array<string, mixed>> $previous Previously applied rule paths.
	 * @param array<int, string>               $exceptions Suppressed path keys for this document.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function calculate( array $plans, array $previous, array $exceptions ) {
		if ( ! array_is_list( $plans ) || ! array_is_list( $previous ) || ! array_is_list( $exceptions ) || count( $plans ) > FilingPlan::MAX_RULES || count( $previous ) > FilingPlan::MAX_RULES * FilingPlan::MAX_PATHS ) {
			return $this->invalid();
		}
		$excluded = array();
		foreach ( $exceptions as $key ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{64}$/D', $key ) || isset( $excluded[ $key ] ) ) {
				return $this->invalid();
			}
			$excluded[ $key ] = true;
		}

		$statuses = array();
		$paths    = array();
		$skipped  = array();
		foreach ( $plans as $plan ) {
			if (
				! is_array( $plan ) ||
				! $this->valid_rule_id( $plan['rule_id'] ?? null ) ||
				isset( $statuses[ $plan['rule_id'] ] ) ||
				! isset( $plan['root'], $plan['status'], $plan['paths'] ) ||
				! is_int( $plan['root'] ) ||
				$plan['root'] < 1 ||
				! in_array( $plan['status'], array( 'ready', 'incomplete' ), true ) ||
				! is_array( $plan['paths'] ) ||
				! array_is_list( $plan['paths'] ) ||
				( 'incomplete' === $plan['status'] && $plan['paths'] ) ||
				( 'ready' === $plan['status'] && ! $plan['paths'] ) ||
				count( $plan['paths'] ) > FilingPlan::MAX_PATHS
			) {
				return $this->invalid();
			}
			$statuses[ $plan['rule_id'] ] = $plan['status'];
			$seen_paths = array();
			foreach ( $plan['paths'] as $segments ) {
				$key = $this->path_key( $plan['root'], $segments );
				if ( is_wp_error( $key ) ) {
					return $key;
				}
				if ( isset( $seen_paths[ $key ] ) ) {
					return $this->invalid();
				}
				$seen_paths[ $key ] = true;
				if ( isset( $excluded[ $key ] ) ) {
					$skipped[ $key ] = true;
					continue;
				}
				if ( ! isset( $paths[ $key ] ) ) {
					$paths[ $key ] = array(
						'key'      => $key,
						'root'     => $plan['root'],
						'segments' => $segments,
						'rules'    => array(),
					);
				}
				$paths[ $key ]['rules'][ $plan['rule_id'] ] = 'ready';
			}
		}

		$seen_previous = array();
		foreach ( $previous as $entry ) {
			if (
				! is_array( $entry ) ||
				! $this->valid_rule_id( $entry['rule_id'] ?? null ) ||
				! isset( $entry['root'], $entry['segments'] ) ||
				! is_int( $entry['root'] )
			) {
				return $this->invalid();
			}
			$key = $this->path_key( $entry['root'], $entry['segments'] );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			if ( isset( $seen_previous[ $entry['rule_id'] ][ $key ] ) ) {
				return $this->invalid();
			}
			$seen_previous[ $entry['rule_id'] ][ $key ] = true;
			if ( count( $seen_previous[ $entry['rule_id'] ] ) > FilingPlan::MAX_PATHS ) {
				return $this->invalid();
			}
			if ( ( $statuses[ $entry['rule_id'] ] ?? null ) !== 'incomplete' ) {
				continue;
			}
			if ( isset( $excluded[ $key ] ) ) {
				$skipped[ $key ] = true;
				continue;
			}
			if ( ! isset( $paths[ $key ] ) ) {
				$paths[ $key ] = array(
					'key'      => $key,
					'root'     => $entry['root'],
					'segments' => $entry['segments'],
					'rules'    => array(),
				);
			}
			$paths[ $key ]['rules'][ $entry['rule_id'] ] = 'stale';
		}

		ksort( $paths );
		ksort( $skipped );
		foreach ( $paths as &$path ) {
			ksort( $path['rules'] );
		}
		unset( $path );
		return array(
			'paths'      => array_values( $paths ),
			'suppressed' => array_keys( $skipped ),
		);
	}

	/**
	 * Identifies a logical path independently of display-label changes.
	 *
	 * @param int   $root Root folder ID.
	 * @param mixed $segments Ordered path segments.
	 * @return string|\WP_Error
	 */
	public function path_key( int $root, $segments ) {
		if ( $root < 1 || ! is_array( $segments ) || ! array_is_list( $segments ) || count( $segments ) > FilingPlan::MAX_LEVELS ) {
			return $this->invalid();
		}
		$keys = array();
		foreach ( $segments as $segment ) {
			if (
				! is_array( $segment ) ||
				! isset( $segment['key'], $segment['label'] ) ||
				! is_string( $segment['key'] ) ||
				'' === $segment['key'] ||
				strlen( $segment['key'] ) > 256 ||
				! preg_match( '/^[a-z0-9_.:\-]+$/D', $segment['key'] ) ||
				! is_string( $segment['label'] ) ||
				'' === trim( $segment['label'] )
			) {
				return $this->invalid();
			}
			$keys[] = $segment['key'];
		}
		return hash( 'sha256', wp_json_encode( array( $root, $keys ) ) );
	}

	/** Checks a stored rule identifier. */
	private function valid_rule_id( $id ): bool {
		return is_string( $id ) && '' !== $id && strlen( $id ) <= 64 && sanitize_key( $id ) === $id;
	}

	private function invalid(): \WP_Error {
		return new \WP_Error( 'ahx_dms_filing_state', __( 'The automatic filing state is invalid. No folder assignments were changed.', 'ahx-wp-dms' ) );
	}
}
