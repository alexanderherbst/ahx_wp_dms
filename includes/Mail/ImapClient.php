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
 * needs: LOGIN, SELECT, UID SEARCH, UID FETCH, UID STORE, EXPUNGE, LOGOUT.
 * Works with implicit TLS (ssl), STARTTLS (tls) or plain connections.
 */
final class ImapClient {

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
	 * Connects to the server.
	 *
	 * @param string $host       Host name.
	 * @param int    $port       Port.
	 * @param string $encryption ssl|tls|none.
	 * @param int    $timeout    Timeout in seconds.
	 * @return true|\WP_Error
	 */
	public function connect( string $host, int $port, string $encryption = 'ssl', int $timeout = 15 ) {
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
		if ( 0 !== strpos( $greeting, '* OK' ) && 0 !== strpos( $greeting, '* PREAUTH' ) ) {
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
	 * @return int|\WP_Error Number of messages.
	 */
	public function select_mailbox( string $mailbox ) {
		$response = $this->command( 'SELECT ' . $this->quote( $mailbox ) );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'ahx_dms_mail_mailbox', __( 'The mailbox could not be opened.', 'ahx-wp-dms' ) );
		}
		if ( preg_match( '/\* (\d+) EXISTS/', $response, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	/**
	 * Returns UIDs of unseen messages.
	 *
	 * @return int[]|\WP_Error
	 */
	public function search_unseen() {
		$response = $this->command( 'UID SEARCH UNSEEN' );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( preg_match( '/\* SEARCH([0-9 ]*)/', $response, $m ) ) {
			$ids = array_filter( array_map( 'intval', preg_split( '/\s+/', trim( $m[1] ) ) ) );
			return array_values( $ids );
		}
		return array();
	}

	/**
	 * Fetches the raw RFC 822 message for a UID.
	 *
	 * @param int $uid Message UID.
	 * @return string|\WP_Error Raw message.
	 */
	public function fetch_message( int $uid ) {
		$result = $this->command( sprintf( 'UID FETCH %d BODY.PEEK[]', $uid ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		// The literal content was collected by read_response(); it is the largest literal.
		if ( '' === $this->last_literal ) {
			return new \WP_Error( 'ahx_dms_mail_fetch', __( 'The message could not be fetched.', 'ahx-wp-dms' ) );
		}
		return $this->last_literal;
	}

	/**
	 * Marks a message as seen.
	 *
	 * @param int $uid Message UID.
	 */
	public function mark_seen( int $uid ): void {
		$this->command( sprintf( 'UID STORE %d +FLAGS (\Seen)', $uid ) );
	}

	/**
	 * Deletes a message.
	 *
	 * @param int $uid Message UID.
	 */
	public function delete_message( int $uid ): void {
		$this->command( sprintf( 'UID STORE %d +FLAGS (\Deleted)', $uid ) );
		$this->command( 'EXPUNGE' );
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
	 * Last literal payload collected during read_response().
	 *
	 * @var string
	 */
	private string $last_literal = '';

	/**
	 * Sends a command and reads the complete response.
	 *
	 * @param string $command IMAP command without tag.
	 * @return string|\WP_Error Untagged response lines on OK.
	 */
	private function command( string $command ) {
		if ( null === $this->stream ) {
			return new \WP_Error( 'ahx_dms_mail_notconnected', __( 'Not connected to the mail server.', 'ahx-wp-dms' ) );
		}
		++$this->counter;
		$tag = sprintf( 'A%04d', $this->counter );
		fwrite( $this->stream, $tag . ' ' . $command . "\r\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Raw protocol socket write.
		return $this->read_response( $tag );
	}

	/**
	 * Reads lines (and literals) until the tagged completion line.
	 *
	 * @param string $tag Command tag.
	 * @return string|\WP_Error
	 */
	private function read_response( string $tag ) {
		$buffer             = '';
		$this->last_literal = '';
		$guard              = 0;
		while ( ++$guard < 100000 ) {
			$line = $this->read_line();
			if ( '' === $line ) {
				return new \WP_Error( 'ahx_dms_mail_timeout', __( 'The mail server did not respond in time.', 'ahx-wp-dms' ) );
			}
			// Literal announcement: {1234} at end of line.
			if ( preg_match( '/\{(\d+)\}\s*$/', $line, $m ) ) {
				$size    = (int) $m[1];
				$literal = $this->read_bytes( $size );
				if ( strlen( $literal ) > strlen( $this->last_literal ) ) {
					$this->last_literal = $literal;
				}
				$buffer .= $line . "\n";
				continue;
			}
			$buffer .= $line . "\n";
			if ( 0 === strpos( $line, $tag . ' ' ) ) {
				if ( 0 === strpos( $line, $tag . ' OK' ) ) {
					return $buffer;
				}
				return new \WP_Error( 'ahx_dms_mail_command', __( 'The mail server rejected a command.', 'ahx-wp-dms' ) );
			}
		}
		return new \WP_Error( 'ahx_dms_mail_overflow', __( 'The mail server response was too large.', 'ahx-wp-dms' ) );
	}

	/**
	 * Reads one CRLF-terminated line.
	 */
	private function read_line(): string {
		if ( null === $this->stream ) {
			return '';
		}
		$line = fgets( $this->stream, 16384 );
		return false === $line ? '' : rtrim( $line, "\r\n" );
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
		if ( null !== $this->stream ) {
			fclose( $this->stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Raw protocol socket close.
			$this->stream = null;
		}
	}
}
