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
	public const MAIL_STATUS_OPTION = 'ahx_dms_mail_cron_status';
	public const MAIL_STATUS_STALE_SECONDS = 3600;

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
	 * Fetches messages from enabled central mailboxes.
	 *
	 * @return array{mailboxes:int,fetched:int,documents:int,failed:int,unprotected:int,observed_mailboxes:int,unseen_at_start:int}|\WP_Error
	 */
	public function run_mail() {
		$lock = $this->plugin->storage()->lock( LOCK_EX, 'mail-cron' );
		if ( is_wp_error( $lock ) ) {
			$this->log_mail_failure( 'Scheduled central mailbox run could not acquire its run lock: ' . sanitize_key( $lock->get_error_code() ) );
			return $lock;
		}
		try {
			$started = time();
			$status = array(
				'state'       => 'running',
				'started_at'  => $started,
				'finished_at' => 0,
				'mailboxes'   => 0,
				'fetched'     => 0,
				'documents'   => 0,
				'failed'      => 0,
				'unprotected' => 0,
				'observed_mailboxes' => 0,
				'unseen_at_start' => 0,
			);
			if ( ! $this->write_mail_status( $status ) ) {
				$this->log_mail_failure( 'Scheduled central mailbox run could not record its start.' );
				return new \WP_Error( 'ahx_dms_mail_cron_status_write', __( 'The scheduled mail run status could not be saved.', 'ahx-wp-dms' ) );
			}
			$result = $this->run_mailboxes();
			$status['finished_at'] = max( $started, time() );
			if ( is_wp_error( $result ) ) {
				$status['state'] = 'error';
			} else {
				$status = array_merge( $status, $result );
				$status['state'] = $result['failed'] > 0 || $result['unprotected'] > 0 || null !== $this->plugin->mail()->pending() ? 'review_required' : 'completed';
			}
			if ( ! $this->write_mail_status( $status ) ) {
				$this->log_mail_failure( 'Scheduled central mailbox run could not record its completion.' );
				return new \WP_Error( 'ahx_dms_mail_cron_status_write', __( 'The scheduled mail run status could not be saved.', 'ahx-wp-dms' ) );
			}
			return $result;
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the run lock.
		}
	}

	/**
	 * Returns the last scheduled run state.
	 *
	 * @return array<string, mixed>|null|\WP_Error
	 */
	public function mail_status() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::MAIL_STATUS_OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
		$status = get_option( self::MAIL_STATUS_OPTION, null );
		if ( null === $status ) {
			return null;
		}
		$error = new \WP_Error( 'ahx_dms_mail_cron_status_invalid', __( 'The scheduled mail run status is invalid. Check the database and logs.', 'ahx-wp-dms' ) );
		if ( ! is_array( $status ) || ! isset( $status['state'] ) || ! in_array( $status['state'], array( 'running', 'completed', 'review_required', 'error' ), true ) ) {
			return $error;
		}
		foreach ( array( 'started_at', 'finished_at', 'mailboxes', 'fetched', 'documents', 'failed', 'unprotected' ) as $key ) {
			if ( ! isset( $status[ $key ] ) || ! is_int( $status[ $key ] ) || $status[ $key ] < 0 ) {
				return $error;
			}
			if ( array_key_exists( 'observed_mailboxes', $status ) || array_key_exists( 'unseen_at_start', $status ) ) {
				foreach ( array( 'observed_mailboxes', 'unseen_at_start' ) as $key ) {
					if ( ! isset( $status[ $key ] ) || ! is_int( $status[ $key ] ) || $status[ $key ] < 0 ) {
						return $error;
					}
				}
				if ( $status['observed_mailboxes'] > $status['mailboxes'] ) {
					return $error;
				}
			}
		}
		if ( 0 === $status['started_at'] || ( 'running' === $status['state'] && 0 !== $status['finished_at'] ) ||
			( 'running' !== $status['state'] && $status['finished_at'] < $status['started_at'] ) ) {
			return $error;
		}
		return $status;
	}

	/**
	 * Saves a run state without treating an unchanged option as a failure.
	 *
	 * @param array<string, mixed> $status Run state.
	 */
	private function write_mail_status( array $status ): bool {
		if ( update_option( self::MAIL_STATUS_OPTION, $status, false ) ) {
			return true;
		}
		return $status === $this->mail_status();
	}

	/**
	 * Processes enabled mailboxes inside the scheduled-run lock.
	 *
	 * @return array{mailboxes:int,fetched:int,documents:int,failed:int,unprotected:int,observed_mailboxes:int,unseen_at_start:int}|\WP_Error
	 */
	private function run_mailboxes() {
		$summary = array(
			'mailboxes'   => 0,
			'fetched'     => 0,
			'documents'   => 0,
			'failed'      => 0,
			'unprotected' => 0,
			'observed_mailboxes' => 0,
			'unseen_at_start' => 0,
		);
		if ( $this->plugin->options()->get( 'mail_enabled' ) ) {
			++$summary['mailboxes'];
			$result = $this->plugin->mail()->run();
			if ( is_wp_error( $result ) ) {
				$this->log_mail_failure( 'Scheduled original mailbox fetch failed: ' . sanitize_key( $result->get_error_code() ) );
				++$summary['failed'];
				if ( 'ahx_dms_mail_pending' === $result->get_error_code() ) {
					return $summary;
				}
			} else {
				++$summary['observed_mailboxes'];
				$summary['unseen_at_start'] += $result['unseen_at_start'];
				$summary['fetched']     += (int) $result['fetched'];
				$summary['documents']   += (int) $result['documents'];
				$summary['failed']      += (int) $result['failed'];
				$summary['unprotected'] += (int) ( $result['unprotected'] ?? 0 );
				if ( ! empty( $result['unprotected'] ) ) {
					$this->log_mail_failure( 'Scheduled original mailbox fetch has no valid UIDVALIDITY; repeat-import protection is unavailable.' );
				}
				if ( $result['failed'] > 0 ) {
					$this->log_mail_failure( 'Scheduled original mailbox fetch encountered a message error.' );
				}
			}
		}
		$mailboxes = $this->plugin->central_mailboxes()->all();
		if ( is_wp_error( $mailboxes ) ) {
			$this->log_mail_failure( 'Scheduled central mailbox settings could not be read: ' . sanitize_key( $mailboxes->get_error_code() ) );
			return $mailboxes;
		}
		foreach ( $mailboxes as $id => $mailbox ) {
			if ( empty( $mailbox['mail_enabled'] ) ) {
				continue;
			}
			++$summary['mailboxes'];
			$result = $this->plugin->mail()->run( $id, true );
			if ( is_wp_error( $result ) ) {
				$this->log_mail_failure( sprintf( 'Scheduled central mailbox %s fetch failed: %s', $id, sanitize_key( $result->get_error_code() ) ) );
				++$summary['failed'];
				if ( 'ahx_dms_mail_pending' === $result->get_error_code() ) {
					break;
				}
			} else {
				++$summary['observed_mailboxes'];
				$summary['unseen_at_start'] += $result['unseen_at_start'];
				$summary['fetched']     += (int) $result['fetched'];
				$summary['documents']   += (int) $result['documents'];
				$summary['failed']      += (int) $result['failed'];
				$summary['unprotected'] += (int) ( $result['unprotected'] ?? 0 );
				if ( ! empty( $result['unprotected'] ) ) {
					$this->log_mail_failure( sprintf( 'Scheduled central mailbox %s has no valid UIDVALIDITY; repeat-import protection is unavailable.', $id ) );
				}
				if ( $result['failed'] > 0 ) {
					$this->log_mail_failure( sprintf( 'Scheduled central mailbox %s fetch encountered a message error.', $id ) );
				}
			}
		}
		return $summary;
	}

	/**
	 * Reports background errors without mailbox contents or credentials.
	 *
	 * @param string $message Operational diagnostic.
	 */
	private function log_mail_failure( string $message ): void {
		if ( function_exists( 'ahx_wp_core_log' ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			$this->plugin->log( 'warning', $message );
		} else {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Scheduled failures need an operational error channel.
			error_log( '[ahx_wp_dms] [warning] ' . $message );
		}
	}
}
