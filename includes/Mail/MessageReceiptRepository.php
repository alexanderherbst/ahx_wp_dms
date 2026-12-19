<?php
/**
 * Durable message import reservations.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

use AHX\DMS\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores reservations independently of short-lived message selections.
 *
 * This repository does not authorize users or verify IMAP identities. Callers
 * must hold the shared mail lock and authorize each action. Imports must verify
 * UIDVALIDITY against the selected mailbox. A reviewed historical claim may be
 * changed by its exact stored identity and token without changing the mailbox.
 */
final class MessageReceiptRepository {

	/**
	 * Computes the persistent mailbox and message identifiers.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity Server-supplied UIDVALIDITY.
	 * @return array{mailbox: string, message: string}|\WP_Error
	 */
	private function identity( array $settings, int $uid, string $validity ) {
		if ( ! isset( $settings['mail_host'], $settings['mail_port'], $settings['mail_username'], $settings['mail_mailbox'] ) ||
			! is_string( $settings['mail_host'] ) || '' === $settings['mail_host'] ||
			! is_int( $settings['mail_port'] ) || $settings['mail_port'] < 1 || $settings['mail_port'] > 65535 ||
			! is_string( $settings['mail_username'] ) || '' === $settings['mail_username'] ||
			! is_string( $settings['mail_mailbox'] ) || '' === $settings['mail_mailbox'] ||
			preg_match( '/[\x00\r\n]/', $settings['mail_host'] . $settings['mail_username'] . $settings['mail_mailbox'] ) ||
			$uid < 1 || $uid > 4294967295 || ! preg_match( '/^[1-9][0-9]{0,9}$/D', $validity ) ||
			( 10 === strlen( $validity ) && strcmp( $validity, '4294967295' ) > 0 ) ) {
			return new \WP_Error( 'ahx_dms_receipt_identity', __( 'The message identity is invalid.', 'ahx-wp-dms' ) );
		}
		$folder = 0 === strcasecmp( $settings['mail_mailbox'], 'INBOX' ) ? 'INBOX' : $settings['mail_mailbox'];
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Preserve exact account and folder bytes without ambiguous separators.
		$mailbox = hash( 'sha256', serialize( array( strtolower( $settings['mail_host'] ), $settings['mail_port'], $settings['mail_username'], $folder ) ) );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Keep UIDVALIDITY and UID unambiguously separated.
		$message = hash( 'sha256', serialize( array( $mailbox, $validity, $uid ) ) );
		return array(
			'mailbox' => $mailbox,
			'message' => $message,
		);
	}

	/**
	 * Checks the unique key required for atomic message claims.
	 *
	 * @return true|\WP_Error
	 */
	public function check_primary_key() {
		if ( ! Schema::mail_receipts_ready() ) {
			return new \WP_Error( 'ahx_dms_receipt_schema', __( 'The message reservation table is not available or is invalid.', 'ahx-wp-dms' ) );
		}
		return true;
	}

	/**
	 * Atomically reserves a verified message before any document is created.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity Verified UIDVALIDITY.
	 * @param int                  $owner_id Importing user.
	 * @return string|\WP_Error Reservation token.
	 */
	public function reserve( array $settings, int $uid, string $validity, int $owner_id ) {
		if ( $owner_id < 1 ) {
			return new \WP_Error( 'ahx_dms_receipt_identity', __( 'The message identity is invalid.', 'ahx-wp-dms' ) );
		}
		return $this->reserve_claim( $settings, $uid, $validity, $owner_id, wp_generate_uuid4() );
	}

	/**
	 * Reserves a central message with the token persisted in its review marker.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity Verified UIDVALIDITY.
	 * @param string               $token Marker-bound claim token.
	 * @return string|\WP_Error Reservation token.
	 */
	public function reserve_central( array $settings, int $uid, string $validity, string $token ) {
		return $this->reserve_claim( $settings, $uid, $validity, 0, $token );
	}

	/**
	 * Creates a reservation using an already chosen token.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity Verified UIDVALIDITY.
	 * @param int                  $owner_id Owner, or zero for a central mailbox.
	 * @param string               $token Claim token.
	 * @return string|\WP_Error
	 */
	private function reserve_claim( array $settings, int $uid, string $validity, int $owner_id, string $token ) {
		global $wpdb;
		$identity = $this->identity( $settings, $uid, $validity );
		if ( is_wp_error( $identity ) ) {
			return $identity;
		}
		if ( $owner_id < 0 || ! $this->valid_token( $token ) ) {
			return new \WP_Error( 'ahx_dms_receipt_identity', __( 'The message identity is invalid.', 'ahx-wp-dms' ) );
		}
		$key = $this->check_primary_key();
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$suppression = $wpdb->suppress_errors( true );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Primary key ensures atomic reservation; values are prepared by wpdb.
			$inserted = $wpdb->insert(
				Schema::table( 'mail_receipts' ),
				array(
					'message_hash' => $identity['message'],
					'mailbox_hash' => $identity['mailbox'],
					'owner_id'     => $owner_id,
					'uid'          => $uid,
					'uidvalidity'  => $validity,
					'claim_token'  => $token,
					'state'        => 0 === $owner_id ? 'central_pending' : 'pending',
					'created_at'   => current_time( 'mysql', true ),
				),
				array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
			);
		} finally {
			$wpdb->suppress_errors( $suppression );
		}
		if ( 1 === $inserted ) {
			return $token;
		}
		$existing = $this->find( $settings, $uid, $validity );
		if ( is_array( $existing ) ) {
			return new \WP_Error( 'ahx_dms_receipt_exists', __( 'This message is already reserved or has been imported.', 'ahx-wp-dms' ) );
		}
		return new \WP_Error( 'ahx_dms_receipt_write', __( 'The message reservation could not be saved.', 'ahx-wp-dms' ) );
	}

	/**
	 * Finds a reservation without relying on the WordPress object cache.
	 * The result includes a secret claim token and must not be exposed.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity UIDVALIDITY.
	 * @return array<string, mixed>|null|\WP_Error
	 */
	public function find( array $settings, int $uid, string $validity ) {
		global $wpdb;
		$identity = $this->identity( $settings, $uid, $validity );
		if ( is_wp_error( $identity ) ) {
			return $identity;
		}
		$table = Schema::table( 'mail_receipts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table, prepared identity.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE message_hash = %s", $identity['message'] ), ARRAY_A );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_receipt_read', __( 'The message reservation could not be read.', 'ahx-wp-dms' ) );
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Records successful processing without removing the durable reservation.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity UIDVALIDITY.
	 * @param string               $token Exact reservation token.
	 * @return true|\WP_Error
	 */
	public function complete( array $settings, int $uid, string $validity, string $token ) {
		return $this->complete_claim( $settings, $uid, $validity, $token, 'pending', 'complete', false );
	}

	/**
	 * Completes a central claim without affecting personal reservations.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity UIDVALIDITY.
	 * @param string               $token Exact reservation token.
	 * @return true|\WP_Error
	 */
	public function complete_central( array $settings, int $uid, string $validity, string $token ) {
		return $this->complete_claim( $settings, $uid, $validity, $token, 'central_pending', 'central_complete', true );
	}

	/**
	 * Compares and completes a reservation.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity UIDVALIDITY.
	 * @param string               $token Exact reservation token.
	 * @param string               $old_state Expected state.
	 * @param string               $new_state Completed state.
	 * @param bool                 $central Limit to a central reservation.
	 * @return true|\WP_Error
	 */
	private function complete_claim( array $settings, int $uid, string $validity, string $token, string $old_state, string $new_state, bool $central ) {
		global $wpdb;
		$identity = $this->identity( $settings, $uid, $validity );
		if ( is_wp_error( $identity ) ) {
			return $identity;
		}
		if ( ! $this->valid_token( $token ) ) {
			return new \WP_Error( 'ahx_dms_receipt_update', __( 'The message reservation could not be updated.', 'ahx-wp-dms' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic compare-and-update of the exact pending reservation.
		$where = array(
			'message_hash' => $identity['message'],
			'claim_token'  => $token,
			'state'        => $old_state,
		);
		$formats = array( '%s', '%s', '%s' );
		if ( $central ) {
			$where['owner_id'] = 0;
			$formats[] = '%d';
		}
		$updated = $wpdb->update(
			Schema::table( 'mail_receipts' ),
			array(
				'state'        => $new_state,
				'completed_at' => current_time( 'mysql', true ),
			),
			$where,
			array( '%s', '%s' ),
			$formats
		);
		return 1 === $updated ? true : new \WP_Error( 'ahx_dms_receipt_update', __( 'The message reservation could not be updated.', 'ahx-wp-dms' ) );
	}

	/**
	 * Releases an exact central claim in the state observed by the reviewer.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity UIDVALIDITY.
	 * @param string               $token Exact reservation token.
	 * @param string               $state Expected central state.
	 * @return true|\WP_Error
	 */
	public function release_central( array $settings, int $uid, string $validity, string $token, string $state ) {
		global $wpdb;
		$identity = $this->identity( $settings, $uid, $validity );
		if ( is_wp_error( $identity ) ) {
			return $identity;
		}
		if ( ! $this->valid_token( $token ) || ! in_array( $state, array( 'central_pending', 'central_complete' ), true ) ) {
			return new \WP_Error( 'ahx_dms_receipt_delete', __( 'The message reservation could not be released.', 'ahx-wp-dms' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Delete only the observed central claim.
		$deleted = $wpdb->delete(
			Schema::table( 'mail_receipts' ),
			array( 'message_hash' => $identity['message'], 'claim_token' => $token, 'state' => $state, 'owner_id' => 0 ),
			array( '%s', '%s', '%s', '%d' )
		);
		return 1 === $deleted ? true : new \WP_Error( 'ahx_dms_receipt_delete', __( 'The message reservation could not be released.', 'ahx-wp-dms' ) );
	}

	/**
	 * Releases only the exact reservation after the caller authorizes the action.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity UIDVALIDITY.
	 * @param string               $token Exact reservation token.
	 * @return true|\WP_Error
	 */
	public function release( array $settings, int $uid, string $validity, string $token ) {
		global $wpdb;
		$identity = $this->identity( $settings, $uid, $validity );
		if ( is_wp_error( $identity ) ) {
			return $identity;
		}
		if ( ! $this->valid_token( $token ) ) {
			return new \WP_Error( 'ahx_dms_receipt_delete', __( 'The message reservation could not be released.', 'ahx-wp-dms' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Compare-and-delete prevents stale releases from affecting a newer reservation.
		$deleted = $wpdb->delete(
			Schema::table( 'mail_receipts' ),
			array(
				'message_hash' => $identity['message'],
				'claim_token'  => $token,
			),
			array( '%s', '%s' )
		);
		return 1 === $deleted ? true : new \WP_Error( 'ahx_dms_receipt_delete', __( 'The message reservation could not be released.', 'ahx-wp-dms' ) );
	}

	/**
	 * Reads one page of a user's reservation metadata, without claim tokens.
	 *
	 * @param int $owner_id User ID.
	 * @param int $page One-based page.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public function for_owner( int $owner_id, int $page ) {
		global $wpdb;
		if ( $owner_id < 1 || $page < 1 || $page > 1000000 ) {
			return new \WP_Error( 'ahx_dms_receipt_identity', __( 'The message identity is invalid.', 'ahx-wp-dms' ) );
		}
		$table = Schema::table( 'mail_receipts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table and prepared pagination.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT message_hash, mailbox_hash, uid, uidvalidity, state, created_at, completed_at FROM {$table} WHERE owner_id = %d ORDER BY message_hash LIMIT %d OFFSET %d", $owner_id, 100, ( $page - 1 ) * 100 ), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			return new \WP_Error( 'ahx_dms_receipt_read', __( 'The message reservation could not be read.', 'ahx-wp-dms' ) );
		}
		return $rows;
	}

	/**
	 * Erases completed reservations, retaining unresolved claims for review.
	 *
	 * The caller must hold the shared mail lock.
	 *
	 * @param int $owner_id User ID.
	 * @return array{removed: int, retained: int}|\WP_Error
	 */
	public function erase_owner( int $owner_id ) {
		global $wpdb;
		if ( $owner_id < 1 ) {
			return new \WP_Error( 'ahx_dms_receipt_identity', __( 'The message identity is invalid.', 'ahx-wp-dms' ) );
		}
		$table = Schema::table( 'mail_receipts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Count unresolved claims for the privacy report.
		$retained = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE owner_id = %d AND state <> %s", $owner_id, 'complete' ) );
		if ( '' !== $wpdb->last_error || null === $retained ) {
			return new \WP_Error( 'ahx_dms_receipt_read', __( 'The message reservation could not be read.', 'ahx-wp-dms' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Delete completed claims for the privacy request.
		$removed = $wpdb->delete(
			$table,
			array(
				'owner_id' => $owner_id,
				'state'    => 'complete',
			),
			array( '%d', '%s' )
		);
		if ( false === $removed ) {
			return new \WP_Error( 'ahx_dms_receipt_delete', __( 'The message reservation could not be released.', 'ahx-wp-dms' ) );
		}
		return array(
			'removed'  => (int) $removed,
			'retained' => (int) $retained,
		);
	}

	/**
	 * Removes an account reference while preserving the website-wide claim.
	 *
	 * The caller must hold the shared mail lock.
	 *
	 * @param int $owner_id User ID being removed.
	 * @return int|\WP_Error Number of anonymized reservations.
	 */
	public function anonymize_owner( int $owner_id ) {
		global $wpdb;
		if ( $owner_id < 1 ) {
			return new \WP_Error( 'ahx_dms_receipt_identity', __( 'The message identity is invalid.', 'ahx-wp-dms' ) );
		}
		$table = Schema::table( 'mail_receipts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Preserve global deduplication while removing the user reference.
		$updated = $wpdb->update(
			$table,
			array( 'owner_id' => 0 ),
			array( 'owner_id' => $owner_id ),
			array( '%d' ),
			array( '%d' )
		);
		if ( false === $updated || '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_receipt_update', __( 'The message reservation could not be updated.', 'ahx-wp-dms' ) );
		}
		return (int) $updated;
	}

	/**
	 * Accepts only canonical reservation identifiers.
	 *
	 * @param string $token Reservation token.
	 */
	public function valid_token( string $token ): bool {
		return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $token );
	}
}
