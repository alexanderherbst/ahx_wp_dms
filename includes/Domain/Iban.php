<?php
/**
 * Local IBAN structure and checksum validation.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Iban {
	/**
	 * Normalizes an IBAN without discarding unexpected characters.
	 */
	public static function normalize( string $value ): string {
		return strtoupper( (string) preg_replace( '/[ \t\r\n]+/', '', $value ) );
	}

	/**
	 * Checks the ISO structure and MOD-97 checksum, not national account rules.
	 */
	public static function is_valid( string $value ): bool {
		if ( 1 !== preg_match( '/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/D', $value ) ) {
			return false;
		}
		$check_digits = (int) substr( $value, 2, 2 );
		if ( $check_digits < 2 || $check_digits > 98 ) {
			return false;
		}
		$rearranged = substr( $value, 4 ) . substr( $value, 0, 4 );
		$remainder  = 0;
		foreach ( str_split( $rearranged ) as $character ) {
			$digits = ctype_digit( $character ) ? $character : (string) ( ord( $character ) - 55 );
			foreach ( str_split( $digits ) as $digit ) {
				$remainder = ( $remainder * 10 + (int) $digit ) % 97;
			}
		}
		return 1 === $remainder;
	}
}
