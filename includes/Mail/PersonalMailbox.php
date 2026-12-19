<?php
/**
 * Personal mailbox configuration for the current site.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

use AHX\DMS\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores one site-scoped mailbox per user, without enabling automatic fetch.
 */
final class PersonalMailbox {
	public const META_PREFIX = 'ahx_dms_personal_mailbox_';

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
	 * Returns the site-specific metadata key.
	 *
	 * @param int $site_id Site identifier.
	 */
	public static function meta_key( int $site_id ): string {
		return self::META_PREFIX . $site_id;
	}

	/**
	 * Checks whether a site-specific mailbox exists for a user.
	 *
	 * @param int $user_id User identifier.
	 * @param int $site_id Site identifier.
	 * @return bool|\WP_Error
	 */
	public function has_for_user( int $user_id, int $site_id ): bool|\WP_Error {
		if ( $user_id < 1 || $site_id < 1 ) {
			return new \WP_Error( 'ahx_dms_personal_identity', __( 'The personal mailbox could not be read.', 'ahx-wp-dms' ) );
		}

		global $wpdb;
		$suppression = $wpdb->suppress_errors( true );
		try {
			wp_cache_delete( $user_id, 'user_meta' );
			$exists = metadata_exists( 'user', $user_id, self::meta_key( $site_id ) );
			if ( '' !== $wpdb->last_error ) {
				return new \WP_Error( 'ahx_dms_personal_read', __( 'The personal mailbox could not be read.', 'ahx-wp-dms' ) );
			}
		} finally {
			$wpdb->suppress_errors( $suppression );
		}
		return $exists;
	}

	/**
	 * Returns the current user's configuration, without exposing other users.
	 *
	 * @return array<string, mixed>|null|\WP_Error
	 */
	public function current() {
		$user_id = get_current_user_id();
		if ( $user_id < 1 ) {
			return new \WP_Error( 'ahx_dms_personal_forbidden', __( 'You are not allowed to access this page.', 'ahx-wp-dms' ) );
		}
		return $this->for_user( $user_id );
	}

	/**
	 * Loads a user's settings for administrative privacy processing.
	 *
	 * @param int $user_id User identifier.
	 * @return array<string, mixed>|null|\WP_Error
	 */
	public function for_user( int $user_id ) {
		$exists = $this->has_for_user( $user_id, get_current_blog_id() );
		if ( is_wp_error( $exists ) ) {
			return $exists;
		}
		if ( ! $exists ) {
			return null;
		}
		global $wpdb;
		$suppression = $wpdb->suppress_errors( true );
		try {
			$value = get_user_meta( $user_id, self::meta_key( get_current_blog_id() ), true );
			if ( '' !== $wpdb->last_error ) {
				return new \WP_Error( 'ahx_dms_personal_read', __( 'The personal mailbox could not be read.', 'ahx-wp-dms' ) );
			}
		} finally {
			$wpdb->suppress_errors( $suppression );
		}
		if ( ! is_array( $value ) ) {
			return new \WP_Error( 'ahx_dms_personal_invalid', __( 'The personal mailbox settings are invalid. Remove and configure the mailbox again.', 'ahx-wp-dms' ) );
		}
		foreach ( array( 'name', 'mail_host', 'mail_encryption', 'mail_username', 'mail_password_enc', 'mail_mailbox', 'mail_mode', 'mail_after' ) as $field ) {
			if ( ! isset( $value[ $field ] ) || ! is_string( $value[ $field ] ) ) {
				return new \WP_Error( 'ahx_dms_personal_invalid', __( 'The personal mailbox settings are invalid. Remove and configure the mailbox again.', 'ahx-wp-dms' ) );
			}
		}
		if ( ! isset( $value['mail_port'], $value['mail_enabled'] ) || ! is_int( $value['mail_port'] ) || false !== $value['mail_enabled'] ) {
			return new \WP_Error( 'ahx_dms_personal_invalid', __( 'The personal mailbox settings are invalid. Remove and configure the mailbox again.', 'ahx-wp-dms' ) );
		}
		return $value;
	}

	/**
	 * Saves the current user's settings under the shared mail lock.
	 *
	 * @param array<string, mixed> $input Submitted settings.
	 * @return true|\WP_Error
	 */
	public function save( array $input ) {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			$existing = $this->current();
			if ( is_wp_error( $existing ) ) {
				return $existing;
			}
			$input['name']         = 'personal';
			$input['mail_enabled'] = '0';
			$clean                 = MailboxSettings::validate( $input, $existing ?? array(), true );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			if ( $existing === $clean ) {
				return true;
			}
			if ( ! update_user_meta( get_current_user_id(), self::meta_key( get_current_blog_id() ), wp_slash( $clean ) ) ) {
				return new \WP_Error( 'ahx_dms_personal_write', __( 'The personal mailbox could not be saved.', 'ahx-wp-dms' ) );
			}
			return true;
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}

	/**
	 * Tests the current user's saved mailbox without changing message status.
	 *
	 * @return array{messages: int}|\WP_Error
	 */
	public function test_connection() {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			if ( ! $this->plugin->rate_limiter()->allow( 'personal_mail_test', 5, 5 * MINUTE_IN_SECONDS ) ) {
				return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ) );
			}
			$settings = $this->validated_current();
			if ( is_wp_error( $settings ) ) {
				return $settings;
			}
			return $this->plugin->mail()->test_configuration( $settings, true );
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}

	/**
	 * Retrieves a page of the current user's messages.
	 *
	 * @param bool $unseen_only Only unread messages.
	 * @param int  $page One-based page.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function list_messages( bool $unseen_only, int $page ) {
		if ( $page < 1 || $page > 1000000 ) {
			return new \WP_Error( 'ahx_dms_personal_page', __( 'The requested mailbox page is invalid.', 'ahx-wp-dms' ) );
		}
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			if ( ! $this->plugin->rate_limiter()->allow( 'personal_mail_list', 20, 5 * MINUTE_IN_SECONDS ) ) {
				return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ) );
			}
			$settings = $this->validated_current();
			if ( is_wp_error( $settings ) ) {
				return $settings;
			}
			$list = $this->plugin->mail()->list_configuration( $settings, $unseen_only, $page );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			foreach ( $list['rows'] as &$row ) {
				$selection = MessageSelection::create( $settings, $row['uid'], $list['validity'] );
				if ( is_wp_error( $selection ) ) {
					return $selection;
				}
				unset( $row['uid'] );
				$row['selection'] = $selection;
			}
			unset( $row, $list['validity'] );
			return $list;
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}

	/**
	 * Reads attachment metadata for a previously listed message.
	 *
	 * @param string $selection Signed message selection.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function preview_message( string $selection ) {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			if ( ! $this->plugin->rate_limiter()->allow( 'personal_mail_preview', 10, 5 * MINUTE_IN_SECONDS ) ) {
				return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ) );
			}
			$settings = $this->validated_current();
			if ( is_wp_error( $settings ) ) {
				return $settings;
			}
			$identity = MessageSelection::verify( $selection, $settings );
			if ( is_wp_error( $identity ) ) {
				return $identity;
			}
			return $this->plugin->mail()->preview_configuration( $settings, $identity['uid'], $identity['validity'] );
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}

	/**
	 * Revalidates the current user's saved configuration before connecting.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private function validated_current() {
		$stored = $this->current();
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		if ( null === $stored ) {
			return new \WP_Error( 'ahx_dms_personal_missing', __( 'Configure your personal mailbox first.', 'ahx-wp-dms' ) );
		}
		$input                  = $stored;
		$input['mail_port']     = (string) $stored['mail_port'];
		$input['mail_enabled']  = '0';
		$input['mail_password'] = '';
		$settings               = MailboxSettings::validate( $input, $stored, true );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
			return $settings;
	}

	/**
	 * Removes the current user's settings under the shared mail lock.
	 *
	 * @return true|\WP_Error
	 */
	public function delete_current() {
		return $this->delete_locked( get_current_user_id(), get_current_blog_id() );
	}

	/**
	 * Deletes a site user's settings while excluding active mail processing.
	 *
	 * @param int $user_id User identifier.
	 * @param int $site_id Site identifier.
	 * @return true|\WP_Error
	 */
	public function delete_locked( int $user_id, int $site_id ) {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			return $this->delete_for_user( $user_id, $site_id );
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}

	/**
	 * Deletes a user's site-specific mailbox without loading its contents.
	 *
	 * @param int $user_id User identifier.
	 * @param int $site_id Site identifier.
	 * @return true|\WP_Error
	 */
	public function delete_for_user( int $user_id, int $site_id ) {
		$exists = $this->has_for_user( $user_id, $site_id );
		if ( is_wp_error( $exists ) ) {
			return $exists;
		}
		if ( ! $exists ) {
			return true;
		}
		global $wpdb;
		$suppression = $wpdb->suppress_errors( true );
		try {
			$deleted = delete_user_meta( $user_id, self::meta_key( $site_id ) );
		} finally {
			$wpdb->suppress_errors( $suppression );
		}
		if ( ! $deleted || '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_personal_delete', __( 'The personal mailbox could not be removed.', 'ahx-wp-dms' ) );
		}
		return true;
	}

	/**
	 * Removes site-specific credentials when a user is removed from a site.
	 *
	 * @param int $user_id User identifier.
	 * @param int $site_id Site identifier.
	 */
	public function on_remove_from_site( int $user_id, int $site_id ): void {
		if ( 1 > $site_id || get_current_blog_id() !== $site_id ) {
			$this->plugin->log( 'warning', 'Personal mailbox cleanup was skipped because the active site did not match the removed site.' );
			return;
		}
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			$result = $this->delete_for_user( $user_id, $site_id );
			if ( is_wp_error( $result ) ) {
				$this->plugin->log( 'warning', 'Personal mailbox cleanup failed for a removed site user.' );
			}
			$this->plugin->log( 'warning', 'Message reservations could not be anonymized for a removed site user because the mail lock was unavailable.' );
			return;
		}
		try {
			$mailbox_result = $this->delete_for_user( $user_id, $site_id );
			$receipt_result = ( new MessageReceiptRepository() )->anonymize_owner( $user_id );
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
		if ( is_wp_error( $mailbox_result ) ) {
			$this->plugin->log( 'warning', 'Personal mailbox cleanup failed for a removed site user.' );
		}
		if ( is_wp_error( $receipt_result ) ) {
			$this->plugin->log( 'warning', 'Message reservations could not be anonymized for a removed site user.' );
		}
	}

	/**
	 * Anonymizes reservations after WordPress deletes a user account.
	 *
	 * @param int $user_id Deleted user identifier.
	 */
	public function on_deleted_user( int $user_id ): void {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			$this->plugin->log( 'warning', 'Message reservations could not be anonymized for a deleted user because the mail lock was unavailable.' );
			return;
		}
		try {
			$result = ( new MessageReceiptRepository() )->anonymize_owner( $user_id );
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
		if ( is_wp_error( $result ) ) {
			$this->plugin->log( 'warning', 'Message reservations could not be anonymized for a deleted user.' );
		}
	}
}
