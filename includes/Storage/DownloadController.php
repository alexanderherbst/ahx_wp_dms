<?php
/**
 * Secure download controller for stored documents.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Storage;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Mail\MessagePreview;
use AHX\DMS\Plugin;
use AHX\DMS\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Streams stored files to authorized users via admin-post.php.
 * Files are never exposed by direct URL.
 */
final class DownloadController {

	public const ACTION = 'ahx_dms_download';
	public const NONCE  = 'ahx_dms_download_nonce';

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
	 * Registers handlers so expired preview sessions receive protected error responses.
	 */
	public function register_hooks(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Builds a raw nonce-protected download URL for contextual escaping by callers.
	 *
	 * @param int  $version_id Version id.
	 * @param bool $inline     Inline display (preview) instead of attachment.
	 */
	public static function url( int $version_id, bool $inline = false ): string {
		$args = array(
			'action'   => self::ACTION,
			'version'  => $version_id,
			'_wpnonce' => wp_create_nonce( self::NONCE ),
		);
		if ( $inline ) {
			$args['disposition'] = 'inline';
		}
		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Validates the request and streams the file.
	 */
	public function handle(): void {
		$inline_requested = 'inline' === ( isset( $_GET['disposition'] ) ? sanitize_key( wp_unslash( $_GET['disposition'] ) ) : '' );
		if ( $inline_requested ) {
			header( "Content-Security-Policy: default-src 'none'; base-uri 'none'; form-action 'none'", false );
			header( 'X-Content-Type-Options: nosniff' );
		}
		if ( ! is_user_logged_in() || ! current_user_can( Capabilities::READ ) ) {
			wp_die( esc_html__( 'You are not allowed to download this file.', 'ahx-wp-dms' ), 403 );
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			wp_die( esc_html__( 'Security check failed. Please reload the page and try again.', 'ahx-wp-dms' ), 403 );
		}

		$version_id = isset( $_GET['version'] ) ? absint( $_GET['version'] ) : 0;
		$version    = $version_id > 0 ? $this->plugin->versions()->get( $version_id ) : null;
		if ( null === $version ) {
			wp_die( esc_html__( 'File not found.', 'ahx-wp-dms' ), 404 );
		}

		// IDOR protection: the version must belong to an existing, readable document.
		$document_id = (int) $version['document_id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
			wp_die( esc_html__( 'File not found.', 'ahx-wp-dms' ), 404 );
		}

		$absolute = $this->plugin->storage()->absolute_path( (string) $version['file_path'] );
		if ( is_wp_error( $absolute ) || ! is_readable( $absolute ) ) {
			wp_die( esc_html__( 'File not found.', 'ahx-wp-dms' ), 404 );
		}

		$email_preview = null;
		if ( $inline_requested && 'eml' === strtolower( pathinfo( (string) $version['file_path'], PATHINFO_EXTENSION ) ) ) {
			$email_preview = ( new MessagePreview() )->render( $absolute );
			if ( is_wp_error( $email_preview ) ) {
				$error_data = $email_preview->get_error_data();
				wp_die(
					esc_html( $email_preview->get_error_message() ),
					'',
					array( 'response' => is_array( $error_data ) ? (int) ( $error_data['status'] ?? 500 ) : 500 )
				);
			}
		}

		$disposition = $inline_requested ? 'inline' : 'attachment';
		// Only known-safe types may render inline; everything else is forced to download.
		$inline_safe = array( 'application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'text/plain' );
		$mime        = (string) $version['mime_type'];
		if ( 'inline' === $disposition && null === $email_preview && ! in_array( $mime, $inline_safe, true ) ) {
			$disposition = 'attachment';
		}

		$this->plugin->audit()->log(
			AuditLogger::ACTION_DOWNLOADED,
			$document_id,
			$version_id,
			array( 'disposition' => $disposition )
		);

		$filename = sanitize_file_name( (string) $version['original_filename'] );
		if ( '' === $filename ) {
			$filename = 'document-' . $version_id;
		}

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );
		if ( null !== $email_preview ) {
			header( 'Content-Type: text/plain; charset=UTF-8' );
			header( 'Content-Length: ' . strlen( $email_preview ) );
			header( 'Content-Disposition: inline; filename="email-preview.txt"' );
			echo $email_preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Served as text/plain with nosniff and a restrictive CSP.
			exit;
		}
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . (string) filesize( $absolute ) );
		header( "Content-Disposition: {$disposition}; filename=\"{$filename}\"" );

		// Stream in chunks to keep memory usage flat for large files.
		$handle = fopen( $absolute, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Controlled streaming of a validated plugin-owned file.
		if ( false !== $handle ) {
			while ( ! feof( $handle ) ) {
				$chunk = fread( $handle, 1024 * 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See above.
				if ( false === $chunk ) {
					break;
				}
				echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary file stream.
				if ( ob_get_level() > 0 ) {
					ob_flush();
				}
				flush();
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
		}
		exit;
	}
}
