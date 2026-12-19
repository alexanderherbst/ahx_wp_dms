<?php
/**
 * Validates persisted automatic filing rules.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks rule structure and sources without requiring document values.
 */
final class FilingRuleValidator {
	/**
	 * Validates a complete, ordered rule list.
	 *
	 * @param array<int, mixed>               $rules Rules to validate.
	 * @param array<int, array<string,mixed>> $fields Custom field definitions.
	 * @return array<int, array<string,mixed>>|\WP_Error
	 */
	public function validate( array $rules, array $fields ) {
		if ( ! array_is_list( $rules ) || count( $rules ) > FilingPlan::MAX_RULES ) {
			return $this->invalid();
		}
		$ids = array();
		foreach ( $rules as $rule ) {
			if (
				! is_array( $rule ) ||
				array_diff( array_keys( $rule ), array( 'id', 'root', 'levels' ) ) ||
				3 !== count( $rule ) ||
				! isset( $rule['id'], $rule['root'], $rule['levels'] ) ||
				! is_string( $rule['id'] ) ||
				'' === $rule['id'] ||
				strlen( $rule['id'] ) > 64 ||
				sanitize_key( $rule['id'] ) !== $rule['id'] ||
				isset( $ids[ $rule['id'] ] ) ||
				! is_int( $rule['root'] ) ||
				$rule['root'] < 1 ||
				! is_array( $rule['levels'] ) ||
				! array_is_list( $rule['levels'] ) ||
				count( $rule['levels'] ) > FilingPlan::MAX_LEVELS
			) {
				return $this->invalid();
			}
			$ids[ $rule['id'] ] = true;
			foreach ( $rule['levels'] as $level ) {
				if ( ! $this->valid_level_shape( $level ) ) {
					return $this->invalid();
				}
			}
			$plan = ( new FilingPlan() )->calculate( array( $rule ), array(), $fields, array() );
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
		}
		return $rules;
	}

	/**
	 * Checks allowed keys for each level type.
	 *
	 * @param mixed $level Rule level.
	 */
	private function valid_level_shape( $level ): bool {
		if ( ! is_array( $level ) || ! isset( $level['type'] ) || ! is_string( $level['type'] ) ) {
			return false;
		}
		switch ( $level['type'] ) {
			case 'fixed':
				return 2 === count( $level ) && array_diff( array_keys( $level ), array( 'type', 'value' ) ) === array() && isset( $level['value'] ) && is_string( $level['value'] );
			case 'year':
			case 'month':
			case 'choice':
				return 2 === count( $level ) && array_diff( array_keys( $level ), array( 'type', 'source' ) ) === array() && isset( $level['source'] ) && is_string( $level['source'] );
			case 'document_type':
				return 1 === count( $level );
			case 'correspondent':
				return array_diff( array_keys( $level ), array( 'type', 'mode' ) ) === array() &&
					( ! isset( $level['mode'] ) || in_array( $level['mode'], array( 'all', 'primary' ), true ) );
			case 'category':
			case 'tag':
				return array_diff( array_keys( $level ), array( 'type', 'mode' ) ) === array() &&
					( ! isset( $level['mode'] ) || 'all' === $level['mode'] );
		}
		return false;
	}

	/**
	 * Creates an invalid-rule error.
	 *
	 * @return \WP_Error
	 */
	private function invalid(): \WP_Error {
		return new \WP_Error( 'ahx_dms_filing_rule', __( 'The automatic filing rule is invalid.', 'ahx-wp-dms' ) );
	}
}
