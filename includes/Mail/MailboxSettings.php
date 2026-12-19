<?php
/**
 * Validates and prepares mailbox settings.
 *
 * Validation shared by central and personal mailbox settings.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

use AHX\DMS\Security\SecretBox;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates mailbox settings and encrypts newly supplied passwords.
 */
final class MailboxSettings {
	/**
	 * Checks whether a server address can be used as an IMAP socket host.
	 *
	 * @param string $host Hostname, IPv4 address or bracketed IPv6 address.
	 */
	public static function valid_host( string $host ): bool {
		$ipv6 = preg_match( '/^\[([^\]]+)\]$/D', $host, $matches ) && filter_var( $matches[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 );
		$hostname = strlen( $host ) <= 253 && preg_match( '/^(?=.{1,253}$)[a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9])?$/D', $host ) && ! str_contains( $host, '..' );
		return (bool) ( $ipv6 || $hostname );
	}

	/**
	 * Identifies changes that must not reuse an existing mailbox password.
	 *
	 * @param array<string, mixed> $existing Saved settings.
	 * @param array<string, mixed> $settings Proposed settings.
	 */
	public static function connection_changed( array $existing, array $settings ): bool {
		foreach ( array( 'mail_host', 'mail_encryption', 'mail_username' ) as $key ) {
			if ( ! isset( $existing[ $key ], $settings[ $key ] ) || $existing[ $key ] !== $settings[ $key ] ) {
				return true;
			}
		}
		$old_port = $existing['mail_port'] ?? null;
		$new_port = $settings['mail_port'] ?? null;
		if ( ( ! is_int( $old_port ) && ! is_string( $old_port ) ) || ( ! is_int( $new_port ) && ! is_string( $new_port ) ) ||
			! preg_match( '/^[0-9]{1,5}$/D', (string) $old_port ) || ! preg_match( '/^[0-9]{1,5}$/D', (string) $new_port ) ) {
			return true;
		}
		return (int) $old_port !== (int) $new_port;
	}

	/**
	 * Safely prepares the original mailbox credentials for an admin settings save.
	 *
	 * @param array<string, mixed> $settings Sanitized proposed settings.
	 * @param array<string, mixed> $existing Current settings under the mail lock.
	 * @param string               $password New password, or empty to keep the current one.
	 * @param bool                 $clear_password Explicitly remove the stored password.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function prepare_original( array $settings, array $existing, string $password, bool $clear_password ) {
		$old_secret = $existing['mail_password_enc'] ?? '';
		if ( ! is_string( $old_secret ) || preg_match( '/[\x00\r\n]/', $password ) ) {
			return new \WP_Error( 'ahx_dms_mailbox_input', __( 'Please check the mailbox settings.', 'ahx-wp-dms' ) );
		}
		if ( $clear_password && ( '' !== $password || ! empty( $settings['mail_enabled'] ) ) ) {
			return new \WP_Error( 'ahx_dms_mailbox_clear_password', __( 'Disable automatic mail fetch and leave the password empty before removing the stored password.', 'ahx-wp-dms' ) );
		}
		if ( $clear_password ) {
			$settings['mail_password_enc'] = '';
		} elseif ( '' === $password && '' !== $old_secret && self::connection_changed( $existing, $settings ) ) {
			return new \WP_Error( 'ahx_dms_mailbox_password_required', __( 'Enter the password again when changing the server, port, encryption or username.', 'ahx-wp-dms' ) );
		} elseif ( '' !== $password ) {
			$encrypted = SecretBox::encrypt( $password );
			if ( '' === $encrypted || $password !== SecretBox::decrypt( $encrypted ) ) {
				return new \WP_Error( 'ahx_dms_mailbox_secret', __( 'Mailbox passwords cannot be stored securely.', 'ahx-wp-dms' ) );
			}
			$settings['mail_password_enc'] = $encrypted;
		}
		if ( ! empty( $settings['mail_enabled'] ) &&
			( ! self::valid_host( $settings['mail_host'] ) || '' === $settings['mail_username'] || '' === $settings['mail_mailbox'] ||
				'' === SecretBox::decrypt( $settings['mail_password_enc'] ?? $old_secret ) ) ) {
			return new \WP_Error( 'ahx_dms_mail_config', __( 'The mailbox is not fully configured.', 'ahx-wp-dms' ) );
		}
		return $settings;
	}

	/**
	 * Validates and prepares mailbox settings.
	 *
	 * @param array<string, mixed> $input Submitted settings.
	 * @param array<string, mixed> $existing Previous settings.
	 * @param bool                 $personal Whether the mailbox is personal.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function validate( array $input, array $existing, bool $personal = false ) {
		$error = new \WP_Error( 'ahx_dms_mailbox_input', __( 'Please check the mailbox settings.', 'ahx-wp-dms' ) );
		foreach ( array( 'name', 'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_password', 'mail_mailbox', 'mail_mode', 'mail_after' ) as $key ) {
			if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
				return $error;
			}
		}
		if ( isset( $input['mail_enabled'] ) && ( ! is_string( $input['mail_enabled'] ) || ! in_array( $input['mail_enabled'], array( '0', '1' ), true ) ) ) {
			return $error;
		}
		if ( isset( $input['mail_link_original'] ) && ( ! is_string( $input['mail_link_original'] ) || ! in_array( $input['mail_link_original'], array( '0', '1' ), true ) ) ) {
			return $error;
		}
		$host     = trim( $input['mail_host'] );
		$name     = sanitize_text_field( $input['name'] );
		$user     = $input['mail_username'];
		$password = $input['mail_password'];
		$mailbox  = $input['mail_mailbox'];
		$port     = $input['mail_port'];
		$move_to  = isset( $input['mail_move_to'] ) && is_string( $input['mail_move_to'] ) ? trim( $input['mail_move_to'] ) : ( isset( $existing['mail_move_to'] ) && is_string( $existing['mail_move_to'] ) ? $existing['mail_move_to'] : '' );
		$after    = $personal ? array( 'unchanged', 'mark_seen', 'delete' ) : array( 'mark_seen', 'delete', 'move' );
		if ( '' === $name || strlen( $name ) > 190 || ! self::valid_host( $host ) ||
			'' === $user || '' === $mailbox || preg_match( '/[\x00\r\n]/', $user . $password . $mailbox ) ||
			! preg_match( '/^[0-9]{1,5}$/D', $port ) || (int) $port < 1 || (int) $port > 65535 ||
			! in_array( $input['mail_encryption'], array( 'ssl', 'tls' ), true ) ||
			! in_array( $input['mail_mode'], $personal ? array( 'attachments', 'both' ) : array( 'eml', 'attachments', 'both' ), true ) ||
			( isset( $input['mail_move_to'] ) && ! is_string( $input['mail_move_to'] ) ) ||
			strlen( $move_to ) > 255 || preg_match( '/[^\x20-\x7e]/', $move_to ) ||
			( 'move' === $input['mail_after'] && ( '' === $move_to || 0 === strcasecmp( $move_to, $mailbox ) ) ) ||
			! in_array( $input['mail_after'], $after, true ) ) {
			return $error;
		}
		if ( ! SecretBox::available() ) {
			return new \WP_Error( 'ahx_dms_mailbox_secret', __( 'Mailbox passwords cannot be stored securely.', 'ahx-wp-dms' ) );
		}
		if ( '' === $password && array() !== $existing && self::connection_changed(
			$existing,
			array( 'mail_host' => $host, 'mail_port' => (int) $port, 'mail_encryption' => $input['mail_encryption'], 'mail_username' => $user )
		) ) {
			return new \WP_Error( 'ahx_dms_mailbox_password_required', __( 'Enter the password again when changing the server, port, encryption or username.', 'ahx-wp-dms' ) );
		}
		$encrypted = '' === $password ? (string) ( $existing['mail_password_enc'] ?? '' ) : SecretBox::encrypt( $password );
		if ( '' === $encrypted || '' === SecretBox::decrypt( $encrypted ) ) {
			return new \WP_Error( 'ahx_dms_mailbox_secret', __( 'Mailbox passwords cannot be stored securely.', 'ahx-wp-dms' ) );
		}
		$settings = array(
			'name'              => $name,
			'mail_enabled'      => ! $personal && isset( $input['mail_enabled'] ) && '1' === $input['mail_enabled'],
			'mail_host'         => $host,
			'mail_port'         => (int) $port,
			'mail_encryption'   => $input['mail_encryption'],
			'mail_username'     => $user,
			'mail_password_enc' => $encrypted,
			'mail_mailbox'      => $mailbox,
			'mail_mode'         => $input['mail_mode'],
			'mail_after'        => $input['mail_after'],
		);
		if ( ! $personal ) {
			$settings['mail_move_to'] = $move_to;
			$settings['mail_link_original'] = isset( $input['mail_link_original'] ) && '1' === $input['mail_link_original'];
		}
		return $settings;
	}
}
