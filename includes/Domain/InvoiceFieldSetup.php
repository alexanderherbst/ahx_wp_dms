<?php
/**
 * Explicit, conflict-checked setup of invoice custom fields.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class InvoiceFieldSetup {
	private const STATUS = 'ahx_invoice_payment_status';
	private const DATE   = 'ahx_invoice_settlement_date';
	private const IBAN   = 'ahx_invoice_iban';
	private const BANK   = 'ahx_invoice_payee_bank';

	private Plugin $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Checks whether the complete preset and its condition are present.
	 *
	 * @param array<string, array<string, mixed>> $types Document types.
	 * @param array<int, array<string, mixed>>    $fields Custom fields.
	 */
	public static function is_configured( array $types, array $fields ): bool {
		$invoice = $types['invoice'] ?? array();
		$condition = $invoice['conditional_required'] ?? null;
		if ( ! is_array( $condition ) || ( $condition['field'] ?? '' ) !== 'custom.' . self::DATE || ( $condition['source'] ?? '' ) !== 'custom.' . self::STATUS || is_wp_error( ( new DocumentTypeRules() )->validate_definition( $invoice, $fields ) ) ) {
			return false;
		}
		$by_key = array_column( $fields, null, 'field_key' );
		foreach ( array( self::STATUS => 'payment_status', self::DATE => 'date', self::IBAN => 'iban', self::BANK => 'text' ) as $key => $type ) {
			if ( empty( $by_key[ $key ]['is_active'] ) || $type !== ( $by_key[ $key ]['field_type'] ?? '' ) || ! isset( $invoice['fields'][ 'custom.' . $key ] ) ) {
				return false;
			}
		}
		if ( 'hidden' === $invoice['fields'][ 'custom.' . self::STATUS ] || 'hidden' === $invoice['fields'][ 'custom.' . self::DATE ] ) {
			return false;
		}
		return true;
	}

	/**
	 * Adds fields without adopting existing keys or overwriting type settings.
	 *
	 * @return true|\WP_Error
	 */
	public function setup( string $expected ) {
		return $this->plugin->storage()->with_folder_write_lock(
			function () use ( $expected ) {
				global $wpdb;
				wp_cache_delete( DocumentTypes::OPTION, 'options' );
				wp_cache_delete( 'notoptions', 'options' );
				$types = $this->plugin->document_types()->all();
				if ( is_wp_error( $types ) ) {
					return $types;
				}
				if ( '' !== $wpdb->last_error ) {
					return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
				}
				if ( ! isset( $types['invoice'] ) || ! hash_equals( $this->plugin->document_types()->revision( $types['invoice'] ), $expected ) ) {
					return new \WP_Error( 'ahx_dms_type_conflict', __( 'This document type changed. Reload the page before saving.', 'ahx-wp-dms' ) );
				}
				$invoice = $types['invoice'];
				if ( array_key_exists( 'conditional_required', $invoice ) ) {
					return new \WP_Error( 'ahx_dms_invoice_condition', __( 'The invoice type already has a conditional rule. Adjust it before setting up invoice fields.', 'ahx-wp-dms' ) );
				}
				$definitions = array(
					self::STATUS => array( 'label' => __( 'Payment status', 'ahx-wp-dms' ), 'field_type' => 'payment_status' ),
					self::DATE   => array( 'label' => __( 'Settlement date', 'ahx-wp-dms' ), 'field_type' => 'date' ),
					self::IBAN   => array( 'label' => __( 'Payee IBAN', 'ahx-wp-dms' ), 'field_type' => 'iban' ),
					self::BANK   => array( 'label' => __( 'Payee bank', 'ahx-wp-dms' ), 'field_type' => 'text' ),
				);
				$keys = array_keys( $definitions );
				foreach ( $types as $type ) {
					if ( ! isset( $type['fields'] ) || ! is_array( $type['fields'] ) ) {
						return new \WP_Error( 'ahx_dms_types_read', __( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ) );
					}
					foreach ( $keys as $key ) {
						if ( array_key_exists( 'custom.' . $key, $type['fields'] ) ) {
							return $this->conflict();
						}
					}
				}
				$fields = $this->plugin->fields()->all( false );
				if ( '' !== $wpdb->last_error ) {
					return new \WP_Error( 'ahx_dms_fields_read', __( 'Custom fields could not be loaded.', 'ahx-wp-dms' ) );
				}
				foreach ( $fields as $field ) {
					if ( in_array( $field['field_key'], $keys, true ) ) {
						return $this->conflict();
					}
				}
				$normalized = ( new DocumentTypeRules() )->validate_definition( $invoice, $fields );
				if ( is_wp_error( $normalized ) || $normalized != $invoice ) { // phpcs:ignore WordPress.PHP.StrictComparisons.LooseComparison -- Ignore array key order while preserving all values.
					return new \WP_Error( 'ahx_dms_invoice_definition', __( 'The existing invoice definition cannot be preserved safely. Review it before setting up invoice fields.', 'ahx-wp-dms' ) );
				}
				$meta_keys = array_map( static fn( string $key ): string => DocumentRepository::META_CF_PREFIX . $key, $keys );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core table name and prepared values.
				$existing_meta = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s, %s, %s) LIMIT 1", ...$meta_keys ) );
				if ( '' !== $wpdb->last_error ) {
					return new \WP_Error( 'ahx_dms_fields_read', __( 'Custom fields could not be loaded.', 'ahx-wp-dms' ) );
				}
				if ( null !== $existing_meta ) {
					return $this->conflict();
				}
				$created = array();
				foreach ( $definitions as $key => $definition ) {
					$id = $this->plugin->fields()->create( array_merge( $definition, array( 'field_key' => $key, 'is_active' => true ) ) );
					if ( is_wp_error( $id ) ) {
						return $this->cleanup( $created );
					}
					$created[] = $id;
					$invoice['fields'][ 'custom.' . $key ] = 'optional';
				}
				$invoice['conditional_required'] = array(
					'field'  => 'custom.' . self::DATE,
					'source' => 'custom.' . self::STATUS,
					'values' => array( 'partial', 'paid' ),
				);
				$result = $this->plugin->document_types()->save( 'invoice', $invoice, $expected );
				if ( is_wp_error( $result ) ) {
					wp_cache_delete( DocumentTypes::OPTION, 'options' );
					wp_cache_delete( 'notoptions', 'options' );
					$after = $this->plugin->document_types()->all();
					if ( '' !== $wpdb->last_error || is_wp_error( $after ) || ! isset( $after['invoice'] ) || ! hash_equals( $expected, $this->plugin->document_types()->revision( $after['invoice'] ) ) ) {
						return new \WP_Error( 'ahx_dms_invoice_setup_uncertain', __( 'Invoice field setup could not be confirmed. Check the document type and custom fields before retrying.', 'ahx-wp-dms' ) );
					}
					return $this->cleanup( $created );
				}
				return true;
			}
		);
	}

	/** @param int[] $ids Newly created field IDs. */
	private function cleanup( array $ids ): \WP_Error {
		$failed = false;
		foreach ( $ids as $id ) {
			if ( ! $this->plugin->fields()->delete( $id ) ) {
				$failed = true;
			}
		}
		return $failed
			? new \WP_Error( 'ahx_dms_invoice_setup_cleanup', __( 'Invoice field setup failed and some new fields could not be removed. Check the custom fields before retrying.', 'ahx-wp-dms' ) )
			: new \WP_Error( 'ahx_dms_invoice_setup_failed', __( 'Invoice field setup failed. No document type was changed; check the custom fields before retrying.', 'ahx-wp-dms' ) );
	}

	private function conflict(): \WP_Error {
		return new \WP_Error( 'ahx_dms_invoice_field_conflict', __( 'An invoice field key is already in use by a field, document value or type rule. No fields were changed.', 'ahx-wp-dms' ) );
	}
}
