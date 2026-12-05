<?php
/**
 * Cron scheduling and dispatch.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Setup;

use AHX\DMS\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers cron hooks, custom schedules and event dispatching.
 */
final class Cron {

	public const HOOK_INDEX     = 'ahx_dms_cron_index';
	public const HOOK_INBOX     = 'ahx_dms_cron_inbox';
	public const HOOK_RETENTION = 'ahx_dms_cron_retention';
	public const HOOK_MAIL      = 'ahx_dms_cron_mail';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers schedule filter and cron callbacks.
	 */
	public function register_hooks(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- 5 minutes is intentional for queue processing.
		add_action( self::HOOK_INDEX, array( $this, 'run_index' ) );
		add_action( self::HOOK_INBOX, array( $this, 'run_inbox' ) );
		add_action( self::HOOK_RETENTION, array( $this, 'run_retention' ) );
		add_action( self::HOOK_MAIL, array( $this, 'run_mail' ) );
	}

	/**
	 * Adds the plugin's custom cron intervals.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_schedules( array $schedules ): array {
		if ( ! isset( $schedules['ahx_dms_five_minutes'] ) ) {
			$schedules['ahx_dms_five_minutes'] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every five minutes (AHX DMS)', 'ahx-wp-dms' ),
			);
		}
		if ( ! isset( $schedules['ahx_dms_fifteen_minutes'] ) ) {
			$schedules['ahx_dms_fifteen_minutes'] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every fifteen minutes (AHX DMS)', 'ahx-wp-dms' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedules all recurring events (activation).
	 */
	public static function schedule_events(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Needed during activation before register_hooks runs.
		$events = array(
			self::HOOK_INDEX     => 'ahx_dms_five_minutes',
			self::HOOK_INBOX     => 'ahx_dms_five_minutes',
			self::HOOK_MAIL      => 'ahx_dms_fifteen_minutes',
			self::HOOK_RETENTION => 'daily',
		);
		foreach ( $events as $hook => $recurrence ) {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + MINUTE_IN_SECONDS, $recurrence, $hook );
			}
		}
	}

	/**
	 * Removes all recurring events (deactivation).
	 */
	public static function unschedule_events(): void {
		foreach ( array( self::HOOK_INDEX, self::HOOK_INBOX, self::HOOK_RETENTION, self::HOOK_MAIL ) as $hook ) {
			$timestamp = wp_next_scheduled( $hook );
			while ( false !== $timestamp ) {
				wp_unschedule_event( $timestamp, $hook );
				$timestamp = wp_next_scheduled( $hook );
			}
		}
	}

	/**
	 * Processes the text extraction queue.
	 */
	public function run_index(): void {
		$this->plugin->index()->process_queue();
	}

	/**
	 * Imports files from the watched inbox directory.
	 */
	public function run_inbox(): void {
		if ( $this->plugin->options()->get( 'inbox_enabled' ) ) {
			$this->plugin->inbox()->run();
		}
	}

	/**
	 * Reviews retention deadlines.
	 */
	public function run_retention(): void {
		$this->plugin->retention()->run_daily_check();
	}

	/**
	 * Fetches documents from the configured mailbox.
	 */
	public function run_mail(): void {
		if ( $this->plugin->options()->get( 'mail_enabled' ) ) {
			$this->plugin->mail()->run();
		}
	}
}
