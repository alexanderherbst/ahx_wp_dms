<?php
/**
 * Symmetric encryption for stored secrets (libsodium).
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encrypts/decrypts small secrets (e.g. the mail password) with a key
 * derived from the WordPress auth salts. Secrets never leave the site.
 */
final class SecretBox {

	/**
	 * Whether sodium is available.
	 */
	public static function available(): bool {
		return function_exists( 'sodium_crypto_secretbox' );
	}

	/**
	 * Derives the site-specific 32-byte key.
	 */
	private static function key(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . '|ahx_dms_secretbox', true );
	}

	/**
	 * Encrypts a secret. Returns a base64 string (nonce + ciphertext).
	 *
	 * @param string $plaintext Secret to encrypt.
	 * @return string Encrypted value, '' when unavailable or empty input.
	 */
	public static function encrypt( string $plaintext ): string {
		if ( '' === $plaintext || ! self::available() ) {
			return '';
		}
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plaintext, $nonce, self::key() );
		return base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary-safe storage encoding, not obfuscation.
	}

	/**
	 * Decrypts a stored secret.
	 *
	 * @param string $encrypted Base64 value from encrypt().
	 * @return string Plaintext, '' on failure.
	 */
	public static function decrypt( string $encrypted ): string {
		if ( '' === $encrypted || ! self::available() ) {
			return '';
		}
		$raw = base64_decode( $encrypted, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary-safe storage decoding.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, self::key() );
		} catch ( \SodiumException $e ) {
			return '';
		}
		return false === $plain ? '' : $plain;
	}
}
