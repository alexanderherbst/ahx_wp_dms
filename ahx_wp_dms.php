<?php
/**
 * Plugin Name:       AHX DMS
 * Description:       Document management system for capturing, indexing, storing and archiving documents.
 * Version:           v1.3.0
 * Requires at least: 7.0
 * Requires PHP:      8.3
 * Author:            Alexander Herbst
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ahx-wp-dms
 * Domain Path:       /languages
 *
 * @package AHX\DMS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AHX_DMS_VERSION', 'v1.3.0' );
define( 'AHX_DMS_FILE', __FILE__ );
define( 'AHX_DMS_DIR', plugin_dir_path( __FILE__ ) );
define( 'AHX_DMS_URL', plugin_dir_url( __FILE__ ) );
define( 'AHX_DMS_SLUG', 'ahx-wp-dms' );

require_once AHX_DMS_DIR . 'includes/Autoloader.php';
\AHX\DMS\Autoloader::register();

register_activation_hook( __FILE__, array( \AHX\DMS\Setup\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \AHX\DMS\Setup\Deactivator::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \AHX\DMS\Plugin::class, 'instance' ), 5 );
