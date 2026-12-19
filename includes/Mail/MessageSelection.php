<?php
/**
 * Short-lived, user-bound identifiers for personal mailbox selections.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signs a message identity without exposing mailbox credentials.
 */
final class MessageSelection {

	/**
	 * Creates a selection bound to the current user, session and mailbox.
	 *
	 * @param array<string, mixed> $settings Validated mailbox settings.
	 * @param int                  $uid Message UID.
	 * @param string               $validity Mailbox UIDVALIDITY.
	 * @return string|\WP_Error
	 */
	public static function create( array $settings, int $uid, string $validity ) {
		$payload = wp_json_encode(
			array(
				'user'     => get_current_user_id(),
				'site'     => get_current_blog_id(),
				'session'  => self::session_hash(),
				'mailbox'  => self::mailbox_hash( $settings ),
				'uid'      => $uid,
				'validity' => $validity,
				'expires'  => time() + 600,
			)
		);
		if ( false === $payload ) {
			return self::invalid();
		}
		$encoded = rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe transport of signed JSON.
		return $encoded . '.' . hash_hmac( 'sha256', $encoded, wp_salt( 'nonce' ) );
	}

	/**
	 * Verifies a selection against the current user, session and mailbox.
	 *
	 * @param string               $token Signed selection.
	 * @param array<string, mixed> $settings Validated mailbox settings.
	 * @return array{uid: int, validity: string}|\WP_Error
	 */
	public static function verify( string $token, array $settings ) {
		if ( strlen( $token ) > 1024 || ! preg_match( '/^([A-Za-z0-9_-]+)\.([a-f0-9]{64})$/D', $token, $parts ) ||
			! hash_equals( hash_hmac( 'sha256', $parts[1], wp_salt( 'nonce' ) ), $parts[2] ) ) {
			return self::invalid();
		}
		$json = base64_decode( strtr( $parts[1], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode authenticated URL-safe JSON.
		$data = false === $json ? null : json_decode( $json, true );
		if ( ! is_array( $data ) || ! isset( $data['user'], $data['site'], $data['session'], $data['mailbox'], $data['uid'], $data['validity'], $data['expires'] ) ||
			! is_int( $data['user'] ) || $data['user'] < 1 || get_current_user_id() !== $data['user'] ||
			! is_int( $data['site'] ) || get_current_blog_id() !== $data['site'] ||
			! is_string( $data['session'] ) || ! hash_equals( self::session_hash(), $data['session'] ) ||
			! is_string( $data['mailbox'] ) || ! hash_equals( self::mailbox_hash( $settings ), $data['mailbox'] ) ||
			! is_int( $data['uid'] ) || $data['uid'] < 1 || $data['uid'] > 4294967295 ||
			! is_string( $data['validity'] ) || ! preg_match( '/^[1-9][0-9]{0,9}$/D', $data['validity'] ) ||
			( 10 === strlen( $data['validity'] ) && strcmp( $data['validity'], '4294967295' ) > 0 ) ||
			! is_int( $data['expires'] ) || $data['expires'] < time() ) {
			return self::invalid();
		}
		return array(
			'uid'      => $data['uid'],
			'validity' => $data['validity'],
		);
	}

	/**
	 * Binds a selection to the logged-in session.
	 */
	private static function session_hash(): string {
		return hash_hmac( 'sha256', wp_get_session_token(), wp_salt( 'nonce' ) );
	}

	/**
	 * Binds a selection to the server, account and mailbox folder.
	 *
	 * @param array<string, mixed> $settings Validated mailbox settings.
	 */
	private static function mailbox_hash( array $settings ): string {
		return hash_hmac(
			'sha256',
			serialize( array( $settings['mail_host'], $settings['mail_port'], $settings['mail_encryption'], $settings['mail_username'], $settings['mail_mailbox'] ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Unambiguous encoding of validated settings.
			wp_salt( 'auth' )
		);
	}

	/**
	 * Returns a generic stale-selection error.
	 */
	private static function invalid(): \WP_Error {
		return new \WP_Error( 'ahx_dms_mail_selection_stale', __( 'The selected message cannot be verified. Reload the mailbox and select it again.', 'ahx-wp-dms' ) );
	}
}
