<?php
/**
 * Database schema installation and migration.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades the plugin's custom tables via dbDelta().
 */
final class Schema {

	public const DB_VERSION = '1.1.1';

	/**
	 * Returns the full table name for a short table key.
	 *
	 * @param string $table Short table name.
	 */
	public static function table( string $table ): string {
		global $wpdb;
		return $wpdb->prefix . 'ahx_dms_' . $table;
	}

	/**
	 * Installs or upgrades all custom tables.
	 *
	 * @return bool Whether the required tables and schema version are available.
	 */
	public function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$versions        = self::table( 'versions' );
		$audit           = self::table( 'audit' );
		$content         = self::table( 'content' );
		$fields          = self::table( 'fields' );
		$mail_receipts   = self::table( 'mail_receipts' );

		$sql = "CREATE TABLE {$versions} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			document_id BIGINT(20) UNSIGNED NOT NULL,
			version_no INT(10) UNSIGNED NOT NULL DEFAULT 1,
			file_path VARCHAR(255) NOT NULL,
			original_filename VARCHAR(255) NOT NULL,
			mime_type VARCHAR(127) NOT NULL,
			file_size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			sha256 CHAR(64) NOT NULL DEFAULT '',
			index_status VARCHAR(20) NOT NULL DEFAULT 'pending',
			created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY document_id (document_id),
			KEY index_status (index_status),
			KEY sha256 (sha256)
		) {$charset_collate};
		CREATE TABLE {$audit} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			document_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			version_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			action VARCHAR(50) NOT NULL,
			details LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY document_id (document_id),
			KEY action (action),
			KEY user_id (user_id),
			KEY created_at (created_at)
		) {$charset_collate};
		CREATE TABLE {$content} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			document_id BIGINT(20) UNSIGNED NOT NULL,
			version_id BIGINT(20) UNSIGNED NOT NULL,
			content LONGTEXT NULL,
			extracted_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY version_id (version_id),
			KEY document_id (document_id),
			FULLTEXT KEY content (content)
		) {$charset_collate};
		CREATE TABLE {$fields} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			field_key VARCHAR(64) NOT NULL,
			label VARCHAR(190) NOT NULL,
			field_type VARCHAR(20) NOT NULL DEFAULT 'text',
			field_options LONGTEXT NULL,
			sort_order INT(10) UNSIGNED NOT NULL DEFAULT 0,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			PRIMARY KEY  (id),
			UNIQUE KEY field_key (field_key)
		) {$charset_collate};
		CREATE TABLE {$mail_receipts} (
			message_hash CHAR(64) NOT NULL,
			mailbox_hash CHAR(64) NOT NULL,
			owner_id BIGINT(20) UNSIGNED NOT NULL,
			uid BIGINT(20) UNSIGNED NOT NULL,
			uidvalidity VARCHAR(10) NOT NULL,
			claim_token CHAR(36) NOT NULL,
			state VARCHAR(16) NOT NULL,
			created_at DATETIME NOT NULL,
			completed_at DATETIME NULL,
			PRIMARY KEY  (message_hash),
			KEY owner_id (owner_id),
			KEY mailbox_hash (mailbox_hash)
		) {$charset_collate};";

		dbDelta( $sql );
		if ( ! self::tables_ready() ) {
			error_log( '[ahx_wp_dms] Database upgrade failed: a required table, column or unique key is unavailable.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Activation and migrations can run without an interactive notice.
			return false;
		}
		update_option( 'ahx_dms_db_version', self::DB_VERSION, false );
		return self::DB_VERSION === get_option( 'ahx_dms_db_version', '' );
	}

	/**
	 * Verifies required columns and unique keys before recording a migration.
	 */
	private static function tables_ready(): bool {
		$tables = array(
			'versions' => array(
				'columns' => 'id, document_id, version_no, file_path, original_filename, mime_type, file_size, sha256, index_status, created_by, created_at',
				'keys'    => array( 'PRIMARY' => 'id' ),
			),
			'audit'    => array(
				'columns' => 'id, document_id, version_id, user_id, action, details, created_at',
				'keys'    => array( 'PRIMARY' => 'id' ),
			),
			'content'  => array(
				'columns' => 'id, document_id, version_id, content, extracted_at',
				'keys'    => array(
					'PRIMARY'    => 'id',
					'version_id' => 'version_id',
				),
			),
			'fields'   => array(
				'columns' => 'id, field_key, label, field_type, field_options, sort_order, is_active',
				'keys'    => array(
					'PRIMARY'   => 'id',
					'field_key' => 'field_key',
				),
			),
		);
		foreach ( $tables as $short => $definition ) {
			$table = self::table( $short );
			if ( ! self::columns_ready( $table, $definition['columns'] ) ) {
				return false;
			}
			foreach ( $definition['keys'] as $name => $column ) {
				if ( ! self::unique_key_ready( $table, $name, $column ) ) {
					return false;
				}
			}
		}
		return self::mail_receipts_ready();
	}

	/**
	 * Checks the reservation table's columns and complete, unique primary key.
	 */
	public static function mail_receipts_ready(): bool {
		$table = self::table( 'mail_receipts' );
		return self::unique_key_ready( $table, 'PRIMARY', 'message_hash' )
			&& self::columns_ready( $table, 'message_hash, mailbox_hash, owner_id, uid, uidvalidity, claim_token, state, created_at, completed_at' );
	}

	/**
	 * Checks a required single-column unique key without accepting prefixes.
	 *
	 * @param string $table Plugin table.
	 * @param string $name Key name.
	 * @param string $column Required key column.
	 */
	private static function unique_key_ready( string $table, string $name, string $column ): bool {
		global $wpdb;
		$suppression = $wpdb->suppress_errors( true );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed plugin table and prepared index name.
			$keys = $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM {$table} WHERE Key_name = %s", $name ), ARRAY_A );
			return '' === $wpdb->last_error && is_array( $keys ) && 1 === count( $keys )
				&& $column === $keys[0]['Column_name'] && '0' === (string) $keys[0]['Non_unique'] && null === $keys[0]['Sub_part'];
		} finally {
			$wpdb->suppress_errors( $suppression );
		}
	}

	/**
	 * Checks fixed, internal column names without retrieving table data.
	 *
	 * @param string $table Plugin table.
	 * @param string $columns Required column list.
	 */
	private static function columns_ready( string $table, string $columns ): bool {
		global $wpdb;
		$suppression = $wpdb->suppress_errors( true );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and columns are fixed internally.
			$result = $wpdb->get_results( "SELECT {$columns} FROM {$table} LIMIT 0", ARRAY_A );
			return '' === $wpdb->last_error && is_array( $result );
		} finally {
			$wpdb->suppress_errors( $suppression );
		}
	}

	/**
	 * Drops all custom tables (used by uninstall when opted in).
	 *
	 * @return bool Whether all tables were removed.
	 */
	public static function drop(): bool {
		global $wpdb;
		foreach ( array( 'versions', 'audit', 'content', 'fields', 'mail_receipts' ) as $short ) {
			$table = self::table( $short );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- Table names cannot be prepared; uninstall cleanup.
			if ( false === $wpdb->query( "DROP TABLE IF EXISTS {$table}" ) ) {
				return false;
			}
		}
		delete_option( 'ahx_dms_db_version' );
		return true;
	}
}
