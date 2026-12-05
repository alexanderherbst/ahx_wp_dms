<?php
/**
 * Transient-based rate limiter for write endpoints.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Simple fixed-window rate limiting keyed by user (or IP for guests).
 */
final class RateLimiter {

	/**
	 * Checks and consumes one request slot.
	 *
	 * @param string $action Logical action key (e.g. 'upload').
	 * @param int    $limit  Allowed requests per window.
	 * @param int    $window Window length in seconds.
	 * @return bool True when the request is allowed.
	 */
	public function allow( string $action, int $limit = 60, int $window = 300 ): bool {
		$key   = 'ahx_dms_rl_' . md5( $action . '|' . $this->client_key() );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		if ( 0 === $count ) {
			set_transient( $key, 1, $window );
		} else {
			set_transient( $key, $count + 1, $window );
		}
		return true;
	}

	/**
	 * Identifies the client: user id for logged-in users, hashed IP otherwise.
	 */
	private function client_key(): string {
		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			return 'u' . $user_id;
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		return 'ip' . md5( $ip . wp_salt( 'nonce' ) );
	}
}
