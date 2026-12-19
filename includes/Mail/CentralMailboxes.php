<?php
/**
 * Administration of additional central IMAP mailboxes.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

use AHX\DMS\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores central mailbox configurations separately from the legacy mailbox.
 */
final class CentralMailboxes {
	public const OPTION = 'ahx_dms_central_mailboxes';
	public const CRON_SECRET_OPTION = 'ahx_dms_mail_cron_secret_hash';
	public const ORIGINAL_ID = 'original';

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
	 * Returns the saved mailboxes without relying on a cached option miss.
	 *
	 * @return array<string, array<string, mixed>>|\WP_Error
	 */
	public function all() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) {
			return new \WP_Error( 'ahx_dms_mailboxes_invalid', __( 'The central mailbox settings are invalid. Please contact an administrator.', 'ahx-wp-dms' ) );
		}
		foreach ( $value as $id => $mailbox ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9-]{36}$/D', $id ) || ! is_array( $mailbox ) ) {
				return new \WP_Error( 'ahx_dms_mailboxes_invalid', __( 'The central mailbox settings are invalid. Please contact an administrator.', 'ahx-wp-dms' ) );
			}
			foreach ( array( 'name', 'mail_host', 'mail_encryption', 'mail_username', 'mail_password_enc', 'mail_mailbox', 'mail_mode', 'mail_after' ) as $key ) {
				if ( ! isset( $mailbox[ $key ] ) || ! is_string( $mailbox[ $key ] ) ) {
					return new \WP_Error( 'ahx_dms_mailboxes_invalid', __( 'The central mailbox settings are invalid. Please contact an administrator.', 'ahx-wp-dms' ) );
				}
			}
			if ( ! isset( $mailbox['mail_port'], $mailbox['mail_enabled'] ) || ! is_int( $mailbox['mail_port'] ) || ! is_bool( $mailbox['mail_enabled'] ) ) {
				return new \WP_Error( 'ahx_dms_mailboxes_invalid', __( 'The central mailbox settings are invalid. Please contact an administrator.', 'ahx-wp-dms' ) );
			}
			if ( isset( $mailbox['mail_move_to'] ) && ! is_string( $mailbox['mail_move_to'] ) ) {
				return new \WP_Error( 'ahx_dms_mailboxes_invalid', __( 'The central mailbox settings are invalid. Please contact an administrator.', 'ahx-wp-dms' ) );
			}
			if ( isset( $mailbox['mail_link_original'] ) && ! is_bool( $mailbox['mail_link_original'] ) ) {
				return new \WP_Error( 'ahx_dms_mailboxes_invalid', __( 'The central mailbox settings are invalid. Please contact an administrator.', 'ahx-wp-dms' ) );
			}
		}
		return $value;
	}

	/**
	 * Returns one saved mailbox.
	 *
	 * @param string $id Mailbox identifier.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function get( string $id ) {
		$mailboxes = $this->all();
		if ( is_wp_error( $mailboxes ) ) {
			return $mailboxes;
		}
		if ( ! isset( $mailboxes[ $id ] ) ) {
			return new \WP_Error( 'ahx_dms_mailbox_not_found', __( 'The central mailbox was not found.', 'ahx-wp-dms' ) );
		}
		$stored                 = $mailboxes[ $id ];
		$input                  = $stored;
		$input['mail_port']     = (string) $stored['mail_port'];
		$input['mail_enabled']  = $stored['mail_enabled'] ? '1' : '0';
		$input['mail_link_original'] = ! empty( $stored['mail_link_original'] ) ? '1' : '0';
		$input['mail_password'] = '';
		$input['mail_move_to']  = is_string( $stored['mail_move_to'] ?? null ) ? $stored['mail_move_to'] : '';
		return MailboxSettings::validate( $input, $stored );
	}

	/**
	 * Rejects another configuration of the same directly identifiable mailbox.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param string|null          $id Empty for the original mailbox, null for a new mailbox.
	 * @return true|\WP_Error
	 */
	public function check_unique( array $settings, ?string $id ) {
		$mailboxes = $this->all();
		if ( is_wp_error( $mailboxes ) ) {
			return $mailboxes;
		}
		if ( '' !== $id ) {
			$original = $this->plugin->options()->refresh();
			if ( ! empty( $original['mail_enabled'] ) && $this->same_mailbox( $settings, $original ) ) {
				return new \WP_Error( 'ahx_dms_mailbox_duplicate', __( 'This mailbox matches the enabled original central mailbox. Disable its automatic fetch or use different mailbox settings.', 'ahx-wp-dms' ) );
			}
		}
		foreach ( $mailboxes as $other_id => $mailbox ) {
			if ( $other_id !== $id && $this->same_mailbox( $settings, $mailbox ) ) {
				return new \WP_Error(
					'ahx_dms_mailbox_duplicate',
					sprintf(
						/* translators: %s: name of the other central mailbox */
						__( 'This mailbox matches the additional central mailbox "%s". Remove or change the duplicate before fetching.', 'ahx-wp-dms' ),
						$mailbox['name']
					)
				);
			}
		}
		return true;
	}

	/**
	 * Compares exact account and folder bytes except for DNS hostnames and INBOX.
	 *
	 * @param array<string, mixed> $first First mailbox.
	 * @param array<string, mixed> $second Second mailbox.
	 */
	private function same_mailbox( array $first, array $second ): bool {
		foreach ( array( 'mail_host', 'mail_username', 'mail_mailbox' ) as $key ) {
			if ( ! isset( $first[ $key ], $second[ $key ] ) || ! is_string( $first[ $key ] ) || ! is_string( $second[ $key ] ) ||
				'' === $first[ $key ] || '' === $second[ $key ] ) {
				return false;
			}
		}
		if ( ! isset( $first['mail_port'], $second['mail_port'] ) ||
			( ! is_int( $first['mail_port'] ) && ! is_string( $first['mail_port'] ) ) ||
			( ! is_int( $second['mail_port'] ) && ! is_string( $second['mail_port'] ) ) ||
			! preg_match( '/^[0-9]{1,5}$/D', (string) $first['mail_port'] ) ||
			! preg_match( '/^[0-9]{1,5}$/D', (string) $second['mail_port'] ) ||
			(int) $first['mail_port'] < 1 || (int) $first['mail_port'] > 65535 ||
			(int) $second['mail_port'] < 1 || (int) $second['mail_port'] > 65535 ||
			(int) $first['mail_port'] !== (int) $second['mail_port'] ) {
			return false;
		}
		$first_folder  = 0 === strcasecmp( $first['mail_mailbox'], 'INBOX' ) ? 'INBOX' : $first['mail_mailbox'];
		$second_folder = 0 === strcasecmp( $second['mail_mailbox'], 'INBOX' ) ? 'INBOX' : $second['mail_mailbox'];
		return 0 === strcasecmp( $first['mail_host'], $second['mail_host'] ) &&
			$first['mail_username'] === $second['mail_username'] && $first_folder === $second_folder;
	}

	/**
	 * Indicates whether the legacy mailbox contains configuration worth displaying.
	 *
	 * @param array<string, mixed> $settings General settings.
	 */
	public function has_original( array $settings ): bool {
		return ! empty( $settings['mail_enabled'] ) || ! empty( $settings['mail_host'] ) ||
			! empty( $settings['mail_username'] ) || ! empty( $settings['mail_password_enc'] ) ||
			( isset( $settings['mail_port'] ) && 993 !== (int) $settings['mail_port'] ) ||
			( isset( $settings['mail_encryption'] ) && 'ssl' !== $settings['mail_encryption'] ) ||
			( isset( $settings['mail_mailbox'] ) && 'INBOX' !== $settings['mail_mailbox'] ) ||
			( isset( $settings['mail_mode'] ) && 'both' !== $settings['mail_mode'] ) ||
			! empty( $settings['mail_link_original'] ) ||
			( isset( $settings['mail_after'] ) && 'mark_seen' !== $settings['mail_after'] );
	}

	/**
	 * Saves or removes the legacy mailbox without changing other settings.
	 *
	 * @param array<string, mixed>|null $input Submitted settings, or null to remove.
	 * @return true|\WP_Error
	 */
	public function save_original( ?array $input ) {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			if ( null !== $this->plugin->mail()->pending() ) {
				return new \WP_Error( 'ahx_dms_mail_pending', __( 'Mail fetch is paused until the previous message has been checked.', 'ahx-wp-dms' ) );
			}
			$options = $this->plugin->options();
			$existing = $options->refresh();
			if ( ! $this->has_original( $existing ) ) {
				return new \WP_Error( 'ahx_dms_mailbox_not_found', __( 'The central mailbox was not found.', 'ahx-wp-dms' ) );
			}
			$keys = array( 'mail_enabled', 'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_password_enc', 'mail_mailbox', 'mail_mode', 'mail_link_original', 'mail_after' );
			if ( null === $input ) {
				$prepared = array_intersect_key( \AHX\DMS\Options::defaults(), array_flip( $keys ) );
			} else {
				foreach ( array( 'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_mailbox', 'mail_mode', 'mail_after', 'mail_password' ) as $key ) {
					if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
						return new \WP_Error( 'ahx_dms_mailbox_input', __( 'Please check the mailbox settings.', 'ahx-wp-dms' ) );
					}
				}
				if ( ( '' !== $input['mail_host'] && ! MailboxSettings::valid_host( trim( $input['mail_host'] ) ) ) ||
					! preg_match( '/^[0-9]{1,5}$/D', $input['mail_port'] ) || (int) $input['mail_port'] < 1 || (int) $input['mail_port'] > 65535 ||
					preg_match( '/[\x00\r\n]/', $input['mail_username'] . $input['mail_mailbox'] ) ||
					! in_array( $input['mail_encryption'], array( 'ssl', 'tls', 'none' ), true ) ||
					! in_array( $input['mail_mode'], array( 'attachments', 'eml', 'both' ), true ) ||
					! in_array( $input['mail_after'], array( 'mark_seen', 'delete' ), true ) ||
					( isset( $input['mail_clear_password'] ) && '1' !== $input['mail_clear_password'] ) ) {
					return new \WP_Error( 'ahx_dms_mailbox_input', __( 'Please check the mailbox settings.', 'ahx-wp-dms' ) );
				}
				$values = array_intersect_key( $input, array_flip( $keys ) );
				unset( $values['mail_password_enc'] );
				$values['mail_enabled'] = ! empty( $input['mail_enabled'] );
				$values['mail_link_original'] = ! empty( $input['mail_link_original'] );
				$prepared = MailboxSettings::prepare_original( $options->sanitize( $values ), $existing, $input['mail_password'], isset( $input['mail_clear_password'] ) );
				if ( is_wp_error( $prepared ) ) {
					return $prepared;
				}
				if ( ! empty( $prepared['mail_enabled'] ) ) {
					$unique = $this->check_unique( $prepared, '' );
					if ( is_wp_error( $unique ) ) {
						return $unique;
					}
				}
			}
			if ( ! $options->update( $prepared ) ) {
				return new \WP_Error( 'ahx_dms_mailboxes_write', __( 'The central mailbox could not be saved.', 'ahx-wp-dms' ) );
			}
			return true;
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}

	/**
	 * Replaces the external cron bearer secret and returns it for one-time display.
	 *
	 * @return string|\WP_Error
	 */
	public function generate_cron_secret() {
		$secret = wp_generate_password( 64, false, false );
		if ( ! preg_match( '/^[A-Za-z0-9]{64}$/D', $secret ) ) {
			return new \WP_Error( 'ahx_dms_mail_cron_secret', __( 'The external mail cron secret could not be generated.', 'ahx-wp-dms' ) );
		}
		$hash = hash_hmac( 'sha256', $secret, wp_salt( 'auth' ) );
		if ( ! update_option( self::CRON_SECRET_OPTION, $hash, false ) ) {
			return new \WP_Error( 'ahx_dms_mail_cron_secret', __( 'The external mail cron secret could not be saved.', 'ahx-wp-dms' ) );
		}
		return $secret;
	}

	/**
	 * Checks a bearer secret without storing or exposing its plaintext.
	 *
	 * @param string $secret Supplied bearer secret.
	 */
	public function verifies_cron_secret( string $secret ): bool {
		if ( ! preg_match( '/^[A-Za-z0-9]{64}$/D', $secret ) ) {
			return false;
		}
		$stored = get_option( self::CRON_SECRET_OPTION, '' );
		return is_string( $stored ) && preg_match( '/^[a-f0-9]{64}$/D', $stored ) && hash_equals( $stored, hash_hmac( 'sha256', $secret, wp_salt( 'auth' ) ) );
	}

	/**
	 * Indicates whether external cron authentication is configured.
	 */
	public function has_cron_secret(): bool {
		$stored = get_option( self::CRON_SECRET_OPTION, '' );
		return is_string( $stored ) && (bool) preg_match( '/^[a-f0-9]{64}$/D', $stored );
	}

	/**
	 * Revokes external cron access.
	 *
	 * @return true|\WP_Error
	 */
	public function revoke_cron_secret() {
		if ( false === get_option( self::CRON_SECRET_OPTION, false ) || delete_option( self::CRON_SECRET_OPTION ) ) {
			return true;
		}
		return new \WP_Error( 'ahx_dms_mail_cron_secret', __( 'The external mail cron secret could not be revoked.', 'ahx-wp-dms' ) );
	}

	/**
	 * Creates or updates a mailbox while excluding active mail processing.
	 *
	 * @param string               $id Existing identifier or empty for a new mailbox.
	 * @param array<string, mixed> $input Submitted configuration.
	 * @return string|\WP_Error Mailbox identifier.
	 */
	public function save( string $id, array $input ) {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			if ( null !== $this->plugin->mail()->pending() ) {
				return new \WP_Error( 'ahx_dms_mail_pending', __( 'Mail fetch is paused until the previous message has been checked.', 'ahx-wp-dms' ) );
			}
			$mailboxes = $this->all();
			if ( is_wp_error( $mailboxes ) ) {
				return $mailboxes;
			}
			if ( '' !== $id && ! isset( $mailboxes[ $id ] ) ) {
				return new \WP_Error( 'ahx_dms_mailbox_not_found', __( 'The central mailbox was not found.', 'ahx-wp-dms' ) );
			}
			$existing = '' === $id ? array() : $mailboxes[ $id ];
			$clean    = MailboxSettings::validate( $input, $existing );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$unique = $this->check_unique( $clean, '' === $id ? null : $id );
			if ( is_wp_error( $unique ) ) {
				return $unique;
			}
			if ( '' === $id ) {
				$id = wp_generate_uuid4();
				if ( isset( $mailboxes[ $id ] ) ) {
					return new \WP_Error( 'ahx_dms_mailboxes_write', __( 'The central mailbox could not be saved.', 'ahx-wp-dms' ) );
				}
			}
			if ( isset( $mailboxes[ $id ] ) && $mailboxes[ $id ] === $clean ) {
				return $id;
			}
			$mailboxes[ $id ] = $clean;
			if ( ! update_option( self::OPTION, $mailboxes, false ) ) {
				return new \WP_Error( 'ahx_dms_mailboxes_write', __( 'The central mailbox could not be saved.', 'ahx-wp-dms' ) );
			}
			return $id;
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}

	/**
	 * Deletes a mailbox while excluding active mail processing.
	 *
	 * @param string $id Mailbox identifier.
	 * @return true|\WP_Error
	 */
	public function delete( string $id ) {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			if ( null !== $this->plugin->mail()->pending() ) {
				return new \WP_Error( 'ahx_dms_mail_pending', __( 'Mail fetch is paused until the previous message has been checked.', 'ahx-wp-dms' ) );
			}
			$mailboxes = $this->all();
			if ( is_wp_error( $mailboxes ) ) {
				return $mailboxes;
			}
			if ( ! isset( $mailboxes[ $id ] ) ) {
				return new \WP_Error( 'ahx_dms_mailbox_not_found', __( 'The central mailbox was not found.', 'ahx-wp-dms' ) );
			}
			unset( $mailboxes[ $id ] );
			if ( ! update_option( self::OPTION, $mailboxes, false ) ) {
				return new \WP_Error( 'ahx_dms_mailboxes_write', __( 'The central mailbox could not be saved.', 'ahx-wp-dms' ) );
			}
			return true;
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}
}
