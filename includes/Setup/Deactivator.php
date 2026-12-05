<?php
/**
 * Plugin deactivation routine.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Setup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs once on plugin deactivation.
 */
final class Deactivator {

	/**
	 * Clears all scheduled cron events. Data is kept.
	 */
	public static function deactivate(): void {
		Cron::unschedule_events();
	}
}
