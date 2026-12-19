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
		$exporters['ahx-dms-audit']         = array(
			'exporter_friendly_name' => __( 'AHX DMS audit log', 'ahx-wp-dms' ),
			'callback'               => array( $this, 'export_audit' ),
		);
		$exporters['ahx-dms-personal-mail'] = array(
			'exporter_friendly_name' => __( 'AHX DMS personal mailbox', 'ahx-wp-dms' ),
			'callback'               => array( $this, 'export_personal_mail' ),
		);
		$exporters['ahx-dms-mail-receipts'] = array(
			'exporter_friendly_name' => __( 'AHX DMS message reservations', 'ahx-wp-dms' ),
			'callback'               => array( $this, 'export_mail_receipts' ),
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
		$erasers['ahx-dms-audit']         = array(
			'eraser_friendly_name' => __( 'AHX DMS audit log', 'ahx-wp-dms' ),
			'callback'             => array( $this, 'erase_audit' ),
		);
		$erasers['ahx-dms-personal-mail'] = array(
			'eraser_friendly_name' => __( 'AHX DMS personal mailbox', 'ahx-wp-dms' ),
			'callback'             => array( $this, 'erase_personal_mail' ),
		);
		$erasers['ahx-dms-mail-receipts'] = array(
			'eraser_friendly_name' => __( 'AHX DMS message reservations', 'ahx-wp-dms' ),
			'callback'             => array( $this, 'erase_mail_receipts' ),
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
		if ( is_wp_error( $rows ) ) {
			return array(
				'data' => array(
					array(
						'group_id'    => 'ahx-dms-audit',
						'group_label' => __( 'AHX DMS audit log', 'ahx-wp-dms' ),
						'item_id'     => 'ahx-dms-audit-error',
						'data'        => array(
							array(
								'name'  => __( 'Status', 'ahx-wp-dms' ),
								'value' => $rows->get_error_message(),
							),
						),
					),
				),
				'done' => true,
			);
		}
		$items = array();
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
					array(
						'name'  => __( 'Version ID', 'ahx-wp-dms' ),
						'value' => (string) $row['version_id'],
					),
					array(
						'name'  => __( 'Details', 'ahx-wp-dms' ),
						'value' => (string) ( $row['details'] ?? '' ),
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
		if ( is_wp_error( $removed ) ) {
			return array(
				'items_removed'  => 0,
				'items_retained' => 1,
				'messages'       => array( $removed->get_error_message() ),
				'done'           => true,
			);
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => 0,
			'messages'       => array( __( 'Audit log entries were anonymized (actions are kept for traceability without the user reference).', 'ahx-wp-dms' ) ),
			'done'           => true,
		);
	}

	/**
	 * Exports personal mailbox configuration without the encrypted password.
	 *
	 * @param string $email_address User e-mail.
	 * @param int    $page Page number.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export_personal_mail( string $email_address, int $page = 1 ): array {
		$user = get_user_by( 'email', $email_address );
		if ( ! $user || $page > 1 ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$config = $this->plugin->personal_mailbox()->for_user( (int) $user->ID );
		if ( null === $config ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		if ( is_wp_error( $config ) ) {
			$data = array(
				array(
					'name'  => __( 'Status', 'ahx-wp-dms' ),
					'value' => $config->get_error_message(),
				),
			);
		} else {
			$data = array(
				array(
					'name'  => __( 'IMAP server', 'ahx-wp-dms' ),
					'value' => $config['mail_host'],
				),
				array(
					'name'  => __( 'Port', 'ahx-wp-dms' ),
					'value' => (string) $config['mail_port'],
				),
				array(
					'name'  => __( 'Encryption', 'ahx-wp-dms' ),
					'value' => $config['mail_encryption'],
				),
				array(
					'name'  => __( 'Username', 'ahx-wp-dms' ),
					'value' => $config['mail_username'],
				),
				array(
					'name'  => __( 'Mailbox folder', 'ahx-wp-dms' ),
					'value' => $config['mail_mailbox'],
				),
				array(
					'name'  => __( 'What to store', 'ahx-wp-dms' ),
					'value' => $config['mail_mode'],
				),
				array(
					'name'  => __( 'After fetching', 'ahx-wp-dms' ),
					'value' => $config['mail_after'],
				),
			);
		}
		return array(
			'data' => array(
				array(
					'group_id'    => 'ahx-dms-personal-mail',
					'group_label' => __( 'AHX DMS personal mailbox', 'ahx-wp-dms' ),
					'item_id'     => 'ahx-dms-personal-mail-' . get_current_blog_id() . '-' . $user->ID,
					'data'        => $data,
				),
			),
			'done' => true,
		);
	}

	/**
	 * Deletes personal mailbox credentials for a privacy request.
	 *
	 * @param string $email_address User e-mail.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase_personal_mail( string $email_address ): array {
		$user   = get_user_by( 'email', $email_address );
		$exists = $user ? $this->plugin->personal_mailbox()->has_for_user( (int) $user->ID, get_current_blog_id() ) : false;
		if ( is_wp_error( $exists ) ) {
			return array(
				'items_removed'  => false,
				'items_retained' => true,
				'messages'       => array( $exists->get_error_message() ),
				'done'           => true,
			);
		}
		if ( ! $exists ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}
		$result = $this->plugin->personal_mailbox()->delete_locked( (int) $user->ID, get_current_blog_id() );
		if ( is_wp_error( $result ) ) {
			return array(
				'items_removed'  => false,
				'items_retained' => true,
				'messages'       => array( $result->get_error_message() ),
				'done'           => true,
			);
		}
		return array(
			'items_removed'  => true,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Exports message reservation metadata without claim tokens.
	 *
	 * @param string $email_address User e-mail.
	 * @param int    $page One-based page.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export_mail_receipts( string $email_address, int $page = 1 ): array {
		$user = get_user_by( 'email', $email_address );
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$repository = new \AHX\DMS\Mail\MessageReceiptRepository();
		$rows       = $repository->for_owner( (int) $user->ID, $page );
		if ( is_wp_error( $rows ) ) {
			return array(
				'data' => array(
					array(
						'group_id'    => 'ahx-dms-mail-receipts',
						'group_label' => __( 'AHX DMS message reservations', 'ahx-wp-dms' ),
						'item_id'     => 'ahx-dms-mail-receipts-error',
						'data'        => array(
							array(
								'name'  => __( 'Status', 'ahx-wp-dms' ),
								'value' => $rows->get_error_message(),
							),
						),
					),
				),
				'done' => true,
			);
		}
		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'group_id'    => 'ahx-dms-mail-receipts',
				'group_label' => __( 'AHX DMS message reservations', 'ahx-wp-dms' ),
				'item_id'     => 'ahx-dms-mail-receipt-' . $row['message_hash'],
				'data'        => array(
					array(
						'name'  => __( 'Mailbox identifier hash', 'ahx-wp-dms' ),
						'value' => (string) $row['mailbox_hash'],
					),
					array(
						'name'  => __( 'Message identifier hash', 'ahx-wp-dms' ),
						'value' => (string) $row['message_hash'],
					),
					array(
						'name'  => __( 'Message UID', 'ahx-wp-dms' ),
						'value' => (string) $row['uid'],
					),
					array(
						'name'  => __( 'UIDVALIDITY', 'ahx-wp-dms' ),
						'value' => (string) $row['uidvalidity'],
					),
					array(
						'name'  => __( 'Status', 'ahx-wp-dms' ),
						'value' => (string) $row['state'],
					),
					array(
						'name'  => __( 'Date', 'ahx-wp-dms' ),
						'value' => (string) $row['created_at'],
					),
					array(
						'name'  => __( 'Completed at', 'ahx-wp-dms' ),
						'value' => (string) ( $row['completed_at'] ?? '' ),
					),
				),
			);
		}
		return array(
			'data' => $items,
			'done' => count( $rows ) < 100,
		);
	}

	/**
	 * Erases completed reservations and reports unresolved claims.
	 *
	 * @param string $email_address User e-mail.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase_mail_receipts( string $email_address ): array {
		$user = get_user_by( 'email', $email_address );
		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			return array(
				'items_removed'  => false,
				'items_retained' => true,
				'messages'       => array( $lock->get_error_message() ),
				'done'           => true,
			);
		}
		try {
			$result = ( new \AHX\DMS\Mail\MessageReceiptRepository() )->erase_owner( (int) $user->ID );
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the shared mail lock.
		}
		if ( is_wp_error( $result ) ) {
			return array(
				'items_removed'  => false,
				'items_retained' => true,
				'messages'       => array( $result->get_error_message() ),
				'done'           => true,
			);
		}
		$messages = array();
		if ( $result['removed'] > 0 ) {
			$messages[] = __( 'Completed message reservations were removed; these messages can be imported again.', 'ahx-wp-dms' );
		}
		if ( $result['retained'] > 0 ) {
			$messages[] = __( 'Unresolved message reservations were retained and require manual review before release.', 'ahx-wp-dms' );
		}
		return array(
			'items_removed'  => $result['removed'] > 0,
			'items_retained' => $result['retained'] > 0,
			'messages'       => $messages,
			'done'           => true,
		);
	}
}
