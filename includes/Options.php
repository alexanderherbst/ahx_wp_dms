<?php
/**
 * Plugin settings access with sane defaults and sanitization.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wraps the single ahx_dms_settings option.
 */
final class Options {

	public const OPTION_NAME = 'ahx_dms_settings';

	/**
	 * Cached settings.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	/**
	 * Returns the default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'allowed_types'            => array( 'pdf', 'image', 'office', 'text', 'email' ),
			'max_upload_mb'            => 50,
			'inbox_enabled'            => false,
			'inbox_default_category'   => 0,
			'mail_enabled'             => false,
			'mail_host'                => '',
			'mail_port'                => 993,
			'mail_encryption'          => 'ssl',
			'mail_username'            => '',
			'mail_password_enc'        => '',
			'mail_mailbox'             => 'INBOX',
			'mail_mode'                => 'both',
			'mail_link_original'       => false,
			'mail_deduplicate'         => false,
			'mail_after'               => 'mark_seen',
			'retention_default_years'  => 0,
			'store_ip_in_audit'        => false,
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Returns all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION_NAME, array() );
			$stored      = is_array( $stored ) ? $stored : array();
			$this->cache = array_merge( self::defaults(), $stored );
		}
		return $this->cache;
	}

	/**
	 * Reloads settings after acquiring a lock shared with settings writers.
	 *
	 * @return array<string, mixed>
	 */
	public function refresh(): array {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_NAME, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
		$this->cache = null;
		return $this->all();
	}

	/**
	 * Returns a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $fallback Fallback when the key is unknown.
	 * @return mixed
	 */
	public function get( string $key, $fallback = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Persists a sanitized partial update.
	 *
	 * @param array<string, mixed> $values New values (subset of keys).
	 * @return bool Whether the requested settings were saved or already present.
	 */
	public function update( array $values ): bool {
		$current = $this->all();
		$merged  = array_merge( $current, $this->sanitize( $values ) );
		if ( $current === $merged ) {
			return true;
		}
		if ( ! update_option( self::OPTION_NAME, $merged, false ) ) {
			$this->refresh();
			return false;
		}
		$this->cache = $merged;
		return true;
	}

	/**
	 * Sanitizes a settings array; unknown keys are dropped.
	 *
	 * @param array<string, mixed> $values Raw values.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $values ): array {
		$defaults = self::defaults();
		$clean    = array();
		foreach ( $values as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			switch ( $key ) {
				case 'allowed_types':
					$valid         = array( 'pdf', 'image', 'office', 'text', 'email', 'archive' );
					$clean[ $key ] = array_values( array_intersect( $valid, array_map( 'sanitize_key', (array) $value ) ) );
					break;
				case 'max_upload_mb':
					$clean[ $key ] = max( 1, min( 1024, absint( $value ) ) );
					break;
				case 'mail_port':
					$clean[ $key ] = max( 1, min( 65535, absint( $value ) ) );
					break;
				case 'inbox_default_category':
				case 'retention_default_years':
					$clean[ $key ] = absint( $value );
					break;
				case 'inbox_enabled':
				case 'mail_enabled':
				case 'mail_link_original':
				case 'mail_deduplicate':
				case 'store_ip_in_audit':
				case 'delete_data_on_uninstall':
					$clean[ $key ] = (bool) $value;
					break;
				case 'mail_encryption':
					$clean[ $key ] = in_array( $value, array( 'ssl', 'tls', 'none' ), true ) ? $value : 'ssl';
					break;
				case 'mail_mode':
					$clean[ $key ] = in_array( $value, array( 'attachments', 'eml', 'both' ), true ) ? $value : 'both';
					break;
				case 'mail_after':
					$clean[ $key ] = in_array( $value, array( 'mark_seen', 'delete' ), true ) ? $value : 'mark_seen';
					break;
				case 'mail_password_enc':
					$clean[ $key ] = (string) $value;
					break;
				default:
					$clean[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $clean;
	}
}
