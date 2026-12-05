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

	private const MAX_PER_RUN = 10;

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
	 * @return array{messages: int}|\WP_Error
	 */
	public function test_connection() {
		$client = $this->connect();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$count = $client->select_mailbox( (string) $this->plugin->options()->get( 'mail_mailbox', 'INBOX' ) );
		$client->logout();
		if ( is_wp_error( $count ) ) {
			return $count;
		}
		return array( 'messages' => $count );
	}

	/**
	 * Fetches unseen messages (cron callback or manual trigger).
	 *
	 * @return array{fetched: int, documents: int, failed: int}|\WP_Error
	 */
	public function run() {
		$client = $this->connect();
		if ( is_wp_error( $client ) ) {
			$this->plugin->log( 'warning', 'Mail fetch failed: ' . $client->get_error_message() );
			return $client;
		}

		$result = array(
			'fetched'   => 0,
			'documents' => 0,
			'failed'    => 0,
		);

		$selected = $client->select_mailbox( (string) $this->plugin->options()->get( 'mail_mailbox', 'INBOX' ) );
		if ( is_wp_error( $selected ) ) {
			$client->logout();
			return $selected;
		}

		$uids = $client->search_unseen();
		if ( is_wp_error( $uids ) ) {
			$client->logout();
			return $uids;
		}

		$after = (string) $this->plugin->options()->get( 'mail_after', 'mark_seen' );

		foreach ( array_slice( $uids, 0, self::MAX_PER_RUN ) as $uid ) {
			$raw = $client->fetch_message( (int) $uid );
			if ( is_wp_error( $raw ) ) {
				++$result['failed'];
				continue;
			}
			++$result['fetched'];

			$documents            = $this->store_message( $raw );
			$result['documents'] += $documents;

			if ( $documents > 0 ) {
				if ( 'delete' === $after ) {
					$client->delete_message( (int) $uid );
				} else {
					$client->mark_seen( (int) $uid );
				}
			} else {
				// Keep problematic messages visible but avoid refetch loops.
				$client->mark_seen( (int) $uid );
				++$result['failed'];
			}
		}

		$client->logout();
		return $result;
	}

	/**
	 * Stores a raw message according to the configured mode.
	 *
	 * @param string $raw Raw RFC 822 message.
	 * @return int Number of created documents.
	 */
	private function store_message( string $raw ): int {
		$parser  = new MimeMessageParser();
		$message = $parser->parse( $raw );
		$mode    = (string) $this->plugin->options()->get( 'mail_mode', 'both' );
		$subject = '' !== $message['subject'] ? $message['subject'] : __( 'E-mail without subject', 'ahx-wp-dms' );
		$created = 0;

		$meta = array(
			'title'          => $subject,
			'correspondents' => array() !== $this->correspondent_from( $message['from'] ) ? $this->correspondent_from( $message['from'] ) : array(),
			'doc_date'       => $this->date_from_header( $message['date'] ),
		);

		// Store the complete message as .eml document.
		if ( in_array( $mode, array( 'eml', 'both' ), true ) || ( 'attachments' === $mode && array() === $message['attachments'] ) ) {
			$document_id = $this->ingest_blob( $raw, sanitize_file_name( $subject . '.eml' ), $meta );
			if ( $document_id > 0 ) {
				++$created;
			}
		}

		// Store attachments as separate documents.
		if ( in_array( $mode, array( 'attachments', 'both' ), true ) ) {
			foreach ( $message['attachments'] as $attachment ) {
				$filename = sanitize_file_name( (string) $attachment['filename'] );
				if ( '' === $filename || '' === (string) $attachment['content'] ) {
					continue;
				}
				$attachment_meta          = $meta;
				$attachment_meta['title'] = $subject . ' – ' . pathinfo( $filename, PATHINFO_FILENAME );
				$document_id              = $this->ingest_blob( (string) $attachment['content'], $filename, $attachment_meta );
				if ( $document_id > 0 ) {
					++$created;
				}
			}
		}

		return $created;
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
		$temp = wp_tempnam( $filename );
		if ( false === $temp ) {
			return 0;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing to WP-provided temp file.
		file_put_contents( $temp, $content );

		$ingested = $this->plugin->upload()->ingest_new_document( $temp, $filename, $meta, 'mail', true );
		if ( file_exists( $temp ) ) {
			wp_delete_file( $temp );
		}
		if ( is_wp_error( $ingested ) ) {
			$this->plugin->log( 'warning', sprintf( 'Mail ingest failed for %s: %s', $filename, $ingested->get_error_message() ) );
			return 0;
		}
		$this->plugin->audit()->log( AuditLogger::ACTION_MAIL_FETCHED, (int) $ingested['document_id'], (int) $ingested['version_id'], array( 'filename' => $filename ) );
		return (int) $ingested['document_id'];
	}

	/**
	 * Builds the correspondent term list from a From header.
	 *
	 * @param string $from Decoded From header.
	 * @return string[]
	 */
	private function correspondent_from( string $from ): array {
		$from = trim( $from );
		if ( '' === $from ) {
			return array();
		}
		if ( preg_match( '/^"?([^"<]+)"?\s*<([^>]+)>/', $from, $m ) ) {
			$name = trim( $m[1] );
			return array( '' !== $name ? $name : trim( $m[2] ) );
		}
		return array( sanitize_text_field( $from ) );
	}

	/**
	 * Converts an RFC 2822 date header to Y-m-d.
	 *
	 * @param string $header Date header value.
	 */
	private function date_from_header( string $header ): string {
		$timestamp = strtotime( $header );
		return false === $timestamp ? '' : gmdate( 'Y-m-d', $timestamp );
	}

	/**
	 * Creates and authenticates an IMAP client from the settings.
	 *
	 * @return ImapClient|\WP_Error
	 */
	private function connect() {
		$options = $this->plugin->options();
		$host    = (string) $options->get( 'mail_host', '' );
		$user    = (string) $options->get( 'mail_username', '' );
		$pass    = SecretBox::decrypt( (string) $options->get( 'mail_password_enc', '' ) );

		if ( '' === $host || '' === $user || '' === $pass ) {
			return new \WP_Error( 'ahx_dms_mail_config', __( 'The mailbox is not fully configured.', 'ahx-wp-dms' ) );
		}

		$client    = new ImapClient();
		$connected = $client->connect( $host, (int) $options->get( 'mail_port', 993 ), (string) $options->get( 'mail_encryption', 'ssl' ) );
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
}
