<?php
/**
 * Computes folder relationship changes after resolving logical paths.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preserves manual and unknown relationships during automatic reconciliation.
 */
final class FilingFolderChanges {
	/**
	 * Computes changes without modifying relationships or their provenance.
	 *
	 * Every list must contain distinct positive folder IDs. Automatic ownership
	 * must be aggregated across all rules after resolving actual folder IDs.
	 * Existing relationships without recorded automatic ownership are treated
	 * conservatively as manual. The caller must durably record the returned
	 * manual owners before recording new automatic ownership or changing links.
	 *
	 * @param array<int, int> $current Existing relationships.
	 * @param array<int, int> $previous_automatic Previously recorded automatic owners.
	 * @param array<int, int> $desired_automatic Desired automatic owners.
	 * @param array<int, int> $manual Explicitly recorded manual owners.
	 * @return array<string, array<int, int>>|\WP_Error
	 */
	public function calculate( array $current, array $previous_automatic, array $desired_automatic, array $manual ) {
		foreach ( array( $current, $previous_automatic, $desired_automatic, $manual ) as $ids ) {
			if ( ! $this->valid_ids( $ids ) ) {
				return new \WP_Error( 'ahx_dms_filing_state', __( 'The automatic filing state is invalid. No folder assignments were changed.', 'ahx-wp-dms' ) );
			}
		}

		$current_set  = array_fill_keys( $current, true );
		$previous_set = array_fill_keys( $previous_automatic, true );
		$manual_set   = array_fill_keys( $manual, true ) + array_diff_key( $current_set, $previous_set );
		$wanted_set   = array_fill_keys( $desired_automatic, true ) + $manual_set;
		$add          = array_keys( array_diff_key( $wanted_set, $current_set ) );
		$remove       = array_keys( array_diff_key( array_intersect_key( $current_set, $previous_set ), $wanted_set ) );
		$manual_ids   = array_keys( $manual_set );
		sort( $add, SORT_NUMERIC );
		sort( $remove, SORT_NUMERIC );
		sort( $manual_ids, SORT_NUMERIC );

		return array(
			'add'    => $add,
			'remove' => $remove,
			'manual' => $manual_ids,
		);
	}

	/** Checks a list of distinct folder IDs. */
	private function valid_ids( array $ids ): bool {
		if ( ! array_is_list( $ids ) ) {
			return false;
		}
		$seen = array();
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id < 1 || isset( $seen[ $id ] ) ) {
				return false;
			}
			$seen[ $id ] = true;
		}
		return true;
	}
}
