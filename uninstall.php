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

if ( ! defined( 'AHX_DMS_UNINSTALLING' ) ) {
	define( 'AHX_DMS_UNINSTALLING', true );
}

require_once __DIR__ . '/includes/Autoloader.php';
if ( ! defined( 'AHX_DMS_DIR' ) ) {
	define( 'AHX_DMS_DIR', plugin_dir_path( __FILE__ ) );
}
\AHX\DMS\Autoloader::register();

global $wpdb;

$ahx_dms_taxonomies     = array( 'ahx_dms_category', 'ahx_dms_tag', 'ahx_dms_correspondent', 'ahx_dms_folder' );
$ahx_dms_register_types = ! post_type_exists( \AHX\DMS\Domain\PostTypes::POST_TYPE );
foreach ( $ahx_dms_taxonomies as $ahx_dms_taxonomy ) {
	if ( ! taxonomy_exists( $ahx_dms_taxonomy ) ) {
		$ahx_dms_register_types = true;
		break;
	}
}
if ( $ahx_dms_register_types ) {
	( new \AHX\DMS\Domain\PostTypes() )->register();
}

// Personal mailbox data is stored in shared user meta, scoped by site ID.
$ahx_dms_personal_key   = \AHX\DMS\Mail\PersonalMailbox::meta_key( get_current_blog_id() );
$ahx_dms_personal_count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s", $ahx_dms_personal_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Count site-specific metadata before deleting it.
if ( '' !== $wpdb->last_error || null === $ahx_dms_personal_count ) {
	error_log( '[ahx_wp_dms] Uninstall stopped: personal mailbox data could not be checked.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Uninstall has no interactive notice channel.
	return;
}
if ( (int) $ahx_dms_personal_count > 0 && ! delete_metadata( 'user', 0, $ahx_dms_personal_key, '', true ) ) {
	error_log( '[ahx_wp_dms] Uninstall stopped: personal mailbox data could not be removed.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Uninstall has no interactive notice channel.
	return;
}

// Delete only registered files, never an arbitrary configured directory.
$ahx_dms_table   = \AHX\DMS\Database\Schema::table( 'versions' );
$ahx_dms_paths   = $wpdb->get_col( "SELECT file_path FROM {$ahx_dms_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name comes from Schema.
$ahx_dms_storage = new \AHX\DMS\Storage\FileStorage();
if ( '' !== $wpdb->last_error || ! is_array( $ahx_dms_paths ) ) {
	error_log( '[ahx_wp_dms] Uninstall stopped: document paths could not be read.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Uninstall has no interactive notice channel.
	return;
}
foreach ( $ahx_dms_paths as $ahx_dms_path ) {
	$ahx_dms_absolute = $ahx_dms_storage->absolute_path( (string) $ahx_dms_path );
	if ( is_wp_error( $ahx_dms_absolute ) || ( file_exists( $ahx_dms_absolute ) && ! $ahx_dms_storage->delete( (string) $ahx_dms_path ) ) ) {
		error_log( '[ahx_wp_dms] Uninstall stopped: a document file could not be removed.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Uninstall has no interactive notice channel.
		return;
	}
}

// Delete all DMS documents (bypasses retention guard deliberately: explicit opt-in).
$ahx_dms_post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", \AHX\DMS\Domain\PostTypes::POST_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Include every status, including trash and unregistered statuses.
if ( '' !== $wpdb->last_error || ! is_array( $ahx_dms_post_ids ) ) {
	error_log( '[ahx_wp_dms] Uninstall stopped: documents could not be read.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Uninstall has no interactive notice channel.
	return;
}
foreach ( $ahx_dms_post_ids as $ahx_dms_post_id ) {
	if ( ! wp_delete_post( (int) $ahx_dms_post_id, true ) ) {
		error_log( '[ahx_wp_dms] Uninstall stopped: a document could not be removed.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Uninstall has no interactive notice channel.
		return;
	}
}

// Delete taxonomy terms.
foreach ( $ahx_dms_taxonomies as $ahx_dms_tax ) {
	$ahx_dms_terms = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $ahx_dms_tax ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Include empty terms and detect database failures.
	if ( '' !== $wpdb->last_error || ! is_array( $ahx_dms_terms ) ) {
		error_log( '[ahx_wp_dms] Uninstall stopped: taxonomy terms could not be read.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Uninstall has no interactive notice channel.
		return;
	}
	foreach ( $ahx_dms_terms as $ahx_dms_term_id ) {
		$ahx_dms_deleted = wp_delete_term( (int) $ahx_dms_term_id, $ahx_dms_tax );
		if ( is_wp_error( $ahx_dms_deleted ) || ! $ahx_dms_deleted ) {
			error_log( '[ahx_wp_dms] Uninstall stopped: a taxonomy term could not be removed.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Uninstall has no interactive notice channel.
			return;
		}
	}
}

// Drop custom tables.
if ( ! \AHX\DMS\Database\Schema::drop() ) {
	error_log( '[ahx_wp_dms] Uninstall stopped: a plugin table could not be removed.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Uninstall has no interactive notice channel.
	return;
}

// Remove roles and capabilities.
\AHX\DMS\Security\Capabilities::uninstall();

// Remove options and transients.
delete_option( 'ahx_dms_settings' );
delete_option( \AHX\DMS\Domain\DocumentTypes::OPTION );
delete_option( \AHX\DMS\Mail\CentralMailboxes::OPTION );
delete_option( \AHX\DMS\Mail\CentralMailboxes::CRON_SECRET_OPTION );
delete_option( \AHX\DMS\Setup\Cron::MAIL_STATUS_OPTION );
delete_option( \AHX\DMS\Indexing\IndexService::CURSOR_OPTION );
delete_option( \AHX\DMS\Storage\FileStorage::LOCATION_OPTION );
delete_option( 'ahx_dms_db_version' );
delete_option( 'ahx_dms_retention_review' );
delete_option( \AHX\DMS\Mail\MailFetcher::PENDING_OPTION );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cleanup of plugin transients on uninstall.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_ahx\\_dms\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ahx\\_dms\\_%'" );
