<?php
/**
 * WordPress privacy API integration (exporter + eraser).
 *
 * @package AHX\DMS
 */

namespace AHX\DMS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports and erases (anonymizes) audit log references of a user.
 */
final class Privacy {

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers exporter and eraser.
	 */
	public function register_hooks(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Adds the audit log exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Registered exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_exporter( array $exporters ): array {
		$exporters['ahx-dms-audit'] = array(
			'exporter_friendly_name' => __( 'AHX DMS audit log', 'ahx-wp-dms' ),
			'callback'               => array( $this, 'export_audit' ),
		);
		return $exporters;
	}

	/**
	 * Adds the audit log eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Registered erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_eraser( array $erasers ): array {
		$erasers['ahx-dms-audit'] = array(
			'eraser_friendly_name' => __( 'AHX DMS audit log', 'ahx-wp-dms' ),
			'callback'             => array( $this, 'erase_audit' ),
		);
		return $erasers;
	}

	/**
	 * Privacy exporter callback.
	 *
	 * @param string $email_address User e-mail.
	 * @param int    $page          Page (1-based).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export_audit( string $email_address, int $page = 1 ): array {
		$user = get_user_by( 'email', $email_address );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$per_page = 100;
		$rows     = $this->plugin->audit_repository()->for_user( (int) $user->ID, max( 1, $page ), $per_page );
		$items    = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'group_id'    => 'ahx-dms-audit',
				'group_label' => __( 'AHX DMS audit log', 'ahx-wp-dms' ),
				'item_id'     => 'ahx-dms-audit-' . $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Date', 'ahx-wp-dms' ),
						'value' => (string) $row['created_at'],
					),
					array(
						'name'  => __( 'Action', 'ahx-wp-dms' ),
						'value' => (string) $row['action'],
					),
					array(
						'name'  => __( 'Document ID', 'ahx-wp-dms' ),
						'value' => (string) $row['document_id'],
					),
				),
			);
		}
		return array(
			'data' => $items,
			'done' => count( $rows ) < $per_page,
		);
	}

	/**
	 * Privacy eraser callback: anonymizes the user reference.
	 *
	 * @param string $email_address User e-mail.
	 * @return array{items_removed: int, items_retained: int, messages: string[], done: bool}
	 */
	public function erase_audit( string $email_address ): array {
		$user = get_user_by( 'email', $email_address );
		if ( ! $user ) {
			return array(
				'items_removed'  => 0,
				'items_retained' => 0,
				'messages'       => array(),
				'done'           => true,
			);
		}
		$removed = $this->plugin->audit_repository()->anonymize_user( (int) $user->ID );
		return array(
			'items_removed'  => $removed,
			'items_retained' => 0,
			'messages'       => array( __( 'Audit log entries were anonymized (actions are kept for traceability without the user reference).', 'ahx-wp-dms' ) ),
			'done'           => true,
		);
	}
}
