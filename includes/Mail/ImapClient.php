<?php
/**
 * Minimal IMAP4rev1 client over PHP streams.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dependency-free IMAP client supporting exactly the commands the DMS
 * needs: LOGIN, SELECT, EXAMINE, CREATE, UID SEARCH, UID FETCH, UID STORE,
 * UID MOVE, UID EXPUNGE and LOGOUT.
 * Works with implicit TLS (ssl), STARTTLS (tls) or plain connections.
 */
final class ImapClient {

	private const MAX_LITERAL_BYTES  = 32 * 1024 * 1024;
	private const MAX_RESPONSE_BYTES = 1024 * 1024;
	private const MAX_HEADER_BYTES   = 64 * 1024;

	/**
	 * Connection stream.
	 *
	 * @var resource|null
	 */
	private $stream = null;

	/**
	 * Command counter for tags.
	 *
	 * @var int
	 */
	private int $counter = 0;

	/**
	 * UID validity of the selected mailbox, if unambiguously reported.
	 *
	 * @var string|null
	 */
	private ?string $uid_validity = null;

	/** @var string|null Last tagged command rejection status. */
	private ?string $last_rejection = null;

	/**
	 * Connects to the server.
	 *
	 * @param string $host       Host name.
	 * @param int    $port       Port.
	 * @param string $encryption ssl|tls|none.
	 * @param int    $timeout    Timeout in seconds.
	 * @return true|\WP_Error
	 */
	public function connect( string $host, int $port, string $encryption = 'ssl', int $timeout = 15 ) {
		$this->close();
		if ( ! MailboxSettings::valid_host( $host ) || $port < 1 || $port > 65535 || ! in_array( $encryption, array( 'ssl', 'tls', 'none' ), true ) ) {
			return new \WP_Error( 'ahx_dms_mail_config', __( 'The mailbox is not fully configured.', 'ahx-wp-dms' ) );
		}
		$verify  = (bool) apply_filters( 'ahx_dms_mail_ssl_verify', true );
		$context = stream_context_create(
			array(
				'ssl' => array(
					'verify_peer'      => $verify,
					'verify_peer_name' => $verify,
				),
			)
		);
		$remote  = ( 'ssl' === $encryption ? 'ssl://' : 'tcp://' ) . $host . ':' . $port;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fsockopen -- Raw IMAP protocol requires a socket; WP_Http cannot speak IMAP.
		$stream = @stream_socket_client( $remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Connection errors are returned as WP_Error below.
		if ( false === $stream ) {
			return new \WP_Error( 'ahx_dms_mail_connect', __( 'The mail server could not be reached.', 'ahx-wp-dms' ) );
		}
		stream_set_timeout( $stream, $timeout );
		$this->stream = $stream;

		$greeting = $this->read_line();
		if ( is_wp_error( $greeting ) ) {
			return $greeting;
		}
		if ( ! preg_match( '/^\* (?:OK|PREAUTH)(?: |$)/i', $greeting ) ) {
			$this->close();
			return new \WP_Error( 'ahx_dms_mail_greeting', __( 'The mail server sent an unexpected greeting.', 'ahx-wp-dms' ) );
		}

		if ( 'tls' === $encryption ) {
			$response = $this->command( 'STARTTLS' );
			if ( is_wp_error( $response ) ) {
				$this->close();
				return $response;
			}
			if ( ! @stream_socket_enable_crypto( $this->stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- TLS failure is handled explicitly.
				$this->close();
				return new \WP_Error( 'ahx_dms_mail_tls', __( 'The TLS handshake with the mail server failed.', 'ahx-wp-dms' ) );
			}
		}
		return true;
	}

	/**
	 * Logs in with username and password.
	 *
	 * @param string $username Username.
	 * @param string $password Password.
	 * @return true|\WP_Error
	 */
	public function login( string $username, string $password ) {
		if ( preg_match( '/[\x00\r\n]/', $username ) || preg_match( '/[\x00\r\n]/', $password ) ) {
			return new \WP_Error( 'ahx_dms_mail_invalid_credentials', __( 'The mail credentials must not contain line breaks or null bytes.', 'ahx-wp-dms' ) );
		}
		$response = $this->command( 'LOGIN ' . $this->quote( $username ) . ' ' . $this->quote( $password ) );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'ahx_dms_mail_login', __( 'The mail server rejected the login credentials.', 'ahx-wp-dms' ) );
		}
		return true;
	}

	/**
	 * Selects a mailbox.
	 *
	 * @param string $mailbox Mailbox name.
	 * @param bool   $read_only Open with EXAMINE instead of SELECT.
	 * @return int|\WP_Error Number of messages.
	 */
	public function select_mailbox( string $mailbox, bool $read_only = false ) {
		$this->uid_validity = null;
		if ( preg_match( '/[\x00\r\n]/', $mailbox ) ) {
			return new \WP_Error( 'ahx_dms_mail_invalid_mailbox', __( 'The mailbox name must not contain line breaks or null bytes.', 'ahx-wp-dms' ) );
		}
		$response = $this->command( ( $read_only ? 'EXAMINE ' : 'SELECT ' ) . $this->quote( $mailbox ) );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'ahx_dms_mail_mailbox', __( 'The mailbox could not be opened.', 'ahx-wp-dms' ) );
		}
		if ( 1 === preg_match_all( '/^\* OK \[UIDVALIDITY[^\r\n]*/im', $response, $validity ) &&
			preg_match( '/^\* OK \[UIDVALIDITY ([1-9][0-9]{0,9})\](?: .*)?$/i', $validity[0][0], $match ) &&
			( strlen( $match[1] ) < 10 || strcmp( $match[1], '4294967295' ) <= 0 ) ) {
			$this->uid_validity = $match[1];
		}
		if ( preg_match( '/\* (\d+) EXISTS/', $response, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	/**
	 * Opens a destination mailbox, creating it if the server rejects EXAMINE.
	 *
	 * @param string $mailbox Destination mailbox name.
	 * @return true|\WP_Error
	 */
	public function ensure_destination_mailbox( string $mailbox ) {
		if ( '' === $mailbox || preg_match( '/[\x00\r\n]/', $mailbox ) ) {
			return new \WP_Error( 'ahx_dms_mail_move', __( 'The destination mailbox is invalid.', 'ahx-wp-dms' ) );
		}
		$selected = $this->select_mailbox( $mailbox, true );
		if ( ! is_wp_error( $selected ) ) {
			return true;
		}
		if ( 'NO' !== $this->last_rejection ) {
			return $selected;
		}
		$created = $this->command( 'CREATE ' . $this->quote( $mailbox ) );
		if ( is_wp_error( $created ) && 'NO' !== $this->last_rejection ) {
			return $created;
		}
		$selected = $this->select_mailbox( $mailbox, true );
		if ( is_wp_error( $selected ) ) {
			return new \WP_Error( 'ahx_dms_mail_move_destination', __( 'The destination mailbox could not be created or opened.', 'ahx-wp-dms' ) );
		}
		return true;
	}

	/**
	 * Returns the UID validity of the last successfully selected mailbox.
	 */
	public function uid_validity(): ?string {
		return $this->uid_validity;
	}

	/**
	 * Returns UIDs of unseen messages.
	 *
	 * @return int[]|\WP_Error
	 */
	public function search_unseen() {
		return $this->search( 'UNSEEN' );
	}

	/**
	 * Returns UIDs of all messages, without changing their read status.
	 *
	 * @return int[]|\WP_Error
	 */
	public function search_all() {
		return $this->search( 'ALL' );
	}

	/**
	 * Validates the server's UID search result.
	 *
	 * @param string $criterion Fixed search criterion supplied by this class.
	 * @return int[]|\WP_Error
	 */
	private function search( string $criterion ) {
		$response = $this->command( 'UID SEARCH ' . $criterion );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$error = new \WP_Error( 'ahx_dms_mail_search', __( 'The mail server returned an invalid search response.', 'ahx-wp-dms' ) );
		if ( 1 !== preg_match_all( '/^\* SEARCH(?= |$)[^\r\n]*/im', $response, $matches ) ||
			1 !== preg_match( '/^\* SEARCH(?: [1-9][0-9]{0,9})*$/i', $matches[0][0] ) ) {
			return $error;
		}
		$parts   = explode( ' ', $matches[0][0] );
		$ids     = array();
		$seen    = array();
		$max_int = (string) PHP_INT_MAX;
		foreach ( array_slice( $parts, 2 ) as $value ) {
			if ( ( 10 === strlen( $value ) && strcmp( $value, '4294967295' ) > 0 ) ||
				strlen( $value ) > strlen( $max_int ) ||
				( strlen( $value ) === strlen( $max_int ) && strcmp( $value, $max_int ) > 0 ) ||
				isset( $seen[ $value ] ) ) {
				return $error;
			}
			$seen[ $value ] = true;
			$ids[]          = (int) $value;
		}
		return $ids;
	}

	/**
	 * Fetches a selected message only if the selected mailbox still has the
	 * UIDVALIDITY captured when the message was listed.
	 *
	 * @param int    $uid              Message UID.
	 * @param string $expected_validity UIDVALIDITY from the original listing.
	 * @return string|\WP_Error Raw message.
	 */
	public function fetch_selected_message( int $uid, string $expected_validity ) {
		if ( $uid < 1 || $uid > 4294967295 || null === $this->uid_validity || '' === $expected_validity || $this->uid_validity !== $expected_validity ) {
			return new \WP_Error( 'ahx_dms_mail_selection_stale', __( 'The selected message cannot be verified. Reload the mailbox and select it again.', 'ahx-wp-dms' ) );
		}
		return $this->fetch_message( $uid );
	}

	/**
	 * Fetches only selected message headers without marking the message read.
	 *
	 * @param int    $uid Message UID.
	 * @param string $expected_validity UIDVALIDITY of the selected mailbox.
	 * @return string|\WP_Error Header block.
	 */
	public function fetch_selected_headers( int $uid, string $expected_validity ) {
		if ( $uid < 1 || $uid > 4294967295 || null === $this->uid_validity || '' === $expected_validity || $this->uid_validity !== $expected_validity ) {
			return new \WP_Error( 'ahx_dms_mail_selection_stale', __( 'The selected message cannot be verified. Reload the mailbox and select it again.', 'ahx-wp-dms' ) );
		}
		$result = $this->command( sprintf( 'UID FETCH %d (UID BODY.PEEK[HEADER.FIELDS (DATE FROM SUBJECT)])', $uid ), self::MAX_HEADER_BYTES );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$attribute = '(?:UID [1-9][0-9]*|FLAGS \([^()\r\n]*\)|RFC822\.SIZE [0-9]+|MODSEQ \([0-9]+\)|BODY\[HEADER\.FIELDS \(DATE FROM SUBJECT\)\] \{[0-9]+\}\n)';
		$error     = new \WP_Error( 'ahx_dms_mail_fetch_response', __( 'The mail server returned an ambiguous or unsupported message response.', 'ahx-wp-dms' ) );
		if ( 1 !== $this->literal_count ||
			1 !== preg_match_all( '/^\* [1-9][0-9]* FETCH \(/im', $result ) ||
			1 !== preg_match( '/^\* [1-9][0-9]* FETCH \((' . $attribute . '(?: ' . $attribute . ')*)\)$/im', $result, $fetch ) ||
			1 !== preg_match_all( '/BODY\[HEADER\.FIELDS \(DATE FROM SUBJECT\)\] \{[0-9]+\}\n/i', $fetch[1] ) ) {
			return $error;
		}
		$attributes = preg_replace( '/FLAGS \([^()\r\n]*\)/i', 'FLAGS ()', str_replace( "\n", '', $fetch[1] ) );
		if ( 1 !== preg_match_all( '/(?:^| )UID ([1-9][0-9]*)(?= |$)/i', $attributes, $uids ) || (string) $uid !== $uids[1][0] ) {
			return $error;
		}
		return $this->last_literal;
	}

	/**
	 * Fetches the raw RFC 822 message for a UID.
	 *
	 * @param int $uid Message UID.
	 * @return string|\WP_Error Raw message.
	 */
	public function fetch_message( int $uid ) {
		$result = $this->command( sprintf( 'UID FETCH %d (UID BODY.PEEK[])', $uid ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$attribute = '(?:UID [1-9][0-9]*|FLAGS \([^()\r\n]*\)|RFC822\.SIZE [0-9]+|MODSEQ \([0-9]+\)|BODY\[\] \{[0-9]+\}\n)';
		$error     = new \WP_Error( 'ahx_dms_mail_fetch_response', __( 'The mail server returned an ambiguous or unsupported message response.', 'ahx-wp-dms' ) );
		if ( 1 !== $this->literal_count || '' === $this->last_literal ||
			1 !== preg_match_all( '/^\* [1-9][0-9]* FETCH \(/im', $result ) ||
			1 !== preg_match( '/^\* [1-9][0-9]* FETCH \((' . $attribute . '(?: ' . $attribute . ')*)\)$/im', $result, $fetch ) ) {
			return $error;
		}
		$attributes = preg_replace( '/FLAGS \([^()\r\n]*\)/i', 'FLAGS ()', str_replace( "\n", '', $fetch[1] ) );
		if ( 1 !== preg_match_all( '/(?:^| )UID ([1-9][0-9]*)(?= |$)/i', $attributes, $uids ) || (string) $uid !== $uids[1][0] ) {
			return $error;
		}
		return $this->last_literal;
	}

	/**
	 * Marks a message as seen.
	 *
	 * @param int $uid Message UID.
	 * @return true|\WP_Error
	 */
	public function mark_seen( int $uid ) {
		$result = $this->command( sprintf( 'UID STORE %d +FLAGS.SILENT (\Seen)', $uid ) );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Checks whether UID-specific expunge is available.
	 *
	 * @return bool|\WP_Error
	 */
	public function supports_uid_expunge() {
		$result = $this->command( 'CAPABILITY' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return 1 === preg_match( '/^\* CAPABILITY\b[^\r\n]*\bUIDPLUS\b/im', $result );
	}

	/**
	 * Checks whether UID MOVE is available.
	 *
	 * @return bool|\WP_Error
	 */
	public function supports_uid_move() {
		$result = $this->command( 'CAPABILITY' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return 1 === preg_match( '/^\* CAPABILITY\b[^\r\n]*\bMOVE\b/im', $result );
	}

	/**
	 * Moves only the selected UID, using UIDPLUS as a safe fallback.
	 *
	 * @param int    $uid Destination message UID.
	 * @param string $mailbox Destination mailbox.
	 * @return true|\WP_Error
	 */
	public function move_message( int $uid, string $mailbox ) {
		if ( $uid < 1 || $uid > 4294967295 || '' === $mailbox || preg_match( '/[\x00\r\n]/', $mailbox ) ) {
			return new \WP_Error( 'ahx_dms_mail_move', __( 'The destination mailbox is invalid.', 'ahx-wp-dms' ) );
		}
		$supports_move = $this->supports_uid_move();
		if ( is_wp_error( $supports_move ) ) {
			return $supports_move;
		}
		if ( $supports_move ) {
			$moved = $this->command( sprintf( 'UID MOVE %d %s', $uid, $this->quote( $mailbox ) ) );
			return is_wp_error( $moved ) ? new \WP_Error( 'ahx_dms_mail_move', __( 'The message could not be moved. Check the mailbox before retrying.', 'ahx-wp-dms' ) ) : true;
		}

		$supports_expunge = $this->supports_uid_expunge();
		if ( is_wp_error( $supports_expunge ) ) {
			return $supports_expunge;
		}
		if ( ! $supports_expunge ) {
			return new \WP_Error( 'ahx_dms_mail_move_unsupported', __( 'The mail server supports neither UID MOVE nor safe UID-specific deletion.', 'ahx-wp-dms' ) );
		}

		$copied = $this->command( sprintf( 'UID COPY %d %s', $uid, $this->quote( $mailbox ) ) );
		if ( is_wp_error( $copied ) ) {
			return $copied;
		}
		$marked = $this->command( sprintf( 'UID STORE %d +FLAGS.SILENT (\\Deleted)', $uid ) );
		if ( is_wp_error( $marked ) ) {
			return new \WP_Error( 'ahx_dms_mail_move_uncertain', __( 'The message may have been copied but could not be removed from its original folder. Check both folders before retrying.', 'ahx-wp-dms' ) );
		}
		$expunged = $this->command( sprintf( 'UID EXPUNGE %d', $uid ) );
		if ( is_wp_error( $expunged ) ) {
			$rollback = $this->command( sprintf( 'UID STORE %d -FLAGS.SILENT (\\Deleted)', $uid ) );
			if ( is_wp_error( $rollback ) ) {
				return new \WP_Error( 'ahx_dms_mail_move_uncertain', __( 'The message move status is uncertain. Check both folders before retrying.', 'ahx-wp-dms' ) );
			}
			return new \WP_Error( 'ahx_dms_mail_move', __( 'The message could not be removed from its original folder. Check both folders before retrying.', 'ahx-wp-dms' ) );
		}
		return true;
	}

	/**
	 * Deletes only the selected UID, never other messages marked for deletion.
	 *
	 * @param int $uid Message UID.
	 * @return true|\WP_Error
	 */
	public function delete_message( int $uid ) {
		$supported = $this->supports_uid_expunge();
		if ( is_wp_error( $supported ) ) {
			return $supported;
		}
		if ( ! $supported ) {
			return new \WP_Error( 'ahx_dms_mail_uidplus', __( 'The mail server does not support safe UID-specific deletion.', 'ahx-wp-dms' ) );
		}
		$marked = $this->command( sprintf( 'UID STORE %d +FLAGS.SILENT (\Deleted)', $uid ) );
		if ( is_wp_error( $marked ) ) {
			return $marked;
		}
		$deleted = $this->command( sprintf( 'UID EXPUNGE %d', $uid ) );
		if ( is_wp_error( $deleted ) ) {
			$rollback = $this->command( sprintf( 'UID STORE %d -FLAGS.SILENT (\Deleted)', $uid ) );
			if ( is_wp_error( $rollback ) ) {
				return new \WP_Error( 'ahx_dms_mail_delete_uncertain', __( 'The message deletion status is uncertain. Check the mailbox before retrying.', 'ahx-wp-dms' ) );
			}
			return $deleted;
		}
		return true;
	}

	/**
	 * Logs out and closes the connection.
	 */
	public function logout(): void {
		if ( null !== $this->stream ) {
			$this->command( 'LOGOUT' );
			$this->close();
		}
	}

	/**
	 * First literal payload collected during read_response().
	 *
	 * @var string
	 */
	private string $last_literal = '';

	/**
	 * Number of literals in the last response.
	 *
	 * @var int
	 */
	private int $literal_count = 0;

	/**
	 * Sends a command and reads the complete response.
	 *
	 * @param string $command IMAP command without tag.
	 * @param int    $literal_limit Maximum total literal size for this command.
	 * @return string|\WP_Error Untagged response lines on OK.
	 */
	private function command( string $command, int $literal_limit = self::MAX_LITERAL_BYTES ) {
		$this->last_rejection = null;
		if ( null === $this->stream ) {
			return new \WP_Error( 'ahx_dms_mail_notconnected', __( 'Not connected to the mail server.', 'ahx-wp-dms' ) );
		}
		++$this->counter;
		$tag    = sprintf( 'A%04d', $this->counter );
		$wire   = $tag . ' ' . $command . "\r\n";
		$offset = 0;
		$length = strlen( $wire );
		while ( $offset < $length ) {
			$written = fwrite( $this->stream, substr( $wire, $offset ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Raw protocol socket write.
			if ( false === $written || 0 === $written ) {
				$this->close();
				return new \WP_Error( 'ahx_dms_mail_write', __( 'The mail server connection could not be written.', 'ahx-wp-dms' ) );
			}
			$offset += $written;
		}
		return $this->read_response( $tag, $literal_limit );
	}

	/**
	 * Reads lines (and literals) until the tagged completion line.
	 *
	 * @param string $tag Command tag.
	 * @param int    $literal_limit Maximum total literal size.
	 * @return string|\WP_Error
	 */
	private function read_response( string $tag, int $literal_limit ) {
		$buffer              = '';
		$this->last_literal  = '';
		$this->literal_count = 0;
		$guard               = 0;
		$literal_bytes       = 0;
		while ( ++$guard < 100000 ) {
			$line = $this->read_line();
			if ( is_wp_error( $line ) ) {
				return $line;
			}
			if ( strlen( $line ) + 1 > self::MAX_RESPONSE_BYTES - strlen( $buffer ) ) {
				$this->close();
				return new \WP_Error( 'ahx_dms_mail_overflow', __( 'The mail server response was too large.', 'ahx-wp-dms' ) );
			}
			// Literal announcement: {1234} at end of line.
			if ( preg_match( '/\{(\d+)\}\s*$/', $line, $m ) ) {
				$size = (int) $m[1];
				if ( $size > $literal_limit - $literal_bytes ) {
					$this->close();
					return new \WP_Error( 'ahx_dms_mail_overflow', __( 'The mail server response was too large.', 'ahx-wp-dms' ) );
				}
				$literal_bytes += $size;
				++$this->literal_count;
				$literal = $this->read_bytes( $size );
				if ( strlen( $literal ) !== $size ) {
					$this->close();
					return new \WP_Error( 'ahx_dms_mail_timeout', __( 'The mail server did not respond in time.', 'ahx-wp-dms' ) );
				}
				if ( 1 === $this->literal_count ) {
					$this->last_literal = $literal;
				}
				$buffer .= $line . "\n";
				continue;
			}
			$buffer .= $line . "\n";
			if ( 0 === strpos( $line, $tag . ' ' ) ) {
				if ( preg_match( '/^' . preg_quote( $tag, '/' ) . ' (?i:OK)(?: |$)/', $line ) ) {
					return $buffer;
				}
				if ( preg_match( '/^' . preg_quote( $tag, '/' ) . ' (NO|BAD)(?: |$)/i', $line, $status ) ) {
					$this->last_rejection = strtoupper( $status[1] );
					return new \WP_Error( 'ahx_dms_mail_command', __( 'The mail server rejected a command.', 'ahx-wp-dms' ) );
				}
				$this->close();
				return new \WP_Error( 'ahx_dms_mail_protocol', __( 'The mail server sent an invalid response.', 'ahx-wp-dms' ) );
			}
		}
		$this->close();
		return new \WP_Error( 'ahx_dms_mail_overflow', __( 'The mail server response was too large.', 'ahx-wp-dms' ) );
	}

	/**
	 * Reads one CRLF-terminated line.
	 *
	 * @return string|\WP_Error
	 */
	private function read_line() {
		if ( null === $this->stream ) {
			return new \WP_Error( 'ahx_dms_mail_notconnected', __( 'Not connected to the mail server.', 'ahx-wp-dms' ) );
		}
		$line = '';
		while ( true ) {
			$chunk = fgets( $this->stream, min( 16384, self::MAX_RESPONSE_BYTES + 3 - strlen( $line ) ) );
			if ( false === $chunk || '' === $chunk ) {
				$this->close();
				return new \WP_Error( 'ahx_dms_mail_timeout', __( 'The mail server did not respond in time.', 'ahx-wp-dms' ) );
			}
			$line .= $chunk;
			if ( strlen( $line ) > self::MAX_RESPONSE_BYTES + 1 ) {
				$this->close();
				return new \WP_Error( 'ahx_dms_mail_overflow', __( 'The mail server response was too large.', 'ahx-wp-dms' ) );
			}
			if ( str_ends_with( $line, "\n" ) ) {
				$content = substr( $line, 0, -2 );
				if ( ! str_ends_with( $line, "\r\n" ) || '' === $content || str_contains( $content, "\r" ) || str_contains( $content, "\0" ) ) {
					$this->close();
					return new \WP_Error( 'ahx_dms_mail_protocol', __( 'The mail server sent an invalid response.', 'ahx-wp-dms' ) );
				}
				return $content;
			}
		}
	}

	/**
	 * Reads exactly $size bytes.
	 *
	 * @param int $size Byte count.
	 */
	private function read_bytes( int $size ): string {
		$data      = '';
		$remaining = $size;
		while ( null !== $this->stream && $remaining > 0 ) {
			$chunk = fread( $this->stream, min( 65536, $remaining ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Raw protocol socket read.
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$data      .= $chunk;
			$remaining -= strlen( $chunk );
		}
		return $data;
	}

	/**
	 * Quotes an IMAP string argument.
	 *
	 * @param string $value Raw value.
	 */
	private function quote( string $value ): string {
		return '"' . addcslashes( $value, '\\"' ) . '"';
	}

	/**
	 * Closes the stream.
	 */
	private function close(): void {
		$this->uid_validity = null;
		if ( null !== $this->stream ) {
			fclose( $this->stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Raw protocol socket close.
			$this->stream = null;
		}
	}
}
