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
		( new Schema() )->install();
		Capabilities::install();
		( new FileStorage() )->prepare();

		if ( false === get_option( Options::OPTION_NAME, false ) ) {
			add_option( Options::OPTION_NAME, Options::defaults(), '', false );
		}

		Cron::schedule_events();
	}
}
