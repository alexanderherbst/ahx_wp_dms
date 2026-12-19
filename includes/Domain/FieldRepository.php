<?php
/**
 * Repository for custom field definitions.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Access to the ahx_dms_fields table.
 */
final class FieldRepository {

	public const TYPES = array( 'text', 'number', 'date', 'select', 'iban', 'payment_status' );

	/**
	 * Returns all field definitions.
	 *
	 * @param bool $active_only Only active fields.
	 * @return array<int, array<string, mixed>>
	 */
	public function all( bool $active_only = true ): array {
		global $wpdb;
		$table = Schema::table( 'fields' );
		if ( $active_only ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name; no user input.
			$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE is_active = 1 ORDER BY sort_order ASC, id ASC", ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name; no user input.
			$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY sort_order ASC, id ASC", ARRAY_A );
		}
		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Returns one field definition by id.
	 *
	 * @param int $id Field id.
	 * @return array<string, mixed>|null
	 */
	public function get( int $id ): ?array {
		global $wpdb;
		$table = Schema::table( 'fields' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table name, value prepared.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/**
	 * Creates a field definition.
	 *
	 * @param array<string, mixed> $data Field data.
	 * @return int|\WP_Error New field id.
	 */
	public function create( array $data ) {
		global $wpdb;
		$clean = $this->sanitize( $data );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->insert().
		$result = $wpdb->insert( Schema::table( 'fields' ), $clean );
		if ( false === $result ) {
			return new \WP_Error( 'ahx_dms_field_exists', __( 'A field with this key already exists.', 'ahx-wp-dms' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates a field definition.
	 *
	 * @param int                  $id   Field id.
	 * @param array<string, mixed> $data Field data.
	 * @return true|\WP_Error
	 */
	public function update( int $id, array $data ) {
		global $wpdb;
		$clean = $this->sanitize( $data, $id );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		unset( $clean['field_key'] ); // The key is immutable to keep stored meta consistent.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->update().
		if ( false === $wpdb->update( Schema::table( 'fields' ), $clean, array( 'id' => $id ) ) ) {
			return new \WP_Error( 'ahx_dms_field_save', __( 'The custom field could not be saved.', 'ahx-wp-dms' ) );
		}
		return true;
	}

	/**
	 * Returns the normalized definition that an update would save.
	 *
	 * @param int                  $id Field id.
	 * @param array<string, mixed> $data Field data.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function preview_update( int $id, array $data ) {
		global $wpdb;
		$current = $this->get( $id );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_fields_read', __( 'Custom fields could not be loaded.', 'ahx-wp-dms' ) );
		}
		if ( null === $current ) {
			return new \WP_Error( 'ahx_dms_field_not_found', __( 'Custom field not found.', 'ahx-wp-dms' ) );
		}
		$clean = $this->sanitize( $data, $id );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		$clean['field_key'] = $current['field_key'];
		$clean['id'] = $id;
		return $this->hydrate( $clean );
	}

	/**
	 * Deletes a field definition (stored document values remain as meta).
	 *
	 * @param int $id Field id.
	 */
	public function delete( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table, values prepared by $wpdb->delete().
		return false !== $wpdb->delete( Schema::table( 'fields' ), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Sanitizes field input.
	 *
	 * @param array<string, mixed> $data Raw data.
	 * @param int                  $id   Field id for updates.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function sanitize( array $data, int $id = 0 ) {
		$key   = sanitize_key( (string) ( $data['field_key'] ?? '' ) );
		$label = sanitize_text_field( (string) ( $data['label'] ?? '' ) );
		$type  = in_array( $data['field_type'] ?? '', self::TYPES, true ) ? (string) $data['field_type'] : 'text';
		if ( 0 === $id && ( '' === $key || strlen( $key ) > 64 ) ) {
			return new \WP_Error( 'ahx_dms_field_key', __( 'Please provide a valid field key (lowercase letters, numbers, underscores).', 'ahx-wp-dms' ) );
		}
		if ( '' === $label ) {
			return new \WP_Error( 'ahx_dms_field_label', __( 'Please provide a field label.', 'ahx-wp-dms' ) );
		}
		$options = array();
		if ( 'select' === $type ) {
			$raw_options = $data['field_options'] ?? array();
			if ( is_string( $raw_options ) ) {
				$raw_options = preg_split( '/\r\n|\r|\n/', $raw_options );
			}
			foreach ( (array) $raw_options as $option ) {
				$option = sanitize_text_field( (string) $option );
				if ( '' !== $option ) {
					$options[] = $option;
				}
			}
		}
		return array(
			'field_key'     => $key,
			'label'         => $label,
			'field_type'    => $type,
			'field_options' => wp_json_encode( $options ),
			'sort_order'    => absint( $data['sort_order'] ?? 0 ),
			'is_active'     => empty( $data['is_active'] ) ? 0 : 1,
		);
	}

	/**
	 * Decodes JSON columns of a row.
	 *
	 * @param array<string, mixed> $row Raw row.
	 * @return array<string, mixed>
	 */
	private function hydrate( array $row ): array {
		$decoded              = json_decode( (string) ( $row['field_options'] ?? '' ), true );
		$row['field_options'] = is_array( $decoded ) ? $decoded : array();
		if ( 'payment_status' === $row['field_type'] ) {
			$row['field_option_labels'] = array(
				'open'    => __( 'Open', 'ahx-wp-dms' ),
				'partial' => __( 'Partially paid', 'ahx-wp-dms' ),
				'paid'    => __( 'Paid', 'ahx-wp-dms' ),
			);
			$row['field_options'] = array_keys( $row['field_option_labels'] );
		}
		$row['id']            = (int) $row['id'];
		$row['sort_order']    = (int) $row['sort_order'];
		$row['is_active']     = (bool) $row['is_active'];
		return $row;
	}
}
