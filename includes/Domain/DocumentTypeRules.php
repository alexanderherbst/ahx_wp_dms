<?php
/**
 * Validation and title generation for document types.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies type rules without modifying the stored document.
 */
final class DocumentTypeRules {
	public const STANDARD_FIELDS = array( 'doc_date', 'reference', 'amount', 'currency', 'due_date', 'notes' );
	public const FIELD_MODES     = array( 'hidden', 'optional', 'required' );

	/**
	 * Initial, site-independent invoice definition.
	 *
	 * @return array<string, mixed>
	 */
	public static function invoice(): array {
		return array(
			'label'          => __( 'Rechnung', 'ahx-wp-dms' ),
			'title_template' => __( 'Rechnung {reference}', 'ahx-wp-dms' ),
			'fields'         => array(
				'doc_date'  => 'optional',
				'reference' => 'required',
				'amount'    => 'optional',
				'currency'  => 'optional',
				'due_date'  => 'optional',
				'notes'     => 'optional',
			),
		);
	}

	/**
	 * Validates and normalizes a type definition.
	 *
	 * Additional fields use the placeholder and rule key "custom.FIELD_KEY".
	 *
	 * @param array<string, mixed>            $definition Type definition.
	 * @param array<int, array<string, mixed>> $custom_fields Field definitions.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function validate_definition( array $definition, array $custom_fields ) {
		if (
			! isset( $definition['label'], $definition['title_template'], $definition['fields'] ) ||
			! is_string( $definition['label'] ) ||
			! is_string( $definition['title_template'] ) ||
			! is_array( $definition['fields'] )
		) {
			return $this->error( 'ahx_dms_type_definition', __( 'Invalid document type definition.', 'ahx-wp-dms' ) );
		}
		$label    = sanitize_text_field( $definition['label'] );
		$template = sanitize_text_field( $definition['title_template'] );
		if ( '' === $label || strlen( $label ) > 190 || strlen( $template ) > 500 ) {
			return $this->error( 'ahx_dms_type_definition', __( 'Enter a valid document type name and title template.', 'ahx-wp-dms' ) );
		}

		$available = array_fill_keys( self::STANDARD_FIELDS, true );
		$custom    = array();
		foreach ( $custom_fields as $field ) {
			if ( isset( $field['field_key'] ) && is_string( $field['field_key'] ) && '' !== $field['field_key'] ) {
				$available[ 'custom.' . $field['field_key'] ] = ! empty( $field['is_active'] );
				$custom[ 'custom.' . $field['field_key'] ]    = $field;
			}
		}
		$rules = array();
		foreach ( $definition['fields'] as $key => $mode ) {
			if ( ! is_string( $key ) || ! array_key_exists( $key, $available ) || ! is_string( $mode ) || ! in_array( $mode, self::FIELD_MODES, true ) ) {
				return $this->error( 'ahx_dms_type_field', __( 'The document type contains an unknown field or invalid field rule.', 'ahx-wp-dms' ) );
			}
			if ( ! $available[ $key ] && 'hidden' !== $mode ) {
				return $this->error( 'ahx_dms_type_field', __( 'Inactive custom fields cannot be enabled in a document type.', 'ahx-wp-dms' ) );
			}
			$rules[ $key ] = $mode;
		}
		foreach ( self::STANDARD_FIELDS as $key ) {
			if ( ! isset( $rules[ $key ] ) ) {
				return $this->error( 'ahx_dms_type_field', __( 'A document type field rule is missing.', 'ahx-wp-dms' ) );
			}
		}

		$remaining = preg_replace_callback(
			'/\{([a-z0-9_.-]+)\}/',
			static function ( array $match ) use ( $rules ): string {
				return isset( $rules[ $match[1] ] ) && 'hidden' !== $rules[ $match[1] ] ? '' : $match[0];
			},
			$template
		);
		if ( null === $remaining || false !== strpos( $remaining, '{' ) || false !== strpos( $remaining, '}' ) ) {
			return $this->error( 'ahx_dms_type_template', __( 'The title template contains an unknown or hidden field.', 'ahx-wp-dms' ) );
		}
		$result = array( 'label' => $label, 'title_template' => $template, 'fields' => $rules );
		if ( array_key_exists( 'filing_rules', $definition ) ) {
			if ( ! is_array( $definition['filing_rules'] ) || ! array_is_list( $definition['filing_rules'] ) || count( $definition['filing_rules'] ) > FilingPlan::MAX_RULES ) {
				return $this->error( 'ahx_dms_filing_rule', __( 'The automatic filing rule is invalid.', 'ahx-wp-dms' ) );
			}
			$result['filing_rules'] = $definition['filing_rules'];
		}
		if ( array_key_exists( 'conditional_required', $definition ) ) {
			$condition = $definition['conditional_required'];
			if (
				! is_array( $condition ) ||
				! isset( $condition['field'], $condition['source'] ) ||
				! is_string( $condition['field'] ) ||
				! is_string( $condition['source'] ) ||
				( array_key_exists( 'value', $condition ) === array_key_exists( 'values', $condition ) ) ||
				$condition['field'] === $condition['source'] ||
				! isset( $custom[ $condition['field'] ], $custom[ $condition['source'] ], $rules[ $condition['field'] ], $rules[ $condition['source'] ] ) ||
				'hidden' === $rules[ $condition['field'] ] ||
				'hidden' === $rules[ $condition['source'] ] ||
				! in_array( $custom[ $condition['source'] ]['field_type'] ?? '', array( 'select', 'payment_status' ), true )
			) {
				return $this->error( 'ahx_dms_type_condition', __( 'Choose two enabled custom fields and an existing selection option for the conditional requirement.', 'ahx-wp-dms' ) );
			}
			$condition_values = array_key_exists( 'values', $condition ) ? $condition['values'] : array( $condition['value'] );
			if ( ! is_array( $condition_values ) || ! array_is_list( $condition_values ) || ! $condition_values ) {
				return $this->error( 'ahx_dms_type_condition', __( 'Choose two enabled custom fields and existing selection options for the conditional requirement.', 'ahx-wp-dms' ) );
			}
			$seen = array();
			foreach ( $condition_values as $option ) {
				if ( ! is_string( $option ) || '' === $option || sanitize_text_field( $option ) !== $option || in_array( $option, $seen, true ) || ! in_array( $option, (array) ( $custom[ $condition['source'] ]['field_options'] ?? array() ), true ) ) {
					return $this->error( 'ahx_dms_type_condition', __( 'Choose two enabled custom fields and existing selection options for the conditional requirement.', 'ahx-wp-dms' ) );
				}
				$seen[] = $option;
			}
			$result['conditional_required'] = array(
				'field'  => $condition['field'],
				'source' => $condition['source'],
			);
			if ( array_key_exists( 'value', $condition ) ) {
				$result['conditional_required']['value'] = $condition['value'];
			} else {
				$result['conditional_required']['values'] = $condition_values;
			}
		}
		return $result;
	}

	/**
	 * Applies rules to a partial update, preserving hidden metadata.
	 *
	 * @param array<string, mixed>            $definition Type definition.
	 * @param array<int, array<string, mixed>> $custom_fields Field definitions.
	 * @param array<string, mixed>            $current Current values.
	 * @param array<string, mixed>            $changes Incoming values.
	 * @return array<string, mixed>|\WP_Error Prepared partial update.
	 */
	public function prepare( array $definition, array $custom_fields, array $current, array $changes ) {
		$definition = $this->validate_definition( $definition, $custom_fields );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}
		if ( isset( $changes['custom_fields'] ) && ! is_array( $changes['custom_fields'] ) ) {
			return $this->error( 'ahx_dms_type_field', __( 'A document field has an invalid value.', 'ahx-wp-dms' ) );
		}
		$custom = array();
		foreach ( $custom_fields as $field ) {
			$custom[ 'custom.' . $field['field_key'] ] = $field;
		}
		$values = array();
		foreach ( $definition['fields'] as $key => $mode ) {
			$is_custom = str_starts_with( $key, 'custom.' );
			$name      = $is_custom ? substr( $key, 7 ) : $key;
			$old       = $is_custom ? ( $current['custom_fields'][ $name ] ?? '' ) : ( $current[ $name ] ?? '' );
			$incoming  = $is_custom ? ( $changes['custom_fields'][ $name ] ?? $old ) : ( $changes[ $name ] ?? $old );
			if ( 'hidden' === $mode ) {
				if ( $is_custom ) {
					unset( $changes['custom_fields'][ $name ] );
				} else {
					unset( $changes[ $name ] );
				}
				continue;
			}
			if ( ! is_string( $incoming ) && ! is_numeric( $incoming ) ) {
				return $this->error( 'ahx_dms_type_field', __( 'A document field has an invalid value.', 'ahx-wp-dms' ) );
			}
			$is_iban = $is_custom && 'iban' === ( $custom[ $key ]['field_type'] ?? '' );
			$value = $is_iban ? Iban::normalize( (string) $incoming ) : ( 'notes' === $key ? sanitize_textarea_field( (string) $incoming ) : sanitize_text_field( (string) $incoming ) );
			if ( 'required' === $mode && '' === trim( $value ) ) {
				return $this->error( 'ahx_dms_type_required', __( 'Complete all required fields for the selected document type.', 'ahx-wp-dms' ) );
			}
			if ( '' !== $value && ! $this->valid_value( $key, $value, $custom, (string) $old ) ) {
				if ( $is_iban ) {
					return $this->error( 'ahx_dms_invalid_iban', __( 'The IBAN has an invalid format or checksum.', 'ahx-wp-dms' ) );
				}
				return $this->error( 'ahx_dms_type_field', __( 'A document field has an invalid value.', 'ahx-wp-dms' ) );
			}
			if ( 'amount' === $key && '' !== $value ) {
				$value = sprintf( '%.2F', (float) str_replace( ',', '.', $value ) );
			} elseif ( 'currency' === $key ) {
				$value = strtoupper( $value );
			}
			$values[ $key ] = $value;
			if ( $is_custom && isset( $changes['custom_fields'][ $name ] ) ) {
				$changes['custom_fields'][ $name ] = $value;
			} elseif ( ! $is_custom && array_key_exists( $name, $changes ) ) {
				$changes[ $name ] = $value;
			}
		}
		if ( isset( $definition['conditional_required'] ) ) {
			$condition = $definition['conditional_required'];
			$condition_values = $condition['values'] ?? array( $condition['value'] );
			if ( in_array( $values[ $condition['source'] ], $condition_values, true ) && '' === trim( $values[ $condition['field'] ] ) ) {
				return $this->error( 'ahx_dms_type_required', __( 'Complete all required fields for the selected document type.', 'ahx-wp-dms' ) );
			}
		}
		if ( '' !== $definition['title_template'] ) {
			$title = preg_replace_callback(
				'/\{([a-z0-9_.-]+)\}/',
				static fn( array $match ): string => $values[ $match[1] ] ?? '',
				$definition['title_template']
			);
			$title = sanitize_text_field( (string) $title );
			if ( '' === trim( $title ) ) {
				return $this->error( 'ahx_dms_type_title', __( 'The title template produced an empty title.', 'ahx-wp-dms' ) );
			}
			$changes['title'] = $title;
		}
		return $changes;
	}

	/**
	 * Validates nonempty type-specific values before title generation.
	 *
	 * @param string                          $key Field key.
	 * @param string                          $value Value.
	 * @param array<string, array<string, mixed>> $custom Custom field definitions.
	 * @param string                          $old Stored value.
	 */
	private function valid_value( string $key, string $value, array $custom, string $old ): bool {
		$type = $custom[ $key ]['field_type'] ?? '';
		if ( in_array( $key, array( 'doc_date', 'due_date' ), true ) || 'date' === $type ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
			return false !== $date && $date->format( 'Y-m-d' ) === $value;
		}
		if ( 'amount' === $key ) {
			return 1 === preg_match( '/^-?[0-9]+(?:[.,][0-9]+)?$/D', $value ) && is_finite( (float) str_replace( ',', '.', $value ) );
		}
		if ( 'currency' === $key ) {
			return 1 === preg_match( '/^[a-zA-Z]{3}$/D', $value );
		}
		if ( 'number' === $type ) {
			return is_numeric( $value ) && is_finite( (float) $value );
		}
		if ( 'iban' === $type ) {
			return Iban::is_valid( $value );
		}
		if ( 'payment_status' === $type ) {
			return in_array( $value, (array) ( $custom[ $key ]['field_options'] ?? array() ), true );
		}
		if ( 'select' === $type ) {
			return $value === $old || in_array( $value, (array) ( $custom[ $key ]['field_options'] ?? array() ), true );
		}
		return true;
	}

	/** Constructs a validation error. */
	private function error( string $code, string $message ): \WP_Error {
		return new \WP_Error( $code, $message );
	}
}
