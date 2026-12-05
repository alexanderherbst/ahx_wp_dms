<?php
/**
 * Uninstall handler for AHX DMS.
 *
 * Data is only removed when the site owner explicitly enabled the
 * "delete data on uninstall" setting. Otherwise all documents, tables
 * and options are preserved.
 *
 * @package AHX\DMS
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$ahx_dms_settings = get_option( 'ahx_dms_settings', array() );
if ( empty( $ahx_dms_settings['delete_data_on_uninstall'] ) ) {
	return;
}

require_once __DIR__ . '/includes/Autoloader.php';
if ( ! defined( 'AHX_DMS_DIR' ) ) {
	define( 'AHX_DMS_DIR', plugin_dir_path( __FILE__ ) );
}
\AHX\DMS\Autoloader::register();

global $wpdb;

// Delete all DMS documents (bypasses retention guard deliberately: explicit opt-in).
$ahx_dms_post_ids = get_posts(
	array(
		'post_type'      => 'ahx_dms_doc',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $ahx_dms_post_ids as $ahx_dms_post_id ) {
	wp_delete_post( $ahx_dms_post_id, true );
}

// Delete taxonomy terms.
foreach ( array( 'ahx_dms_category', 'ahx_dms_tag', 'ahx_dms_correspondent' ) as $ahx_dms_tax ) {
	$ahx_dms_terms = get_terms(
		array(
			'taxonomy'   => $ahx_dms_tax,
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	if ( is_array( $ahx_dms_terms ) ) {
		foreach ( $ahx_dms_terms as $ahx_dms_term_id ) {
			wp_delete_term( (int) $ahx_dms_term_id, $ahx_dms_tax );
		}
	}
}

// Drop custom tables.
\AHX\DMS\Database\Schema::drop();

// Remove roles and capabilities.
\AHX\DMS\Security\Capabilities::uninstall();

// Remove stored files.
$ahx_dms_uploads = wp_upload_dir( null, false );
if ( empty( $ahx_dms_uploads['error'] ) ) {
	$ahx_dms_base = trailingslashit( $ahx_dms_uploads['basedir'] ) . 'ahx-dms';
	if ( is_dir( $ahx_dms_base ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;
		if ( WP_Filesystem() && $wp_filesystem ) {
			$wp_filesystem->rmdir( $ahx_dms_base, true );
		}
	}
}

// Remove options and transients.
delete_option( 'ahx_dms_settings' );
delete_option( 'ahx_dms_db_version' );
delete_option( 'ahx_dms_retention_review' );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cleanup of plugin transients on uninstall.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_ahx\\_dms\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ahx\\_dms\\_%'" );
