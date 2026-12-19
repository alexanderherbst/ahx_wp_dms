<?php
/**
 * Frontend document browser.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Frontend;

use AHX\DMS\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Provides cache-safe markup and a separately authenticated session endpoint. */
final class Browser {
	/** Registers the shortcode and session endpoint. */
	public function register_hooks(): void {
		add_shortcode( 'ahx_dms', array( $this, 'render' ) );
		add_action( 'wp_ajax_ahx_dms_browser_session', array( $this, 'session' ) );
		add_action( 'wp_ajax_nopriv_ahx_dms_browser_session', array( $this, 'session' ) );
	}

	/** Returns generic markup without document data or user-specific nonces. */
	public function render(): string {
		wp_enqueue_style( 'ahx-dms-browser', AHX_DMS_URL . 'assets/css/browser.css', array(), AHX_DMS_VERSION . '-' . filemtime( AHX_DMS_DIR . 'assets/css/browser.css' ) );
		wp_enqueue_script( 'ahx-dms-type-fields', AHX_DMS_URL . 'assets/js/type-fields.js', array(), AHX_DMS_VERSION . '-' . filemtime( AHX_DMS_DIR . 'assets/js/type-fields.js' ), true );
		wp_enqueue_script( 'ahx-dms-browser', AHX_DMS_URL . 'assets/js/browser.js', array( 'ahx-dms-type-fields' ), AHX_DMS_VERSION . '-' . filemtime( AHX_DMS_DIR . 'assets/js/browser.js' ), true );
		ob_start();
		require AHX_DMS_DIR . 'templates/browser.php';
		return (string) ob_get_clean();
	}

	/** Returns session information only to authenticated DMS readers. */
	public function session(): void {
		nocache_headers();
		if ( ! is_user_logged_in() || ! current_user_can( Capabilities::READ ) ) {
			wp_send_json_error( array( 'message' => __( 'Sign in with a DMS account to view documents.', 'ahx-wp-dms' ) ), 403 );
		}
		wp_send_json_success(
			array(
				'rest'             => esc_url_raw( rest_url( 'ahx-dms/v1/' ) ),
				'preview_base'     => esc_url_raw( admin_url( 'admin-post.php' ) ),
				'nonce'            => wp_create_nonce( 'wp_rest' ),
				'edit'             => current_user_can( Capabilities::EDIT ),
				'upload'           => current_user_can( Capabilities::UPLOAD ),
				'delete'           => current_user_can( Capabilities::MANAGE_SETTINGS ) && current_user_can( 'manage_options' ),
				'delete_documents' => current_user_can( Capabilities::DELETE ),
			)
		);
	}
}
