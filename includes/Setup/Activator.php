<?php
/**
 * Plugin activation routine.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Setup;

use AHX\DMS\Database\Schema;
use AHX\DMS\Options;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Storage\FileStorage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs once on plugin activation.
 */
final class Activator {

	/**
	 * Creates tables, roles, storage directories and cron events.
	 */
	public static function activate(): void {
		if ( ! ( new Schema() )->install() ) {
			wp_die( esc_html__( 'AHX DMS could not update its database tables. Check the database permissions and server logs.', 'ahx-wp-dms' ) );
		}
		Capabilities::install();
		$storage = ( new FileStorage() )->prepare();
		if ( is_wp_error( $storage ) ) {
			wp_die( esc_html( $storage->get_error_message() ) );
		}

		if ( false === get_option( Options::OPTION_NAME, false ) ) {
			add_option( Options::OPTION_NAME, Options::defaults(), '', false );
		}

		Cron::schedule_events();
	}
}
