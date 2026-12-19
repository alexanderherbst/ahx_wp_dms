<?php
/**
 * Validates filing rules and calculates paths without changing folders.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Produces a separate, bounded plan for each filing rule.
 */
final class FilingPlan {
	public const MAX_RULES  = 16;
	public const MAX_LEVELS = 8;
	public const MAX_PATHS  = 64;

	/**
	 * Calculates paths from already loaded document data.
	 *
	 * Path segments contain stable keys and display labels. An incomplete rule has
	 * no proposed paths; a caller must not interpret that as permission to remove
	 * previously assigned paths.
	 *
	 * @param array<int, array<string, mixed>> $rules Filing rules.
	 * @param array<string, mixed>             $document Document metadata.
	 * @param array<int, array<string, mixed>> $fields Custom field definitions.
	 * @param array<string, string>             $type_labels Document type labels by key.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public function calculate( array $rules, array $document, array $fields, array $type_labels ) {
		if ( ! array_is_list( $rules ) || count( $rules ) > self::MAX_RULES || ! array_is_list( $fields ) ) {
			return $this->invalid_rule();
		}
		$custom = array();
		foreach ( $fields as $field ) {
			if (
				! is_array( $field ) ||
				! isset( $field['field_key'] ) ||
				! is_string( $field['field_key'] ) ||
				'' === $field['field_key'] ||
				strlen( $field['field_key'] ) > 64 ||
				sanitize_key( $field['field_key'] ) !== $field['field_key'] ||
				isset( $custom[ $field['field_key'] ] )
			) {
				return $this->invalid_rule();
			}
			$custom[ $field['field_key'] ] = $field;
		}
		$plans = array();
		$ids   = array();
		foreach ( $rules as $rule ) {
			if (
				! is_array( $rule ) ||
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
				count( $rule['levels'] ) > self::MAX_LEVELS
			) {
				return $this->invalid_rule();
			}
			$ids[ $rule['id'] ] = true;
			$paths              = array( array() );
			$missing            = array();
			foreach ( $rule['levels'] as $level ) {
				$resolved = $this->resolve_level( $level, $document, $custom, $type_labels );
				if ( is_wp_error( $resolved ) ) {
					return $resolved;
				}
				if ( isset( $resolved['missing'] ) ) {
					$missing[] = $resolved['missing'];
					continue;
				}
				$choices = $resolved['choices'];
				if ( count( $paths ) * count( $choices ) > self::MAX_PATHS ) {
					return new \WP_Error( 'ahx_dms_filing_too_many_paths', __( 'The filing rule produces too many paths. Narrow the rule or its document assignments.', 'ahx-wp-dms' ) );
				}
				$next = array();
				foreach ( $paths as $path ) {
					foreach ( $choices as $choice ) {
						$next[] = array_merge( $path, array( $choice ) );
					}
				}
				$paths = $next;
			}
			$plans[] = array(
				'rule_id' => $rule['id'],
				'root'    => $rule['root'],
				'status'  => $missing ? 'incomplete' : 'ready',
				'missing' => array_values( array_unique( $missing ) ),
				'paths'   => $missing ? array() : $paths,
			);
		}
		return $plans;
	}

	/**
	 * Resolves one level to stable segment keys and labels.
	 *
	 * @param mixed                           $level Rule level.
	 * @param array<string, mixed>            $document Document metadata.
	 * @param array<string, array<string, mixed>> $custom Custom field definitions.
	 * @param array<string, string>           $type_labels Type labels.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function resolve_level( $level, array $document, array $custom, array $type_labels ) {
		if ( ! is_array( $level ) || ! isset( $level['type'] ) || ! is_string( $level['type'] ) ) {
			return $this->invalid_rule();
		}
		$type = $level['type'];
		if ( 'fixed' === $type ) {
			$value = $level['value'] ?? null;
			if ( ! is_string( $value ) || '' === trim( $value ) || strlen( $value ) > 190 || sanitize_text_field( $value ) !== $value ) {
				return $this->invalid_rule();
			}
			return $this->single( 'fixed:' . hash( 'sha256', $value ), $value );
		}
		if ( in_array( $type, array( 'year', 'month' ), true ) ) {
			$source = $level['source'] ?? null;
			if ( ! is_string( $source ) || ! $this->valid_source( $source, $custom, array( 'date' ), array( 'doc_date', 'due_date', 'retention_until' ) ) ) {
				return $this->invalid_rule();
			}
			$value = $this->source_value( $source, $document );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			if ( '' === $value ) {
				return array( 'missing' => $source );
			}
			if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $date ) || ! checkdate( (int) $date[2], (int) $date[3], (int) $date[1] ) ) {
				return $this->invalid_document();
			}
			$label = 'year' === $type ? $date[1] : $date[2];
			return $this->single( $type . ':' . $source . ':' . $label, $label );
		}
		if ( 'choice' === $type ) {
			$source = $level['source'] ?? null;
			if ( ! is_string( $source ) || ! $this->valid_source( $source, $custom, array( 'select', 'payment_status' ), array() ) ) {
				return $this->invalid_rule();
			}
			$field = $custom[ substr( $source, 7 ) ];
			if ( ! isset( $field['field_options'] ) || ! is_array( $field['field_options'] ) || ! array_is_list( $field['field_options'] ) || ! $field['field_options'] || count( array_filter( $field['field_options'], 'is_string' ) ) !== count( $field['field_options'] ) ) {
				return $this->invalid_rule();
			}
			$value = $this->source_value( $source, $document );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			if ( '' === $value ) {
				return array( 'missing' => $source );
			}
			if ( ! in_array( $value, $field['field_options'], true ) ) {
				return $this->invalid_document();
			}
			$labels = $field['field_option_labels'] ?? array();
			if ( ! is_array( $labels ) || ( array_key_exists( $value, $labels ) && ( ! is_string( $labels[ $value ] ) || '' === trim( $labels[ $value ] ) ) ) ) {
				return $this->invalid_rule();
			}
			return $this->single( 'choice:' . $source . ':' . hash( 'sha256', $value ), $labels[ $value ] ?? $value );
		}
		if ( 'document_type' === $type ) {
			$key = array_key_exists( 'document_type', $document ) ? $document['document_type'] : '';
			if ( ! is_string( $key ) ) {
				return $this->invalid_document();
			}
			if ( '' === $key ) {
				return array( 'missing' => 'document_type' );
			}
			if ( sanitize_key( $key ) !== $key || ! isset( $type_labels[ $key ] ) || ! is_string( $type_labels[ $key ] ) || '' === trim( $type_labels[ $key ] ) ) {
				return $this->invalid_document();
			}
			return $this->single( 'document_type:' . $key, $type_labels[ $key ] );
		}
		if ( in_array( $type, array( 'correspondent', 'category', 'tag' ), true ) ) {
			$names = array( 'correspondent' => 'correspondents', 'category' => 'categories', 'tag' => 'tags' );
			$mode  = $level['mode'] ?? 'all';
			if ( ( 'correspondent' !== $type && 'all' !== $mode ) || ! in_array( $mode, array( 'all', 'primary' ), true ) ) {
				return $this->invalid_rule();
			}
			$terms = array_key_exists( $names[ $type ], $document ) ? $document[ $names[ $type ] ] : array();
			if ( ! is_array( $terms ) || ! array_is_list( $terms ) ) {
				return $this->invalid_document();
			}
			$choices = array();
			foreach ( $terms as $term ) {
				if ( ! is_array( $term ) || ! isset( $term['id'], $term['name'] ) || ! is_int( $term['id'] ) || $term['id'] < 1 || ! is_string( $term['name'] ) || '' === trim( $term['name'] ) || isset( $choices[ $term['id'] ] ) ) {
					return $this->invalid_document();
				}
				$choices[ $term['id'] ] = array( 'key' => $type . ':' . $term['id'], 'label' => $term['name'] );
			}
			if ( 'primary' === $mode ) {
				$primary = array_key_exists( 'primary_correspondent', $document ) ? $document['primary_correspondent'] : 0;
				if ( ! is_int( $primary ) || $primary < 0 ) {
					return $this->invalid_document();
				}
				if ( ! isset( $choices[ $primary ] ) ) {
					return array( 'missing' => 'primary_correspondent' );
				}
				$choices = array( $primary => $choices[ $primary ] );
			}
			if ( ! $choices ) {
				return array( 'missing' => $names[ $type ] );
			}
			ksort( $choices, SORT_NUMERIC );
			return array( 'choices' => array_values( $choices ) );
		}
		return $this->invalid_rule();
	}

	/** Checks whether a level refers to an active field of an appropriate type. */
	private function valid_source( string $source, array $custom, array $types, array $standard ): bool {
		if ( in_array( $source, $standard, true ) ) {
			return true;
		}
		if ( ! str_starts_with( $source, 'custom.' ) ) {
			return false;
		}
		$key = substr( $source, 7 );
		return isset( $custom[ $key ] ) && ! empty( $custom[ $key ]['is_active'] ) && in_array( $custom[ $key ]['field_type'] ?? '', $types, true );
	}

	/** Returns a document value without silently accepting malformed metadata. */
	private function source_value( string $source, array $document ) {
		if ( str_starts_with( $source, 'custom.' ) ) {
			if ( array_key_exists( 'custom_fields', $document ) && ! is_array( $document['custom_fields'] ) ) {
				return $this->invalid_document();
			}
			$key = substr( $source, 7 );
			$value = isset( $document['custom_fields'] ) && array_key_exists( $key, $document['custom_fields'] ) ? $document['custom_fields'][ $key ] : '';
		} else {
			$value = array_key_exists( $source, $document ) ? $document[ $source ] : '';
		}
		return is_string( $value ) ? $value : $this->invalid_document();
	}

	/** Wraps a single path segment. */
	private function single( string $key, string $label ): array {
		return array( 'choices' => array( array( 'key' => $key, 'label' => $label ) ) );
	}

	private function invalid_rule(): \WP_Error {
		return new \WP_Error( 'ahx_dms_filing_rule', __( 'The automatic filing rule is invalid.', 'ahx-wp-dms' ) );
	}

	private function invalid_document(): \WP_Error {
		return new \WP_Error( 'ahx_dms_filing_metadata', __( 'The document data for automatic filing is invalid. Check the document and its field definitions.', 'ahx-wp-dms' ) );
	}
}
