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

	public const DB_VERSION = '1.0.0';

	/**
	 * Returns the full table name for a short table key.
	 *
	 * @param string $table Short name (versions, audit, content, fields).
	 */
	public static function table( string $table ): string {
		global $wpdb;
		return $wpdb->prefix . 'ahx_dms_' . $table;
	}

	/**
	 * Installs or upgrades all custom tables.
	 */
	public function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$versions        = self::table( 'versions' );
		$audit           = self::table( 'audit' );
		$content         = self::table( 'content' );
		$fields          = self::table( 'fields' );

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
		) {$charset_collate};";

		dbDelta( $sql );
		update_option( 'ahx_dms_db_version', self::DB_VERSION, false );
	}

	/**
	 * Drops all custom tables (used by uninstall when opted in).
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( array( 'versions', 'audit', 'content', 'fields' ) as $short ) {
			$table = self::table( $short );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery -- Table names cannot be prepared; uninstall cleanup.
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}
		delete_option( 'ahx_dms_db_version' );
	}
}
