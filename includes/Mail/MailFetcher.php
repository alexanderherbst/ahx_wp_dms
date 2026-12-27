<?php
/**
 * Mailbox fetcher: turns e-mails into DMS documents.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Plugin;
use AHX\DMS\Security\SecretBox;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches unseen messages from the configured IMAP mailbox and stores
 * them (and/or their attachments) as documents.
 */
final class MailFetcher {

	private const MAX_PER_RUN   = 10;
	public const PENDING_OPTION = 'ahx_dms_mail_pending';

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
	 * Tests the configured connection.
	 *
	 * @param string $mailbox_id Additional central mailbox identifier, or empty for the legacy mailbox.
	 * @return array{messages: int}|\WP_Error
	 */
	public function test_connection( string $mailbox_id = '' ) {
		$settings = $this->settings( $mailbox_id );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		return $this->test_configuration( $settings );
	}

	/**
	 * Tests a validated configuration.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @param bool                 $read_only Open the mailbox read-only.
	 * @return array{messages: int}|\WP_Error
	 */
	public function test_configuration( array $settings, bool $read_only = false ) {
		$client = $this->connect( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$count = $client->select_mailbox( (string) $settings['mail_mailbox'], $read_only );
		$client->logout();
		if ( is_wp_error( $count ) ) {
			return $count;
		}
		return array( 'messages' => $count );
	}

	/**
	 * Reads one page of personal message summaries without changing the mailbox.
	 *
	 * @param array<string, mixed> $settings Validated mailbox settings.
	 * @param bool                 $unseen_only Only unread messages.
	 * @param int                  $page One-based page.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function list_configuration( array $settings, bool $unseen_only, int $page ) {
		$client = $this->connect( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		try {
			$opened = $client->select_mailbox( (string) $settings['mail_mailbox'], true );
			if ( is_wp_error( $opened ) ) {
				return $opened;
			}
			$validity = $client->uid_validity();
			if ( null === $validity ) {
				return new \WP_Error( 'ahx_dms_mail_selection_stale', __( 'The selected message cannot be verified. Reload the mailbox and select it again.', 'ahx-wp-dms' ) );
			}
			$unseen = $client->search_unseen();
			if ( is_wp_error( $unseen ) ) {
				return $unseen;
			}
			$uids = $unseen_only ? $unseen : $client->search_all();
			if ( is_wp_error( $uids ) ) {
				return $uids;
			}
			rsort( $uids, SORT_NUMERIC );
			$unread = array_fill_keys( $unseen, true );
			$total  = count( $uids );
			$rows   = array();
			$parser = new MimeMessageParser();
			foreach ( array_slice( $uids, ( $page - 1 ) * 10, 10 ) as $uid ) {
				$headers = $client->fetch_selected_headers( $uid, $validity );
				if ( is_wp_error( $headers ) ) {
					return $headers;
				}
				$row           = $parser->summary_headers( $headers );
				$row['uid']    = $uid;
				$row['unread'] = isset( $unread[ $uid ] );
				$rows[]        = $row;
			}
			return array(
				'rows'        => $rows,
				'total'       => $total,
				'page'        => $page,
				'unseen_only' => $unseen_only,
				'validity'    => $validity,
			);
		} finally {
			$client->logout();
		}
	}

	/**
	 * Reads one selected message and returns attachment metadata only.
	 *
	 * @param array<string, mixed> $settings Validated mailbox settings.
	 * @param int                  $uid Selected UID.
	 * @param string               $validity UIDVALIDITY from the listing.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function preview_configuration( array $settings, int $uid, string $validity ) {
		$client = $this->connect( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		try {
			$opened = $client->select_mailbox( (string) $settings['mail_mailbox'], true );
			if ( is_wp_error( $opened ) ) {
				return $opened;
			}
			$raw = $client->fetch_selected_message( $uid, $validity );
			if ( is_wp_error( $raw ) ) {
				return $raw;
			}
			$parser  = new MimeMessageParser();
			$message = $parser->parse( $raw );
			if ( array() !== $message['errors'] ) {
				return new \WP_Error( 'ahx_dms_mail_preview_mime', __( 'The message could not be displayed because its MIME structure is unsupported or invalid.', 'ahx-wp-dms' ) );
			}
			$attachments = array();
			foreach ( $message['attachments'] as $attachment ) {
				$attachments[] = array(
					'filename' => $attachment['filename'],
					'mime'     => $attachment['mime'],
					'bytes'    => strlen( $attachment['content'] ),
				);
			}
			return array(
				'subject'     => $message['subject'],
				'from'        => $message['from'],
				'date'        => $message['date'],
				'attachments' => $attachments,
			);
		} finally {
			$client->logout();
		}
	}

	/**
	 * Fetches unseen messages (cron callback or manual trigger).
	 *
	 * @param string $mailbox_id Additional central mailbox identifier, or empty for the legacy mailbox.
	 * @param bool   $require_enabled Require the mailbox still to be enabled after locking.
	 * @return array{fetched: int, documents: int, failed: int, unseen_at_start: int, unprotected?: int}|\WP_Error
	 */
	public function run( string $mailbox_id = '', bool $require_enabled = false ) {
		$mail_lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $mail_lock ) ) {
			return $mail_lock;
		}
		try {
			if ( null !== $this->pending() ) {
				return new \WP_Error( 'ahx_dms_mail_pending', __( 'Mail fetch is paused until the previous message has been checked.', 'ahx-wp-dms' ) );
			}
			$settings = $this->settings( $mailbox_id );
			if ( is_wp_error( $settings ) ) {
				return $settings;
			}
			if ( $require_enabled && empty( $settings['mail_enabled'] ) ) {
				return new \WP_Error( 'ahx_dms_mail_disabled', __( 'The central mailbox is disabled.', 'ahx-wp-dms' ) );
			}
			$unique = $this->plugin->central_mailboxes()->check_unique( $settings, $mailbox_id );
			if ( is_wp_error( $unique ) ) {
				return $unique;
			}
			return $this->run_locked( $settings );
		} finally {
			flock( $mail_lock, LOCK_UN );
			fclose( $mail_lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}

	/**
	 * Returns the unresolved import marker, bypassing cached option misses.
	 *
	 * @return mixed Null when no marker exists.
	 */
	public function pending() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::PENDING_OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
		$value = get_option( self::PENDING_OPTION, null );
		if ( ! is_string( $value ) ) {
			return $value;
		}
		$decoded = json_decode( $value, true );
		return is_array( $decoded ) ? $decoded : $value;
	}

	/**
	 * Releases the exact marker shown to an administrator after manual review.
	 *
	 * @param string $token Marker token from the review form.
	 * @param string $decision How to handle a protected claim: keep or retry.
	 * @return true|\WP_Error
	 */
	public function release_pending( string $token, string $decision = '' ) {
		$mail_lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $mail_lock ) ) {
			return $mail_lock;
		}
		try {
			$pending = $this->pending();
			if ( ! is_array( $pending ) || ! isset( $pending['token'] ) || ! is_string( $pending['token'] ) || '' === $token || ! hash_equals( $pending['token'], $token ) ) {
				return new \WP_Error( 'ahx_dms_mail_pending_changed', __( 'The mail review state has changed. Reload the settings page.', 'ahx-wp-dms' ) );
			}
			if ( array_key_exists( 'receipt_token', $pending ) ) {
				$resolved = $this->resolve_receipt( $pending, $decision );
				if ( is_wp_error( $resolved ) ) {
					return $resolved;
				}
			}
			if ( ! delete_option( self::PENDING_OPTION ) ) {
				return new \WP_Error( 'ahx_dms_mail_pending_write', __( 'The mail review state could not be saved.', 'ahx-wp-dms' ) );
			}
			return true;
		} finally {
			flock( $mail_lock, LOCK_UN );
			fclose( $mail_lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
	}

	/**
	 * Applies the explicit review decision to the exact central claim.
	 *
	 * @param array<string, mixed> $pending Persisted marker.
	 * @param string               $decision Keep the block or permit a retry.
	 * @return true|\WP_Error
	 */
	private function resolve_receipt( array $pending, string $decision ) {
		$error = new \WP_Error( 'ahx_dms_mail_pending_changed', __( 'The mail review state has changed. Reload the settings page.', 'ahx-wp-dms' ) );
		if ( ! in_array( $decision, array( 'keep', 'retry' ), true ) || ! isset( $pending['host'], $pending['port'], $pending['user'], $pending['mailbox'], $pending['uid'], $pending['uidvalidity'], $pending['receipt_token'] ) ||
			! is_string( $pending['host'] ) || ! is_int( $pending['port'] ) || ! is_string( $pending['user'] ) || ! is_string( $pending['mailbox'] ) ||
			! is_int( $pending['uid'] ) || ! is_string( $pending['uidvalidity'] ) || ! is_string( $pending['receipt_token'] ) ) {
			return $error;
		}
		$settings = array(
			'mail_host'     => $pending['host'],
			'mail_port'     => $pending['port'],
			'mail_username' => $pending['user'],
			'mail_mailbox'  => $pending['mailbox'],
		);
		$receipts = new MessageReceiptRepository();
		$ready    = $receipts->check_primary_key();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		$receipt = $receipts->find( $settings, $pending['uid'], $pending['uidvalidity'] );
		if ( is_wp_error( $receipt ) ) {
			return $receipt;
		}
		if ( null !== $receipt &&
			( ! isset( $receipt['owner_id'], $receipt['claim_token'], $receipt['state'] ) ||
				0 !== (int) $receipt['owner_id'] || ! is_string( $receipt['claim_token'] ) ||
				! hash_equals( $pending['receipt_token'], $receipt['claim_token'] ) ||
				! in_array( $receipt['state'], array( 'central_pending', 'central_complete' ), true ) ) ) {
			return $error;
		}
		if ( 'retry' === $decision ) {
			return null === $receipt ? true : $receipts->release_central( $settings, $pending['uid'], $pending['uidvalidity'], $pending['receipt_token'], $receipt['state'] );
		}
		if ( null === $receipt ) {
			$reserved = $receipts->reserve_central( $settings, $pending['uid'], $pending['uidvalidity'], $pending['receipt_token'] );
			if ( is_wp_error( $reserved ) ) {
				return $reserved;
			}
			$receipt = array( 'state' => 'central_pending' );
		}
		return 'central_complete' === $receipt['state'] ? true : $receipts->complete_central( $settings, $pending['uid'], $pending['uidvalidity'], $pending['receipt_token'] );
	}

	/**
	 * Processes the mailbox while holding the exclusive mail lock.
	 *
	 * @param array<string, mixed> $settings Mailbox settings captured under the mail lock.
	 * @return array{fetched: int, documents: int, failed: int, unprotected?: int}|\WP_Error
	 */
	private function run_locked( array $settings ) {
		$locked = $this->plugin->storage()->begin_write();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		$client = $this->connect( $settings );
		if ( is_wp_error( $client ) ) {
			$this->plugin->log( 'warning', 'Mail fetch failed: ' . $client->get_error_message() );
			return $client;
		}

		$result = array(
			'fetched'   => 0,
			'documents' => 0,
			'failed'    => 0,
		);

		$selected = $client->select_mailbox( (string) $settings['mail_mailbox'] );
		if ( is_wp_error( $selected ) ) {
			$client->logout();
			return $selected;
		}
		$protect = (bool) $this->plugin->options()->get( 'mail_deduplicate', false );
		$source_validity = $client->uid_validity();
		if ( $protect && null === $source_validity ) {
			$message = 'Central mailbox has no valid UIDVALIDITY; repeat-import protection is unavailable.';
			if ( function_exists( 'ahx_wp_core_log' ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
				$this->plugin->log( 'warning', $message );
			} else {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Warn even when the subsequent import fails.
				error_log( '[ahx_wp_dms] [warning] ' . $message );
			}
		}

		$uids = $client->search_unseen();
		if ( is_wp_error( $uids ) ) {
			$client->logout();
			return $uids;
		}
		$result['unseen_at_start'] = count( $uids );

		$after = (string) $settings['mail_after'];
		if ( 'delete' === $after ) {
			$supported = $client->supports_uid_expunge();
			if ( is_wp_error( $supported ) || ! $supported ) {
				$client->logout();
				return is_wp_error( $supported ) ? $supported : new \WP_Error( 'ahx_dms_mail_uidplus', __( 'The mail server does not support safe UID-specific deletion.', 'ahx-wp-dms' ) );
			}
		}
		if ( 'move' === $after ) {
			$destination     = $client->ensure_destination_mailbox( (string) $settings['mail_move_to'] );
			if ( is_wp_error( $destination ) ) {
				$client->logout();
				return $destination;
			}
			$selected = $client->select_mailbox( (string) $settings['mail_mailbox'] );
			if ( is_wp_error( $selected ) || ( null !== $source_validity && $source_validity !== $client->uid_validity() ) ||
				( $protect && $source_validity !== $client->uid_validity() ) ) {
				$client->logout();
				return new \WP_Error( 'ahx_dms_mail_selection_stale', __( 'The selected mailbox changed. Reload the mailbox and try again.', 'ahx-wp-dms' ) );
			}
			$supports_move = $client->supports_uid_move();
			if ( is_wp_error( $supports_move ) ) {
				$client->logout();
				return $supports_move;
			}
			if ( ! $supports_move ) {
				$supports_uidplus = $client->supports_uid_expunge();
				if ( is_wp_error( $supports_uidplus ) || ! $supports_uidplus ) {
					$client->logout();
					return is_wp_error( $supports_uidplus ) ? $supports_uidplus : new \WP_Error( 'ahx_dms_mail_move_unsupported', __( 'The mail server supports neither UID MOVE nor safe UID-specific deletion.', 'ahx-wp-dms' ) );
				}
			}
		}

		$receipts = null;
		$receipt_settings = $settings;
		$receipt_settings['mail_port'] = (int) $settings['mail_port'];
		if ( $protect ) {
			$result['unprotected'] = null === $source_validity ? 1 : 0;
			if ( null !== $source_validity ) {
				$receipts = new MessageReceiptRepository();
				$ready = $receipts->check_primary_key();
				if ( is_wp_error( $ready ) ) {
					$client->logout();
					return $ready;
				}
			}
		}
		foreach ( array_slice( $uids, 0, self::MAX_PER_RUN ) as $uid ) {
			$pending = array(
				'token'       => wp_generate_uuid4(),
				'uid'         => (int) $uid,
				'uidvalidity' => $source_validity,
				'host'        => (string) $settings['mail_host'],
				'port'        => (int) $settings['mail_port'],
				'user'        => (string) $settings['mail_username'],
				'mailbox'     => (string) $settings['mail_mailbox'],
				'started'     => current_time( 'mysql', true ),
			);
			if ( null !== $receipts ) {
				$existing = $receipts->find( $receipt_settings, (int) $uid, $source_validity );
				if ( is_wp_error( $existing ) ) {
					$client->logout();
					return $existing;
				}
				if ( null !== $existing ) {
					if ( ! isset( $existing['owner_id'], $existing['claim_token'], $existing['state'] ) ||
						0 !== (int) $existing['owner_id'] || ! is_string( $existing['claim_token'] ) ||
						! $receipts->valid_token( $existing['claim_token'] ) ||
						! in_array( $existing['state'], array( 'central_pending', 'central_complete' ), true ) ) {
						$client->logout();
						return new \WP_Error( 'ahx_dms_receipt_exists', __( 'This message is already reserved or has been imported.', 'ahx-wp-dms' ) );
					}
					$pending['receipt_token'] = $existing['claim_token'];
					$pending['receipt_duplicate'] = true;
					$marked = $this->create_review_marker( $pending );
					if ( is_wp_error( $marked ) ) {
						$client->logout();
						return $marked;
					}
					++$result['failed'];
					break;
				}
				$pending['receipt_token'] = wp_generate_uuid4();
			}
			$raw = $client->fetch_message( (int) $uid );
			if ( is_wp_error( $raw ) ) {
				++$result['failed'];
				$this->plugin->log( 'warning', sprintf( 'Mail UID %d could not be fetched: %s', (int) $uid, $raw->get_error_message() ) );
				if ( in_array( $raw->get_error_code(), array( 'ahx_dms_mail_overflow', 'ahx_dms_mail_timeout', 'ahx_dms_mail_notconnected', 'ahx_dms_mail_protocol', 'ahx_dms_mail_write' ), true ) ) {
					break;
				}
				continue;
			}
			++$result['fetched'];

			$link_original = ! empty( $settings['mail_link_original'] ) && 'both' === $settings['mail_mode'];
			$store = function () use ( $pending, $raw, $settings, $link_original, $receipts, $receipt_settings, $uid, $source_validity ) {
				$marked = $this->create_review_marker( $pending );
				if ( is_wp_error( $marked ) ) {
					return $marked;
				}
				if ( null !== $receipts ) {
					$reserved = $receipts->reserve_central( $receipt_settings, (int) $uid, $source_validity, $pending['receipt_token'] );
					if ( is_wp_error( $reserved ) ) {
						return $reserved;
					}
				}
				return $this->store_message( $raw, (string) $settings['mail_mode'], $link_original );
			};
			$stored = $link_original ? $this->plugin->storage()->with_folder_write_lock( $store ) : $store();
			if ( is_wp_error( $stored ) ) {
				$client->logout();
				return $stored;
			}
			$result['documents'] += $stored['created'];

			if ( $stored['failed'] > 0 || 0 === $stored['created'] ) {
				++$result['failed'];
				$this->plugin->log( 'warning', sprintf( 'Mail UID %d was not fully imported; it remains unread.', (int) $uid ) );
				break;
			}
			if ( null !== $receipts ) {
				$completed = $receipts->complete_central( $receipt_settings, (int) $uid, $source_validity, $pending['receipt_token'] );
				if ( is_wp_error( $completed ) ) {
					$client->logout();
					return $completed;
				}
			}
			if ( 'delete' === $after ) {
				$updated = $client->delete_message( (int) $uid );
			} elseif ( 'move' === $after ) {
				$updated = $client->move_message( (int) $uid, (string) $settings['mail_move_to'] );
			} else {
				$updated = $client->mark_seen( (int) $uid );
			}
			if ( is_wp_error( $updated ) ) {
				++$result['failed'];
				$this->plugin->log( 'warning', sprintf( 'Mail UID %d could not be updated: %s', (int) $uid, $updated->get_error_message() ) );
				break;
			}
			if ( ! delete_option( self::PENDING_OPTION ) ) {
				$client->logout();
				return new \WP_Error( 'ahx_dms_mail_pending_write', __( 'The mail review state could not be saved.', 'ahx-wp-dms' ) );
			}
		}

		$client->logout();
		return $result;
	}

	/**
	 * Stores a raw message according to the configured mode.
	 *
	 * @param string $raw Raw RFC 822 message.
	 * @param string $mode Capture mode.
	 * @param bool $link_original Archive and link the original when attachments are present.
	 * @return array{created:int,failed:int} Import counters.
	 */
	private function store_message( string $raw, string $mode, bool $link_original = false ): array {
		return ( new MessageIngestor() )->store(
			$raw,
			$mode,
			fn( string $content, string $filename, array $meta ): int => $this->ingest_blob( $content, $filename, $meta ),
			$link_original ? function ( int $original, array $attachments ): bool {
				if ( OriginalMessage::link( $original, $attachments ) ) {
					return true;
				}
				$message = sprintf( 'Original e-mail associations could not be saved for document %d.', $original );
				if ( function_exists( 'ahx_wp_core_log' ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
					$this->plugin->log( 'warning', $message );
				} else {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- A background import has no interactive error channel.
					error_log( '[ahx_wp_dms] [warning] ' . $message );
				}
				return false;
			} : null
		);
	}

	/**
	 * Persists the review marker before creating any documents.
	 *
	 * @param array<string, mixed> $pending Marker data.
	 * @return true|\WP_Error
	 */
	private function create_review_marker( array $pending ) {
		global $wpdb;
		$encoded = wp_json_encode( $pending );
		$previous_suppression = $wpdb->suppress_errors( true );
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The unique option name is inserted atomically using prepared values.
			$inserted = false === $encoded ? false : $wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => self::PENDING_OPTION,
					'option_value' => $encoded,
					'autoload'     => 'no',
				),
				array( '%s', '%s', '%s' )
			);
		} finally {
			$wpdb->suppress_errors( $previous_suppression );
		}
		return 1 === $inserted ? true : new \WP_Error( 'ahx_dms_mail_pending_write', __( 'The mail review state could not be saved.', 'ahx-wp-dms' ) );
	}

	/**
	 * Writes a blob to a temp file and ingests it.
	 *
	 * @param string               $content  File content.
	 * @param string               $filename Original file name.
	 * @param array<string, mixed> $meta     Document metadata.
	 * @return int Document id (0 on failure).
	 */
	private function ingest_blob( string $content, string $filename, array $meta ): int {
		$base = $this->plugin->storage()->base_dir();
		if ( ! is_dir( $base ) || is_link( $base ) ) {
			$this->plugin->log( 'warning', 'Mail temporary file could not be created.' );
			return 0;
		}
		$temp   = trailingslashit( $base ) . '.ahx-dms-mail-' . wp_generate_uuid4() . '.tmp';
		$handle = @fopen( $temp, 'xb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Failure is logged; exclusive creation prevents overwriting an existing file.
		if ( false === $handle ) {
			$this->plugin->log( 'warning', 'Mail temporary file could not be created.' );
			return 0;
		}

		$cleanup_failed = false;
		try {
			if ( ! @chmod( $temp, 0600 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Stop before writing if permissions cannot be set.
				$this->plugin->log( 'warning', 'Mail temporary file permissions could not be set.' );
				return 0;
			}
			$offset = 0;
			$length = strlen( $content );
			while ( $offset < $length ) {
				$written = @fwrite( $handle, substr( $content, $offset, 1024 * 1024 ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Failure is logged and leaves the message pending.
				if ( false === $written || 0 === $written ) {
					$this->plugin->log( 'warning', 'Mail temporary file could not be written completely.' );
					return 0;
				}
				$offset += $written;
			}
			if ( ! @fflush( $handle ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Failure is logged and leaves the message pending.
				$this->plugin->log( 'warning', 'Mail temporary file could not be written completely.' );
				return 0;
			}
			$closed = @fclose( $handle ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Failure is logged and leaves the message pending.
			$handle = null;
			if ( ! $closed ) {
				$this->plugin->log( 'warning', 'Mail temporary file could not be written completely.' );
				return 0;
			}

			$ingested = $this->plugin->upload()->ingest_new_document( $temp, $filename, $meta, 'mail', true );
			if ( is_wp_error( $ingested ) ) {
				$data = $ingested->get_error_data();
				if ( is_array( $data ) && isset( $data['document_id'] ) ) {
					$this->log_import_failure( sprintf( 'Mail ingest failed after creating document %d: %s', (int) $data['document_id'], $ingested->get_error_code() ) );
				} else {
					$this->plugin->log( 'warning', sprintf( 'Mail ingest failed for %s: %s', $filename, $ingested->get_error_message() ) );
				}
				return 0;
			}
			if ( ! $this->plugin->audit()->log( AuditLogger::ACTION_MAIL_FETCHED, (int) $ingested['document_id'], (int) $ingested['version_id'], array( 'filename' => $filename ) ) ) {
				$this->log_import_failure( sprintf( 'Mail audit entry could not be saved for document %d.', (int) $ingested['document_id'] ) );
				return 0;
			}
		} finally {
			if ( is_resource( $handle ) ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the plugin-owned temporary file.
			}
			clearstatcache( true, $temp );
			if ( ( file_exists( $temp ) || is_link( $temp ) ) && ! @unlink( $temp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only this exclusively created temporary file.
				$this->plugin->log( 'warning', 'Mail temporary file could not be removed.' );
				$cleanup_failed = true;
			}
		}
		if ( $cleanup_failed ) {
			return 0;
		}
		return (int) $ingested['document_id'];
	}

	/**
	 * Reports a partially persisted import even when debug logging is disabled.
	 *
	 * @param string $message Diagnostic without message contents or credentials.
	 */
	private function log_import_failure( string $message ): void {
		if ( function_exists( 'ahx_wp_core_log' ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) {
			$this->plugin->log( 'warning', $message );
		} else {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Background imports require an operational error channel.
			error_log( '[ahx_wp_dms] [warning] ' . $message );
		}
	}

	/**
	 * Creates and authenticates an IMAP client from the settings.
	 *
	 * @param array<string, mixed> $settings Mailbox settings.
	 * @return ImapClient|\WP_Error
	 */
	private function connect( array $settings ) {
		$host = (string) $settings['mail_host'];
		$user = (string) $settings['mail_username'];
		$pass = SecretBox::decrypt( (string) $settings['mail_password_enc'] );

		if ( '' === $host || '' === $user || '' === $pass ) {
			return new \WP_Error( 'ahx_dms_mail_config', __( 'The mailbox is not fully configured.', 'ahx-wp-dms' ) );
		}

		$client    = new ImapClient();
		$connected = $client->connect( $host, (int) $settings['mail_port'], (string) $settings['mail_encryption'] );
		if ( is_wp_error( $connected ) ) {
			return $connected;
		}
		$logged_in = $client->login( $user, $pass );
		if ( is_wp_error( $logged_in ) ) {
			$client->logout();
			return $logged_in;
		}
		return $client;
	}

	/**
	 * Resolves the legacy mailbox or a stored central mailbox.
	 *
	 * @param string $mailbox_id Additional central mailbox identifier.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function settings( string $mailbox_id ) {
		return '' === $mailbox_id ? $this->plugin->options()->refresh() : $this->plugin->central_mailboxes()->get( $mailbox_id );
	}
}
