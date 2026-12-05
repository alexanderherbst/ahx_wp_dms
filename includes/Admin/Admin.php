<?php
/**
 * Admin UI: menu, assets, form handlers and page dispatch.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Admin;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Plugin;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Security\SecretBox;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the complete wp-admin experience of the DMS.
 */
final class Admin {

	public const PAGE_DOCUMENTS = 'ahx-dms';
	public const PAGE_UPLOAD    = 'ahx-dms-upload';
	public const PAGE_DOCUMENT  = 'ahx-dms-document';
	public const PAGE_IMPORT    = 'ahx-dms-import';
	public const PAGE_FIELDS    = 'ahx-dms-fields';
	public const PAGE_AUDIT     = 'ahx-dms-audit';
	public const PAGE_SETTINGS  = 'ahx-dms-settings';

	/**
	 * Plugin container.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Hook suffixes of the plugin's own screens.
	 *
	 * @var string[]
	 */
	private array $screen_hooks = array();

	/**
	 * Constructor.
	 *
	 * @param Plugin $plugin Plugin container.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers admin hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_notices' ) );

		$handlers = array(
			'ahx_dms_upload'        => 'handle_upload',
			'ahx_dms_save_document' => 'handle_save_document',
			'ahx_dms_doc_action'    => 'handle_doc_action',
			'ahx_dms_save_settings' => 'handle_save_settings',
			'ahx_dms_field_save'    => 'handle_field_save',
			'ahx_dms_field_delete'  => 'handle_field_delete',
			'ahx_dms_media_import'  => 'handle_media_import',
			'ahx_dms_inbox_run'     => 'handle_inbox_run',
			'ahx_dms_mail_test'     => 'handle_mail_test',
			'ahx_dms_mail_run'      => 'handle_mail_run',
		);
		foreach ( $handlers as $action => $method ) {
			add_action( 'admin_post_' . $action, array( $this, $method ) );
		}
	}

	/**
	 * Registers the admin menu.
	 */
	public function register_menu(): void {
		$this->screen_hooks[] = (string) add_menu_page(
			__( 'AHX DMS', 'ahx-wp-dms' ),
			__( 'AHX DMS', 'ahx-wp-dms' ),
			Capabilities::READ,
			self::PAGE_DOCUMENTS,
			array( $this, 'render_documents_page' ),
			'dashicons-media-document',
			26
		);
		$this->screen_hooks[] = (string) add_submenu_page(
			self::PAGE_DOCUMENTS,
			__( 'Documents', 'ahx-wp-dms' ),
			__( 'Documents', 'ahx-wp-dms' ),
			Capabilities::READ,
			self::PAGE_DOCUMENTS,
			array( $this, 'render_documents_page' )
		);
		$this->screen_hooks[] = (string) add_submenu_page(
			self::PAGE_DOCUMENTS,
			__( 'Capture Documents', 'ahx-wp-dms' ),
			__( 'Capture', 'ahx-wp-dms' ),
			Capabilities::UPLOAD,
			self::PAGE_UPLOAD,
			array( $this, 'render_upload_page' )
		);
		$this->screen_hooks[] = (string) add_submenu_page(
			self::PAGE_DOCUMENTS,
			__( 'Import', 'ahx-wp-dms' ),
			__( 'Import', 'ahx-wp-dms' ),
			Capabilities::UPLOAD,
			self::PAGE_IMPORT,
			array( $this, 'render_import_page' )
		);
		$this->screen_hooks[] = (string) add_submenu_page(
			self::PAGE_DOCUMENTS,
			__( 'Custom Fields', 'ahx-wp-dms' ),
			__( 'Custom Fields', 'ahx-wp-dms' ),
			Capabilities::MANAGE_FIELDS,
			self::PAGE_FIELDS,
			array( $this, 'render_fields_page' )
		);
		$this->screen_hooks[] = (string) add_submenu_page(
			self::PAGE_DOCUMENTS,
			__( 'Audit Log', 'ahx-wp-dms' ),
			__( 'Audit Log', 'ahx-wp-dms' ),
			Capabilities::VIEW_AUDIT,
			self::PAGE_AUDIT,
			array( $this, 'render_audit_page' )
		);
		$this->screen_hooks[] = (string) add_submenu_page(
			self::PAGE_DOCUMENTS,
			__( 'Settings', 'ahx-wp-dms' ),
			__( 'Settings', 'ahx-wp-dms' ),
			Capabilities::MANAGE_SETTINGS,
			self::PAGE_SETTINGS,
			array( $this, 'render_settings_page' )
		);
		// Hidden detail page (no menu entry).
		$this->screen_hooks[] = (string) add_submenu_page(
			'',
			__( 'Document', 'ahx-wp-dms' ),
			__( 'Document', 'ahx-wp-dms' ),
			Capabilities::READ,
			self::PAGE_DOCUMENT,
			array( $this, 'render_document_page' )
		);

		// Taxonomy management links.
		foreach ( array(
			PostTypes::TAX_CATEGORY      => __( 'Categories', 'ahx-wp-dms' ),
			PostTypes::TAX_TAG           => __( 'Tags', 'ahx-wp-dms' ),
			PostTypes::TAX_CORRESPONDENT => __( 'Correspondents', 'ahx-wp-dms' ),
		) as $taxonomy => $label ) {
			add_submenu_page(
				self::PAGE_DOCUMENTS,
				$label,
				$label,
				Capabilities::EDIT,
				'edit-tags.php?taxonomy=' . $taxonomy . '&post_type=' . PostTypes::POST_TYPE
			);
		}
	}

	/**
	 * Keeps the DMS menu highlighted on taxonomy screens.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function is_own_screen( string $hook ): bool {
		return in_array( $hook, $this->screen_hooks, true );
	}

	/**
	 * Enqueues CSS/JS only on plugin screens.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( ! $this->is_own_screen( $hook ) ) {
			return;
		}
		wp_enqueue_style(
			'ahx-dms-admin',
			AHX_DMS_URL . 'assets/css/admin.css',
			array(),
			AHX_DMS_VERSION
		);
		wp_enqueue_script(
			'ahx-dms-admin',
			AHX_DMS_URL . 'assets/js/admin.js',
			array(),
			AHX_DMS_VERSION,
			true
		);
		wp_localize_script(
			'ahx-dms-admin',
			'ahxDms',
			array(
				'restUrl'   => esc_url_raw( rest_url( 'ahx-dms/v1' ) ),
				'restNonce' => wp_create_nonce( 'wp_rest' ),
				'maxBytes'  => $this->plugin->mime_validator()->max_upload_bytes(),
				'i18n'      => array(
					'uploading'     => __( 'Uploading…', 'ahx-wp-dms' ),
					'done'          => __( 'Done', 'ahx-wp-dms' ),
					'failed'        => __( 'Failed', 'ahx-wp-dms' ),
					'tooLarge'      => __( 'File is too large.', 'ahx-wp-dms' ),
					'duplicateHint' => __( 'Possible duplicate of document #', 'ahx-wp-dms' ),
					'dropHere'      => __( 'Drop files here', 'ahx-wp-dms' ),
				),
			)
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Page rendering
	 * ------------------------------------------------------------------
	 */

	/**
	 * Renders the documents list page.
	 */
	public function render_documents_page(): void {
		$this->require_cap( Capabilities::READ );
		$list_table = new DocumentsListTable( $this->plugin );
		$list_table->process_bulk_action();
		$list_table->prepare_items();
		$this->render_template( 'documents-page', array( 'list_table' => $list_table ) );
	}

	/**
	 * Renders the capture/upload page.
	 */
	public function render_upload_page(): void {
		$this->require_cap( Capabilities::UPLOAD );
		$this->render_template(
			'upload-page',
			array(
				'categories' => $this->term_choices( PostTypes::TAX_CATEGORY ),
				'max_mb'     => (int) floor( $this->plugin->mime_validator()->max_upload_bytes() / MB_IN_BYTES ),
				'extensions' => array_keys( $this->plugin->mime_validator()->allowed() ),
			)
		);
	}

	/**
	 * Renders the document detail page.
	 */
	public function render_document_page(): void {
		$this->require_cap( Capabilities::READ );
		$document_id = isset( $_GET['doc'] ) ? absint( $_GET['doc'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view; capability checked above.
		$document    = $document_id > 0 ? $this->plugin->documents()->get( $document_id ) : null;
		if ( null === $document ) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), 404 );
		}
		$audit = $this->plugin->audit_repository()->query(
			array(
				'document_id' => $document_id,
				'per_page'    => 20,
			)
		);
		$this->render_template(
			'document-edit-page',
			array(
				'document'     => $document,
				'versions'     => $this->plugin->versions()->for_document( $document_id ),
				'audit'        => $audit['rows'],
				'categories'   => $this->term_choices( PostTypes::TAX_CATEGORY ),
				'fields'       => $this->plugin->fields()->all( true ),
				'is_protected' => $this->plugin->retention()->is_protected( $document_id ),
			)
		);
	}

	/**
	 * Renders the import page.
	 */
	public function render_import_page(): void {
		$this->require_cap( Capabilities::UPLOAD );
		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 50,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$this->render_template(
			'import-page',
			array(
				'attachments'   => $attachments,
				'inbox_dir'     => $this->plugin->storage()->inbox_dir(),
				'inbox_enabled' => (bool) $this->plugin->options()->get( 'inbox_enabled' ),
			)
		);
	}

	/**
	 * Renders the custom fields page.
	 */
	public function render_fields_page(): void {
		$this->require_cap( Capabilities::MANAGE_FIELDS );
		$edit_id = isset( $_GET['field'] ) ? absint( $_GET['field'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view; capability checked above.
		$this->render_template(
			'fields-page',
			array(
				'fields'     => $this->plugin->fields()->all( false ),
				'edit_field' => $edit_id > 0 ? $this->plugin->fields()->get( $edit_id ) : null,
			)
		);
	}

	/**
	 * Renders the audit log page.
	 */
	public function render_audit_page(): void {
		$this->require_cap( Capabilities::VIEW_AUDIT );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters; capability checked above.
		$filters = array(
			'document_id' => isset( $_GET['doc'] ) ? absint( $_GET['doc'] ) : 0,
			'action'      => isset( $_GET['audit_action'] ) ? sanitize_key( wp_unslash( $_GET['audit_action'] ) ) : '',
			'paged'       => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
			'per_page'    => 50,
		);
		// phpcs:enable
		$result = $this->plugin->audit_repository()->query( $filters );
		$this->render_template(
			'audit-page',
			array(
				'rows'    => $result['rows'],
				'total'   => $result['total'],
				'filters' => $filters,
			)
		);
	}

	/**
	 * Renders the settings page.
	 */
	public function render_settings_page(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		$this->render_template(
			'settings-page',
			array(
				'options'          => $this->plugin->options()->all(),
				'categories'       => $this->term_choices( PostTypes::TAX_CATEGORY ),
				'inbox_dir'        => $this->plugin->storage()->inbox_dir(),
				'sodium_available' => SecretBox::available(),
				'retention_review' => $this->plugin->retention()->review_list(),
			)
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Form handlers (admin-post.php)
	 * ------------------------------------------------------------------
	 */

	/**
	 * Classic (non-JS) multi file upload fallback.
	 */
	public function handle_upload(): void {
		$this->require_cap( Capabilities::UPLOAD );
		check_admin_referer( 'ahx_dms_upload', 'ahx_dms_nonce' );
		if ( ! $this->plugin->rate_limiter()->allow( 'upload', 120, 300 ) ) {
			$this->redirect_with( self::PAGE_UPLOAD, 'rate_limited' );
		}

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- $_FILES is validated per entry below; names are sanitized with sanitize_file_name().
		$files = isset( $_FILES['ahx_dms_files'] ) ? (array) $_FILES['ahx_dms_files'] : array();
		// phpcs:enable
		if ( empty( $files['name'] ) || ! is_array( $files['name'] ) ) {
			$this->redirect_with( self::PAGE_UPLOAD, 'no_file' );
		}

		$category = isset( $_POST['category'] ) ? absint( $_POST['category'] ) : 0;
		$meta     = $category > 0 ? array( 'categories' => array( $category ) ) : array();

		$ok     = 0;
		$failed = 0;
		$count  = count( $files['name'] );
		for ( $i = 0; $i < $count; $i++ ) {
			$tmp  = (string) ( $files['tmp_name'][ $i ] ?? '' );
			$name = sanitize_file_name( (string) ( $files['name'][ $i ] ?? '' ) );
			$err  = (int) ( $files['error'][ $i ] ?? UPLOAD_ERR_NO_FILE );
			if ( UPLOAD_ERR_OK !== $err || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
				if ( UPLOAD_ERR_NO_FILE !== $err ) {
					++$failed;
				}
				continue;
			}
			$result = $this->plugin->upload()->ingest_new_document( $tmp, $name, $meta, 'upload', true );
			if ( is_wp_error( $result ) ) {
				++$failed;
			} else {
				$this->plugin->retention()->apply_default_retention( (int) $result['document_id'] );
				++$ok;
			}
		}
		$this->redirect_with(
			self::PAGE_UPLOAD,
			$failed > 0 ? 'upload_partial' : 'upload_ok',
			array(
				'ok'     => $ok,
				'failed' => $failed,
			)
		);
	}

	/**
	 * Saves document metadata.
	 */
	public function handle_save_document(): void {
		$this->require_cap( Capabilities::EDIT );
		check_admin_referer( 'ahx_dms_save_document', 'ahx_dms_nonce' );

		$document_id = isset( $_POST['document_id'] ) ? absint( $_POST['document_id'] ) : 0;
		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), 404 );
		}

		$data = array(
			'title'          => isset( $_POST['doc_title'] ) ? sanitize_text_field( wp_unslash( $_POST['doc_title'] ) ) : '',
			'doc_date'       => isset( $_POST['doc_date'] ) ? sanitize_text_field( wp_unslash( $_POST['doc_date'] ) ) : '',
			'reference'      => isset( $_POST['reference'] ) ? sanitize_text_field( wp_unslash( $_POST['reference'] ) ) : '',
			'amount'         => isset( $_POST['amount'] ) ? sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : '',
			'currency'       => isset( $_POST['currency'] ) ? sanitize_text_field( wp_unslash( $_POST['currency'] ) ) : '',
			'due_date'       => isset( $_POST['due_date'] ) ? sanitize_text_field( wp_unslash( $_POST['due_date'] ) ) : '',
			'notes'          => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
			'categories'     => isset( $_POST['categories'] ) ? array_map( 'absint', (array) $_POST['categories'] ) : array(),
			'tags'           => $this->split_list( isset( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '' ),
			'correspondents' => $this->split_list( isset( $_POST['correspondents'] ) ? sanitize_text_field( wp_unslash( $_POST['correspondents'] ) ) : '' ),
		);

		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) && isset( $_POST['retention_until'] ) ) {
			$data['retention_until'] = sanitize_text_field( wp_unslash( $_POST['retention_until'] ) );
		}

		if ( isset( $_POST['custom_fields'] ) && is_array( $_POST['custom_fields'] ) ) {
			$custom = array();
			foreach ( wp_unslash( $_POST['custom_fields'] ) as $key => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Keys and values sanitized below.
				$custom[ sanitize_key( (string) $key ) ] = sanitize_text_field( (string) $value );
			}
			$data['custom_fields'] = $custom;
		}

		$result = $this->plugin->documents()->update( $document_id, $data );
		if ( is_wp_error( $result ) ) {
			$this->redirect_with( self::PAGE_DOCUMENT, 'save_failed', array( 'doc' => $document_id ) );
		}
		$this->plugin->audit()->log( AuditLogger::ACTION_UPDATED, $document_id, 0, array( 'via' => 'admin' ) );
		$this->redirect_with( self::PAGE_DOCUMENT, 'saved', array( 'doc' => $document_id ) );
	}

	/**
	 * Trash / restore / delete a single document.
	 */
	public function handle_doc_action(): void {
		$document_id = isset( $_GET['doc'] ) ? absint( $_GET['doc'] ) : 0;
		$task        = isset( $_GET['task'] ) ? sanitize_key( wp_unslash( $_GET['task'] ) ) : '';
		check_admin_referer( 'ahx_dms_doc_action_' . $document_id );

		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), 404 );
		}

		switch ( $task ) {
			case 'trash':
				$this->require_cap( Capabilities::DELETE );
				$this->plugin->documents()->trash( $document_id );
				$this->redirect_with( self::PAGE_DOCUMENTS, 'trashed' );
				break;
			case 'restore':
				$this->require_cap( Capabilities::DELETE );
				$this->plugin->documents()->restore( $document_id );
				$this->redirect_with( self::PAGE_DOCUMENTS, 'restored' );
				break;
			case 'delete':
				$this->require_cap( Capabilities::DELETE );
				if ( $this->plugin->retention()->is_protected( $document_id ) ) {
					$this->redirect_with( self::PAGE_DOCUMENTS, 'retention_protected' );
				}
				$this->plugin->documents()->delete_permanently( $document_id );
				$this->redirect_with( self::PAGE_DOCUMENTS, 'deleted' );
				break;
			default:
				wp_die( esc_html__( 'Unknown action.', 'ahx-wp-dms' ), 400 );
		}
	}

	/**
	 * Saves plugin settings.
	 */
	public function handle_save_settings(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_save_settings', 'ahx_dms_nonce' );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- All values pass through Options::sanitize().
		$raw = wp_unslash( $_POST );
		// phpcs:enable
		$values = array(
			'allowed_types'            => isset( $raw['allowed_types'] ) ? (array) $raw['allowed_types'] : array(),
			'max_upload_mb'            => $raw['max_upload_mb'] ?? 50,
			'inbox_enabled'            => ! empty( $raw['inbox_enabled'] ),
			'inbox_default_category'   => $raw['inbox_default_category'] ?? 0,
			'retention_default_years'  => $raw['retention_default_years'] ?? 0,
			'store_ip_in_audit'        => ! empty( $raw['store_ip_in_audit'] ),
			'delete_data_on_uninstall' => ! empty( $raw['delete_data_on_uninstall'] ),
			'mail_enabled'             => ! empty( $raw['mail_enabled'] ),
			'mail_host'                => $raw['mail_host'] ?? '',
			'mail_port'                => $raw['mail_port'] ?? 993,
			'mail_encryption'          => $raw['mail_encryption'] ?? 'ssl',
			'mail_username'            => $raw['mail_username'] ?? '',
			'mail_mailbox'             => $raw['mail_mailbox'] ?? 'INBOX',
			'mail_mode'                => $raw['mail_mode'] ?? 'both',
			'mail_after'               => $raw['mail_after'] ?? 'mark_seen',
		);

		// The password field is write-only: empty input keeps the stored secret.
		$password = isset( $raw['mail_password'] ) ? (string) $raw['mail_password'] : '';
		if ( '' !== $password ) {
			$values['mail_password_enc'] = SecretBox::encrypt( $password );
		}

		$this->plugin->options()->update( $values );
		$this->plugin->audit()->log( AuditLogger::ACTION_SETTINGS_SAVED );
		$this->redirect_with( self::PAGE_SETTINGS, 'settings_saved' );
	}

	/**
	 * Creates or updates a custom field definition.
	 */
	public function handle_field_save(): void {
		$this->require_cap( Capabilities::MANAGE_FIELDS );
		check_admin_referer( 'ahx_dms_field_save', 'ahx_dms_nonce' );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Values are sanitized in FieldRepository::sanitize().
		$raw = wp_unslash( $_POST );
		// phpcs:enable
		$data = array(
			'field_key'     => $raw['field_key'] ?? '',
			'label'         => $raw['label'] ?? '',
			'field_type'    => $raw['field_type'] ?? 'text',
			'field_options' => $raw['field_options'] ?? '',
			'sort_order'    => $raw['sort_order'] ?? 0,
			'is_active'     => ! empty( $raw['is_active'] ),
		);

		$field_id = isset( $raw['field_id'] ) ? absint( $raw['field_id'] ) : 0;
		$result   = $field_id > 0
			? $this->plugin->fields()->update( $field_id, $data )
			: $this->plugin->fields()->create( $data );

		$this->redirect_with( self::PAGE_FIELDS, is_wp_error( $result ) ? 'field_failed' : 'field_saved' );
	}

	/**
	 * Deletes a custom field definition.
	 */
	public function handle_field_delete(): void {
		$this->require_cap( Capabilities::MANAGE_FIELDS );
		$field_id = isset( $_GET['field'] ) ? absint( $_GET['field'] ) : 0;
		check_admin_referer( 'ahx_dms_field_delete_' . $field_id );
		$this->plugin->fields()->delete( $field_id );
		$this->redirect_with( self::PAGE_FIELDS, 'field_deleted' );
	}

	/**
	 * Imports selected media library attachments.
	 */
	public function handle_media_import(): void {
		$this->require_cap( Capabilities::UPLOAD );
		check_admin_referer( 'ahx_dms_media_import', 'ahx_dms_nonce' );

		$ids    = isset( $_POST['attachment_ids'] ) ? array_map( 'absint', (array) $_POST['attachment_ids'] ) : array();
		$ok     = 0;
		$failed = 0;
		foreach ( $ids as $attachment_id ) {
			if ( $attachment_id <= 0 ) {
				continue;
			}
			$result = $this->plugin->media_import()->import( $attachment_id );
			if ( is_wp_error( $result ) ) {
				++$failed;
			} else {
				$this->plugin->retention()->apply_default_retention( (int) $result['document_id'] );
				++$ok;
			}
		}
		$this->redirect_with(
			self::PAGE_IMPORT,
			$failed > 0 ? 'import_partial' : 'import_ok',
			array(
				'ok'     => $ok,
				'failed' => $failed,
			)
		);
	}

	/**
	 * Runs the inbox import manually.
	 */
	public function handle_inbox_run(): void {
		$this->require_cap( Capabilities::UPLOAD );
		check_admin_referer( 'ahx_dms_inbox_run' );
		$result = $this->plugin->inbox()->run();
		$this->redirect_with(
			self::PAGE_IMPORT,
			'inbox_done',
			array(
				'ok'     => $result['imported'],
				'failed' => $result['failed'],
			)
		);
	}

	/**
	 * Tests the mailbox connection.
	 */
	public function handle_mail_test(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_mail_test' );
		$result = $this->plugin->mail()->test_connection();
		if ( is_wp_error( $result ) ) {
			$this->redirect_with( self::PAGE_SETTINGS, 'mail_test_failed' );
		}
		$this->redirect_with( self::PAGE_SETTINGS, 'mail_test_ok', array( 'messages' => (int) $result['messages'] ) );
	}

	/**
	 * Fetches mail manually.
	 */
	public function handle_mail_run(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_mail_run' );
		$result = $this->plugin->mail()->run();
		if ( is_wp_error( $result ) ) {
			$this->redirect_with( self::PAGE_SETTINGS, 'mail_run_failed' );
		}
		$this->redirect_with(
			self::PAGE_SETTINGS,
			'mail_run_ok',
			array(
				'ok'     => (int) $result['documents'],
				'failed' => (int) $result['failed'],
			)
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------
	 */

	/**
	 * Renders admin notices based on the msg query arg of plugin pages.
	 */
	public function render_notices(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only notices derived from redirect codes.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$msg  = isset( $_GET['ahx_dms_msg'] ) ? sanitize_key( wp_unslash( $_GET['ahx_dms_msg'] ) ) : '';
		$ok   = isset( $_GET['ok'] ) ? absint( $_GET['ok'] ) : 0;
		$fail = isset( $_GET['failed'] ) ? absint( $_GET['failed'] ) : 0;
		$msgs = isset( $_GET['messages'] ) ? absint( $_GET['messages'] ) : 0;
		// phpcs:enable
		if ( '' === $msg || 0 !== strpos( $page, 'ahx-dms' ) ) {
			return;
		}

		$map = array(
			'upload_ok'           => array( 'success', sprintf( /* translators: %d: number of documents */ __( '%d document(s) captured successfully.', 'ahx-wp-dms' ), $ok ) ),
			'upload_partial'      => array( 'warning', sprintf( /* translators: 1: succeeded count, 2: failed count */ __( '%1$d document(s) captured, %2$d failed.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'no_file'             => array( 'error', __( 'No file was selected.', 'ahx-wp-dms' ) ),
			'rate_limited'        => array( 'error', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ) ),
			'saved'               => array( 'success', __( 'Document saved.', 'ahx-wp-dms' ) ),
			'save_failed'         => array( 'error', __( 'The document could not be saved.', 'ahx-wp-dms' ) ),
			'trashed'             => array( 'success', __( 'Document moved to trash.', 'ahx-wp-dms' ) ),
			'restored'            => array( 'success', __( 'Document restored.', 'ahx-wp-dms' ) ),
			'deleted'             => array( 'success', __( 'Document deleted permanently.', 'ahx-wp-dms' ) ),
			'retention_protected' => array( 'error', __( 'This document is protected by its retention period and cannot be deleted permanently yet.', 'ahx-wp-dms' ) ),
			'settings_saved'      => array( 'success', __( 'Settings saved.', 'ahx-wp-dms' ) ),
			'field_saved'         => array( 'success', __( 'Field saved.', 'ahx-wp-dms' ) ),
			'field_failed'        => array( 'error', __( 'The field could not be saved. Please check key and label.', 'ahx-wp-dms' ) ),
			'field_deleted'       => array( 'success', __( 'Field deleted.', 'ahx-wp-dms' ) ),
			'import_ok'           => array( 'success', sprintf( /* translators: %d: number of documents */ __( '%d file(s) imported.', 'ahx-wp-dms' ), $ok ) ),
			'import_partial'      => array( 'warning', sprintf( /* translators: 1: succeeded count, 2: failed count */ __( '%1$d file(s) imported, %2$d failed.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'inbox_done'          => array( 'success', sprintf( /* translators: 1: succeeded count, 2: failed count */ __( 'Inbox processed: %1$d imported, %2$d failed.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'mail_test_ok'        => array( 'success', sprintf( /* translators: %d: number of messages */ __( 'Mailbox connection successful (%d messages in mailbox).', 'ahx-wp-dms' ), $msgs ) ),
			'mail_test_failed'    => array( 'error', __( 'The mailbox connection failed. Please check the settings.', 'ahx-wp-dms' ) ),
			'mail_run_ok'         => array( 'success', sprintf( /* translators: 1: documents created, 2: failed count */ __( 'Mail fetch finished: %1$d document(s) created, %2$d failed.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'mail_run_failed'     => array( 'error', __( 'The mail fetch failed. Please check the settings.', 'ahx-wp-dms' ) ),
		);
		if ( ! isset( $map[ $msg ] ) ) {
			return;
		}
		list( $type, $text ) = $map[ $msg ];
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $text )
		);
	}

	/**
	 * Loads a template from templates/.
	 *
	 * @param string               $template Template name without extension.
	 * @param array<string, mixed> $context  Variables available to the template.
	 */
	private function render_template( string $template, array $context = array() ): void {
		$file = AHX_DMS_DIR . 'templates/' . $template . '.php';
		if ( ! file_exists( $file ) ) {
			return;
		}
		// Make $context entries available as variables.
		extract( $context, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Controlled template context.
		include $file;
	}

	/**
	 * Returns id => name choices of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return array<int, string>
	 */
	private function term_choices( string $taxonomy ): array {
		$terms   = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		$choices = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$choices[ (int) $term->term_id ] = $term->name;
			}
		}
		return $choices;
	}

	/**
	 * Splits a comma separated list into trimmed values.
	 *
	 * @param string $value Raw list.
	 * @return string[]
	 */
	private function split_list( string $value ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );
	}

	/**
	 * Dies when the current user lacks a capability.
	 *
	 * @param string $capability Required capability.
	 */
	private function require_cap( string $capability ): void {
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'ahx-wp-dms' ), 403 );
		}
	}

	/**
	 * Redirects back to a plugin page with a message code.
	 *
	 * @param string               $page Page slug.
	 * @param string               $msg  Message code.
	 * @param array<string, mixed> $args Extra query args.
	 */
	private function redirect_with( string $page, string $msg, array $args = array() ): void {
		$url = add_query_arg(
			array_merge(
				array(
					'page'        => $page,
					'ahx_dms_msg' => $msg,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
}
