<?php
/**
 * Admin UI: menu, assets, form handlers and page dispatch.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Admin;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Domain\DocumentRepository;
use AHX\DMS\Domain\DocumentTypeRules;
use AHX\DMS\Domain\FilingExceptionRelease;
use AHX\DMS\Domain\FilingPreview;
use AHX\DMS\Domain\InvoiceFieldSetup;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Domain\PrimaryCorrespondent;
use AHX\DMS\Mail\CentralMailboxes;
use AHX\DMS\Mail\OriginalMessage;
use AHX\DMS\Plugin;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Security\SecretBox;
use AHX\DMS\Storage\StorageMigration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the complete wp-admin experience of the DMS.
 */
final class Admin {

	public const PAGE_DOCUMENTS     = 'ahx-dms';
	public const PAGE_DASHBOARD     = 'ahx-dms-dashboard';
	public const PAGE_UPLOAD        = 'ahx-dms-upload';
	public const PAGE_DOCUMENT      = 'ahx-dms-document';
	public const PAGE_IMPORT        = 'ahx-dms-import';
	public const PAGE_FIELDS        = 'ahx-dms-fields';
	public const PAGE_TYPES         = 'ahx-dms-types';
	public const PAGE_AUDIT         = 'ahx-dms-audit';
	public const PAGE_SETTINGS      = 'ahx-dms-settings';
	public const PAGE_MAILBOXES     = 'ahx-dms-mailboxes';
	public const PAGE_PERSONAL_MAIL = 'ahx-dms-personal-mail';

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
			'ahx_dms_upload'          => 'handle_upload',
			'ahx_dms_save_document'   => 'handle_save_document',
			'ahx_dms_save_primary'    => 'handle_save_primary',
			'ahx_dms_retry_index'     => 'handle_retry_index',
			'ahx_dms_reconcile_filing' => 'handle_reconcile_filing',
			'ahx_dms_release_filing_exception' => 'handle_release_filing_exception',
			'ahx_dms_reconcile_filing_batch' => 'handle_reconcile_filing_batch',
			'ahx_dms_doc_action'      => 'handle_doc_action',
			'ahx_dms_save_settings'   => 'handle_save_settings',
			'ahx_dms_storage_move'    => 'handle_storage_move',
			'ahx_dms_storage_apache'  => 'handle_storage_apache',
			'ahx_dms_field_save'      => 'handle_field_save',
			'ahx_dms_field_delete'    => 'handle_field_delete',
			'ahx_dms_type_save'       => 'handle_type_save',
			'ahx_dms_invoice_fields'  => 'handle_invoice_fields',
			'ahx_dms_media_import'    => 'handle_media_import',
			'ahx_dms_inbox_run'       => 'handle_inbox_run',
			'ahx_dms_mail_test'       => 'handle_mail_test',
			'ahx_dms_mail_run'        => 'handle_mail_run',
			'ahx_dms_mail_release'    => 'handle_mail_release',
			'ahx_dms_mailbox_save'    => 'handle_mailbox_save',
			'ahx_dms_mailbox_delete'  => 'handle_mailbox_delete',
			'ahx_dms_mailbox_test'    => 'handle_mailbox_test',
			'ahx_dms_mailbox_run'     => 'handle_mailbox_run',
			'ahx_dms_mail_cron_secret' => 'handle_mail_cron_secret',
			'ahx_dms_personal_save'   => 'handle_personal_save',
			'ahx_dms_personal_delete' => 'handle_personal_delete',
			'ahx_dms_personal_test'   => 'handle_personal_test',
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
			__( 'Dashboard', 'ahx-wp-dms' ),
			__( 'Dashboard', 'ahx-wp-dms' ),
			'manage_options',
			self::PAGE_DASHBOARD,
			array( $this, 'render_dashboard_page' )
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
			__( 'Document types', 'ahx-wp-dms' ),
			__( 'Document types', 'ahx-wp-dms' ),
			Capabilities::MANAGE_FIELDS,
			self::PAGE_TYPES,
			array( $this, 'render_types_page' )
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
		$this->screen_hooks[] = (string) add_submenu_page(
			self::PAGE_DOCUMENTS,
			__( 'Central mailboxes', 'ahx-wp-dms' ),
			__( 'Central mailboxes', 'ahx-wp-dms' ),
			Capabilities::MANAGE_SETTINGS,
			self::PAGE_MAILBOXES,
			array( $this, 'render_mailboxes_page' )
		);
		$this->screen_hooks[] = (string) add_submenu_page(
			self::PAGE_DOCUMENTS,
			__( 'Personal mailbox', 'ahx-wp-dms' ),
			__( 'Personal mailbox', 'ahx-wp-dms' ),
			Capabilities::UPLOAD,
			self::PAGE_PERSONAL_MAIL,
			array( $this, 'render_personal_mail_page' )
		);
		// Hidden detail page (no menu entry).
		$document_hook = add_submenu_page(
			'',
			__( 'Document', 'ahx-wp-dms' ),
			__( 'Document', 'ahx-wp-dms' ),
			Capabilities::READ,
			self::PAGE_DOCUMENT,
			array( $this, 'render_document_page' )
		);
		if ( false !== $document_hook ) {
			$this->screen_hooks[] = $document_hook;
			add_action( 'load-' . $document_hook, array( $this, 'set_document_screen_title' ) );
		}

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
				'manage_options',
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
			AHX_DMS_VERSION . '-' . filemtime( AHX_DMS_DIR . 'assets/css/admin.css' )
		);
		wp_enqueue_script(
			'ahx-dms-type-fields',
			AHX_DMS_URL . 'assets/js/type-fields.js',
			array(),
			AHX_DMS_VERSION . '-' . filemtime( AHX_DMS_DIR . 'assets/js/type-fields.js' ),
			true
		);
		wp_enqueue_script(
			'ahx-dms-admin',
			AHX_DMS_URL . 'assets/js/admin.js',
			array( 'ahx-dms-type-fields' ),
			AHX_DMS_VERSION . '-' . filemtime( AHX_DMS_DIR . 'assets/js/admin.js' ),
			true
		);
		if ( isset( $_GET['page'] ) && is_string( $_GET['page'] ) && self::PAGE_TYPES === sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selects assets for a read-only page.
			wp_enqueue_script(
				'ahx-dms-filing-editor',
				AHX_DMS_URL . 'assets/js/filing-editor.js',
				array(),
				AHX_DMS_VERSION . '-' . filemtime( AHX_DMS_DIR . 'assets/js/filing-editor.js' ),
				true
			);
		}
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
	 * Supplies the title for the hidden document screen before the admin header.
	 */
	public function set_document_screen_title(): void {
		global $title;
		if ( empty( $title ) ) {
			$title = __( 'Document', 'ahx-wp-dms' );
		}
	}

	/**
	 * Displays installation details only to site administrators.
	 */
	public function render_dashboard_page(): void {
		$this->require_cap( 'manage_options' );
		global $wpdb;

		$unavailable = __( 'Not available', 'ahx-wp-dms' );
		$hostname    = function_exists( 'gethostname' ) ? gethostname() : false;
		$web_server  = isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) : '';
		$database    = $wpdb->db_server_info();
		$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$upload_max  = wp_max_upload_size();
		$sections    = array(
			__( 'Installation', 'ahx-wp-dms' ) => array(
				__( 'Site domain', 'ahx-wp-dms' )                => is_string( $site_host ) && '' !== $site_host ? $site_host : $unavailable,
				__( 'AHX DMS version', 'ahx-wp-dms' )            => AHX_DMS_VERSION,
				__( 'WordPress version', 'ahx-wp-dms' )          => get_bloginfo( 'version' ),
				__( 'WordPress environment type', 'ahx-wp-dms' ) => wp_get_environment_type(),
				__( 'WordPress timezone', 'ahx-wp-dms' )         => wp_timezone_string(),
				__( 'DMS upload limit', 'ahx-wp-dms' )           => size_format( $this->plugin->mime_validator()->max_upload_bytes() ),
			),
			__( 'Server', 'ahx-wp-dms' ) => array(
				__( 'Server hostname', 'ahx-wp-dms' )          => is_string( $hostname ) && '' !== $hostname ? $hostname : $unavailable,
				__( 'Web server software', 'ahx-wp-dms' )      => '' !== $web_server ? $web_server : $unavailable,
				__( 'PHP version', 'ahx-wp-dms' )              => PHP_VERSION,
				__( 'Database server version', 'ahx-wp-dms' )  => is_string( $database ) && '' !== $database ? $database : $unavailable,
				__( 'WordPress upload limit', 'ahx-wp-dms' )   => $upload_max > 0 ? size_format( $upload_max ) : $unavailable,
			),
		);
		$this->render_template( 'dashboard-page', array( 'sections' => $sections ) );
	}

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
		$document    = $document_id > 0 && $this->plugin->document_access()->can_read( $document_id ) ? $this->plugin->documents()->get( $document_id ) : null;
		if ( null === $document ) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), 404 );
		}
		$audit = $this->plugin->audit_repository()->query(
			array(
				'document_id' => $document_id,
				'per_page'    => 20,
			)
		);
		if ( is_wp_error( $audit ) ) {
			wp_die( esc_html( $audit->get_error_message() ), '', array( 'response' => 500 ) );
		}
		$types = $this->plugin->document_types()->all();
		if ( is_wp_error( $types ) ) {
			wp_die( esc_html( $types->get_error_message() ), '', array( 'response' => 500 ) );
		}
		$type_revisions = array();
		$document_types = $types;
		foreach ( $types as $key => $type ) {
			$type_revisions[ $key ] = $this->plugin->document_types()->document_revision( $type );
			unset( $document_types[ $key ]['filing_rules'] );
		}
		$primary = ( new PrimaryCorrespondent( $this->plugin->storage() ) )->describe( $document_id );
		if ( is_wp_error( $primary ) ) {
			wp_die( esc_html( $primary->get_error_message() ), '', array( 'response' => 500 ) );
		}
		$filing_preview       = array();
		$filing_preview_error = '';
		$current_type         = $types[ $document['document_type'] ] ?? array();
		if ( current_user_can( Capabilities::MANAGE_FIELDS ) && ! empty( $current_type['filing_rules'] ) ) {
			$filing_preview = ( new FilingPreview( $this->plugin ) )->calculate( $document, $types, $primary['primary'] );
			if ( is_wp_error( $filing_preview ) ) {
				$filing_preview_error = $filing_preview->get_error_message();
				$filing_preview       = array();
			}
		}
		global $wpdb;
		$versions = $this->plugin->versions()->for_document( $document_id );
		if ( '' !== $wpdb->last_error ) {
			wp_die( esc_html__( 'The file versions could not be loaded.', 'ahx-wp-dms' ), '', array( 'response' => 500 ) );
		}
		$this->render_template(
			'document-edit-page',
			array(
				'document'     => $document,
				'primary_correspondent' => $primary,
				'types'        => $document_types,
				'type_revisions' => $type_revisions,
				'versions'     => $versions,
				'audit'        => $audit['rows'],
				'categories'   => $this->term_choices( PostTypes::TAX_CATEGORY ),
				'fields'       => $this->plugin->fields()->all( true ),
				'filing_preview' => $filing_preview,
				'filing_preview_error' => $filing_preview_error,
				'filing_private_notice' => current_user_can( Capabilities::EDIT ) && \AHX\DMS\Security\DocumentAccessPolicy::PRIVATE === get_post_meta( $document_id, DocumentRepository::META_VISIBILITY, true ),
				'filing_pending' => '1' === get_post_meta( $document_id, \AHX\DMS\Domain\FilingService::META_PENDING, true ),
				'is_protected' => $this->plugin->retention()->is_protected( $document_id ),
				'original_id'  => OriginalMessage::readable_original( $document_id, $this->plugin->document_access() ),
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

	/** Renders document type configuration. */
	public function render_types_page(): void {
		$this->require_cap( Capabilities::MANAGE_FIELDS );
		global $wpdb;
		$types       = $this->plugin->document_types()->all();
		$fields      = $this->plugin->fields()->all( false );
		$fields_error = $wpdb->last_error;
		$folders = get_terms(
			array(
				'taxonomy'   => PostTypes::TAX_FOLDER,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $types ) || is_wp_error( $folders ) || '' !== $fields_error || '' !== $wpdb->last_error ) {
			wp_die( esc_html__( 'Document type definitions could not be loaded.', 'ahx-wp-dms' ), '', array( 'response' => 500 ) );
		}
		$key = isset( $_GET['type'] ) && is_string( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection.
		if ( '' !== $key && ! isset( $types[ $key ] ) ) {
			wp_die( esc_html__( 'Document type not found.', 'ahx-wp-dms' ), '', array( 'response' => 404 ) );
		}
		$filing_batch_notice = isset( $_GET['ahx_dms_msg'] ) && is_string( $_GET['ahx_dms_msg'] ) && 'filing_batch' === sanitize_key( wp_unslash( $_GET['ahx_dms_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only progress state.
		$filing_batch_after  = 0;
		if ( $filing_batch_notice && isset( $_GET['after_id'] ) && is_string( $_GET['after_id'] ) && preg_match( '/^(0|[1-9][0-9]*)$/D', $_GET['after_id'] ) && (string) (int) $_GET['after_id'] === $_GET['after_id'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only progress cursor.
			$filing_batch_after = (int) $_GET['after_id'];
		}
		$filing_batch_more = $filing_batch_notice && isset( $_GET['more'] ) && is_string( $_GET['more'] ) && '1' === wp_unslash( $_GET['more'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only continuation state.
		$this->render_template(
			'types-page',
			array(
				'types'                      => $types,
				'fields'                     => $fields,
				'folders'                    => $folders,
				'edit_key'                   => $key,
				'editing'                    => '' === $key ? null : $types[ $key ],
				'revision'                   => '' === $key ? '' : $this->plugin->document_types()->revision( $types[ $key ] ),
				'invoice_revision' => isset( $types['invoice'] ) ? $this->plugin->document_types()->revision( $types['invoice'] ) : '',
				'invoice_fields_configured' => InvoiceFieldSetup::is_configured( $types, $fields ),
				'filing_batch_after' => $filing_batch_after,
				'filing_batch_more'  => $filing_batch_more,
			)
		);
	}

	/** Validates and saves a document type configuration. */
	public function handle_type_save(): void {
		$this->require_cap( Capabilities::MANAGE_FIELDS );
		check_admin_referer( 'ahx_dms_type_save', 'ahx_dms_nonce' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The type service validates the complete structure.
		$input = wp_unslash( $_POST );
		if ( ! isset( $input['type_key'], $input['label'], $input['title_template'], $input['revision'], $input['rules'] ) || ! is_string( $input['type_key'] ) || ! is_string( $input['label'] ) || ! is_string( $input['title_template'] ) || ! is_string( $input['revision'] ) || ! is_array( $input['rules'] ) ) {
			wp_die(
				esc_html__( 'Invalid document type definition.', 'ahx-wp-dms' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$rules = array();
		foreach ( DocumentTypeRules::STANDARD_FIELDS as $field ) {
			$rules[ $field ] = $input['rules']['standard'][ $field ] ?? null;
		}
		if ( isset( $input['rules']['custom'] ) && is_array( $input['rules']['custom'] ) ) {
			foreach ( $input['rules']['custom'] as $field => $mode ) {
				if ( 'default' !== $mode ) {
					$rules[ 'custom.' . $field ] = $mode;
				}
			}
		}
		$definition  = array(
			'label'          => $input['label'],
			'title_template' => $input['title_template'],
			'fields'         => $rules,
		);
		$target       = $input['conditional_target'] ?? '';
		$source       = $input['conditional_source'] ?? '';
		$raw_values   = $input['conditional_values'] ?? ( $input['conditional_value'] ?? '' );
		if ( ! is_string( $raw_values ) ) {
			wp_die(
				esc_html__( 'Invalid document type definition.', 'ahx-wp-dms' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$values = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw_values ) ), static fn( string $value ): bool => '' !== $value ) );
		if ( '' !== $target || '' !== $source || $values ) {
			$definition['conditional_required'] = array(
				'field'  => $target,
				'source' => $source,
			);
			if ( 1 === count( $values ) ) {
				$definition['conditional_required']['value'] = $values[0];
			} else {
				$definition['conditional_required']['values'] = $values;
			}
		}
		$raw_filing_rules = $input['filing_rules'] ?? '[]';
		if ( ! is_string( $raw_filing_rules ) || strlen( $raw_filing_rules ) > 65536 ) {
			wp_die(
				! is_string( $raw_filing_rules )
					? esc_html__( 'Invalid document type definition.', 'ahx-wp-dms' )
					: esc_html__( 'The automatic filing rules exceed the allowed size.', 'ahx-wp-dms' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$decoded_filing_rules = json_decode( $raw_filing_rules );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded_filing_rules ) ) {
			wp_die(
				esc_html__( 'The automatic filing rules must be a valid JSON list.', 'ahx-wp-dms' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$filing_rules = json_decode( $raw_filing_rules, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $filing_rules ) ) {
			wp_die(
				esc_html__( 'The automatic filing rules must be a valid JSON list.', 'ahx-wp-dms' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$definition['filing_rules'] = $filing_rules;
		$result = $this->plugin->document_types()->save(
			$input['type_key'],
			$definition,
			$input['revision']
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$this->redirect_with( self::PAGE_TYPES, 'saved', array( 'type' => $input['type_key'] ) );
	}

	/** Sets up the optional invoice fields after an explicit administrator action. */
	public function handle_invoice_fields(): void {
		$this->require_cap( Capabilities::MANAGE_FIELDS );
		check_admin_referer( 'ahx_dms_invoice_fields', 'ahx_dms_nonce' );
		$revision = isset( $_POST['revision'] ) && is_string( $_POST['revision'] ) ? sanitize_text_field( wp_unslash( $_POST['revision'] ) ) : '';
		$result = ( new InvoiceFieldSetup( $this->plugin ) )->setup( $revision );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$this->redirect_with( self::PAGE_TYPES, 'invoice_fields_saved', array( 'type' => 'invoice' ) );
	}

	/**
	 * Renders the audit log page.
	 */
	public function render_audit_page(): void {
		$this->require_cap( Capabilities::VIEW_AUDIT );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters; capability checked above.
		$filters = array(
			'document_id'       => isset( $_GET['doc'] ) ? absint( $_GET['doc'] ) : 0,
			'action'            => isset( $_GET['audit_action'] ) ? sanitize_key( wp_unslash( $_GET['audit_action'] ) ) : '',
			'paged'             => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
			'per_page'          => 50,
			'visible_documents' => true,
		);
		// phpcs:enable
		$result = $this->plugin->audit_repository()->query( $filters );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500 ) );
		}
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
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) : '';
		$this->render_template(
			'settings-page',
			array(
				'options'          => $this->plugin->options()->all(),
				'categories'       => $this->term_choices( PostTypes::TAX_CATEGORY ),
				'inbox_dir'        => $this->plugin->storage()->inbox_dir(),
				'storage_dir'      => $this->plugin->storage()->base_dir(),
				'apache_reported'  => 1 === preg_match( '/\bApache(?:\/|\s|$)/i', $server ),
				'apache_status'    => $this->plugin->storage()->apache_protection_status(),
				'retention_review' => $this->plugin->retention()->review_list(),
				'mail_pending'     => $this->plugin->mail()->pending(),
			)
		);
	}

	/**
	 * Displays central mailbox settings.
	 */
	public function render_mailboxes_page(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		$mailboxes = $this->plugin->central_mailboxes()->all();
		if ( is_wp_error( $mailboxes ) ) {
			wp_die( esc_html( $mailboxes->get_error_message() ) );
		}
		$original = $this->plugin->options()->refresh();
		if ( $this->plugin->central_mailboxes()->has_original( $original ) ) {
			$mailboxes = array( CentralMailboxes::ORIGINAL_ID => array_merge( $original, array( 'name' => __( 'Original central mailbox', 'ahx-wp-dms' ) ) ) ) + $mailboxes;
		}
		$id      = isset( $_GET['mailbox'] ) && is_string( $_GET['mailbox'] ) ? sanitize_text_field( wp_unslash( $_GET['mailbox'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection.
		$editing = '' === $id ? array() : ( CentralMailboxes::ORIGINAL_ID === $id && isset( $mailboxes[ $id ] ) ? $mailboxes[ $id ] : $this->plugin->central_mailboxes()->get( $id ) );
		if ( is_wp_error( $editing ) ) {
			wp_die( esc_html( $editing->get_error_message() ) );
		}
		$this->render_template(
			'mailboxes-page',
			array(
				'mailboxes' => $mailboxes,
				'editing'   => $editing,
				'edit_id'   => $id,
				'pending'   => $this->plugin->mail()->pending(),
				'mail_run_status' => $this->plugin->cron()->mail_status(),
				'sodium_available' => SecretBox::available(),
				'cron_secret_configured' => $this->plugin->central_mailboxes()->has_cron_secret(),
				'cron_endpoint'          => rest_url( \AHX\DMS\Rest\Api::REST_NAMESPACE . '/mail/cron' ),
			)
		);
	}

	/**
	 * Renders the current user's personal mailbox settings.
	 */
	public function render_personal_mail_page(): void {
		$this->require_cap( Capabilities::READ );
		$this->require_cap( Capabilities::UPLOAD );
		nocache_headers();
		$config  = $this->plugin->personal_mailbox()->current();
		$list    = null;
		$preview = null;
		if ( isset( $_POST['ahx_dms_list_messages'] ) ) {
			check_admin_referer( 'ahx_dms_personal_list', 'ahx_dms_nonce' );
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strictly validated against fixed values below.
			$filter = isset( $_POST['mail_filter'] ) && is_string( $_POST['mail_filter'] ) ? wp_unslash( $_POST['mail_filter'] ) : '';
			$page   = isset( $_POST['mail_page'] ) && is_string( $_POST['mail_page'] ) ? wp_unslash( $_POST['mail_page'] ) : '';
			// phpcs:enable
			if ( ! in_array( $filter, array( 'all', 'unseen' ), true ) || ! preg_match( '/^[1-9][0-9]{0,6}$/D', $page ) ) {
				$list = new \WP_Error( 'ahx_dms_personal_page', __( 'The requested mailbox page is invalid.', 'ahx-wp-dms' ) );
			} else {
				$list = $this->plugin->personal_mailbox()->list_messages( 'unseen' === $filter, (int) $page );
			}
		} elseif ( isset( $_POST['ahx_dms_preview_message'] ) ) {
			check_admin_referer( 'ahx_dms_personal_preview', 'ahx_dms_nonce' );
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The signed token is strictly verified by the mailbox service.
			$selection = isset( $_POST['selection'] ) && is_string( $_POST['selection'] ) ? wp_unslash( $_POST['selection'] ) : '';
			$preview   = $this->plugin->personal_mailbox()->preview_message( $selection );
		}
		$this->render_template(
			'personal-mail-page',
			array(
				'config'  => $config,
				'list'    => $list,
				'preview' => $preview,
			)
		);
	}

	/**
	 * Saves the current user's personal mailbox.
	 */
	public function handle_personal_save(): void {
		$this->require_cap( Capabilities::READ );
		$this->require_cap( Capabilities::UPLOAD );
		check_admin_referer( 'ahx_dms_personal_save', 'ahx_dms_nonce' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The mailbox service validates every submitted field.
		$input  = wp_unslash( $_POST );
		$result = $this->plugin->personal_mailbox()->save( $input );
		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$logged = $this->plugin->audit()->log( AuditLogger::ACTION_SETTINGS_SAVED );
		$this->redirect_with( self::PAGE_PERSONAL_MAIL, $logged ? 'personal_saved' : 'personal_audit_failed' );
	}

	/**
	 * Deletes the current user's personal mailbox.
	 */
	public function handle_personal_delete(): void {
		$this->require_cap( Capabilities::READ );
		$this->require_cap( Capabilities::UPLOAD );
		check_admin_referer( 'ahx_dms_personal_delete', 'ahx_dms_nonce' );
		if ( ! isset( $_POST['confirm'] ) || '1' !== $_POST['confirm'] ) {
			wp_die( esc_html__( 'Confirm that the mailbox should be removed.', 'ahx-wp-dms' ), '', array( 'response' => 400 ) );
		}
		$result = $this->plugin->personal_mailbox()->delete_current();
		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$logged = $this->plugin->audit()->log( AuditLogger::ACTION_SETTINGS_SAVED );
		$this->redirect_with( self::PAGE_PERSONAL_MAIL, $logged ? 'personal_deleted' : 'personal_audit_failed' );
	}

	/**
	 * Tests the current user's saved mailbox.
	 */
	public function handle_personal_test(): void {
		$this->require_cap( Capabilities::READ );
		$this->require_cap( Capabilities::UPLOAD );
		check_admin_referer( 'ahx_dms_personal_test', 'ahx_dms_nonce' );
		$result = $this->plugin->personal_mailbox()->test_connection();
		if ( is_wp_error( $result ) ) {
			$this->redirect_with( self::PAGE_PERSONAL_MAIL, 'ahx_dms_rate_limited' === $result->get_error_code() ? 'rate_limited' : 'mail_test_failed' );
		}
		$this->redirect_with( self::PAGE_PERSONAL_MAIL, 'mail_test_ok', array( 'messages' => (int) $result['messages'] ) );
	}
	/**
	 * Saves an additional central mailbox.
	 */
	public function handle_mailbox_save(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_mailbox_save', 'ahx_dms_nonce' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The mailbox service validates every submitted field.
		$input = wp_unslash( $_POST );
		if ( ! isset( $input['mailbox_id'] ) || ! is_string( $input['mailbox_id'] ) ) {
			wp_die( esc_html__( 'Please check the central mailbox settings.', 'ahx-wp-dms' ), '', array( 'response' => 400 ) );
		}
		$id     = sanitize_text_field( $input['mailbox_id'] );
		$result = CentralMailboxes::ORIGINAL_ID === $id
			? $this->plugin->central_mailboxes()->save_original( $input )
			: $this->plugin->central_mailboxes()->save( $id, $input );
		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$logged = $this->plugin->audit()->log(
			AuditLogger::ACTION_SETTINGS_SAVED,
			0,
			0,
			array(
				'mailbox_id' => CentralMailboxes::ORIGINAL_ID === $id ? $id : $result,
				'operation'  => '' === $id ? 'created' : 'updated',
			)
		);
		$this->redirect_with( self::PAGE_MAILBOXES, $logged ? 'mailbox_saved' : 'mailbox_audit_failed' );
	}

	/**
	 * Deletes an additional central mailbox.
	 */
	public function handle_mailbox_delete(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_mailbox_delete', 'ahx_dms_nonce' );
		$id = isset( $_POST['mailbox_id'] ) && is_string( $_POST['mailbox_id'] ) ? sanitize_text_field( wp_unslash( $_POST['mailbox_id'] ) ) : '';
		if ( ! isset( $_POST['confirm'] ) || '1' !== $_POST['confirm'] ) {
			wp_die(
				esc_html__( 'Confirm that the mailbox should be removed.', 'ahx-wp-dms' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$result = CentralMailboxes::ORIGINAL_ID === $id
			? $this->plugin->central_mailboxes()->save_original( null )
			: $this->plugin->central_mailboxes()->delete( $id );
		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$logged = $this->plugin->audit()->log(
			AuditLogger::ACTION_SETTINGS_SAVED,
			0,
			0,
			array(
				'mailbox_id' => $id,
				'operation'  => 'deleted',
			)
		);
		$this->redirect_with( self::PAGE_MAILBOXES, $logged ? 'mailbox_deleted' : 'mailbox_audit_failed' );
	}

	/**
	 * Tests an additional central mailbox.
	 */
	public function handle_mailbox_test(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_mailbox_test', 'ahx_dms_nonce' );
		$id = isset( $_POST['mailbox_id'] ) && is_string( $_POST['mailbox_id'] ) ? sanitize_text_field( wp_unslash( $_POST['mailbox_id'] ) ) : '';
		if ( '' === $id ) {
			wp_die( esc_html__( 'The central mailbox was not found.', 'ahx-wp-dms' ), '', array( 'response' => 400 ) );
		}
		$result = $this->plugin->mail()->test_connection( CentralMailboxes::ORIGINAL_ID === $id ? '' : $id );
		if ( is_wp_error( $result ) ) {
			$this->redirect_with( self::PAGE_MAILBOXES, 'mail_test_failed' );
		}
		$this->redirect_with( self::PAGE_MAILBOXES, 'mail_test_ok', array( 'messages' => (int) $result['messages'] ) );
	}

	/**
	 * Runs an additional central mailbox immediately.
	 */
	public function handle_mailbox_run(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_mailbox_run', 'ahx_dms_nonce' );
		$id = isset( $_POST['mailbox_id'] ) && is_string( $_POST['mailbox_id'] ) ? sanitize_text_field( wp_unslash( $_POST['mailbox_id'] ) ) : '';
		if ( '' === $id ) {
			wp_die( esc_html__( 'The central mailbox was not found.', 'ahx-wp-dms' ), '', array( 'response' => 400 ) );
		}
		$result = $this->plugin->mail()->run( CentralMailboxes::ORIGINAL_ID === $id ? '' : $id );
		if ( is_wp_error( $result ) ) {
			$messages = array(
				'ahx_dms_mail_uidplus'       => 'mail_uidplus',
				'ahx_dms_mail_pending'       => 'mail_pending',
				'ahx_dms_mail_pending_write' => 'mail_state_failed',
				'ahx_dms_mailbox_duplicate'  => 'mailbox_duplicate',
			);
			$this->redirect_with( self::PAGE_MAILBOXES, $messages[ $result->get_error_code() ] ?? 'mail_run_failed' );
		}
		$this->redirect_with(
			self::PAGE_MAILBOXES,
			! empty( $result['unprotected'] ) ? 'mail_run_unprotected' : ( $result['failed'] > 0 ? 'mail_run_partial' : 'mail_run_ok' ),
			array(
				'ok'     => (int) $result['documents'],
				'failed' => (int) $result['failed'],
			)
		);
	}

	/**
	 * Generates or revokes the external mail cron bearer secret.
	 */
	public function handle_mail_cron_secret(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_mail_cron_secret', 'ahx_dms_nonce' );
		$operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		if ( 'generate' === $operation ) {
			$secret = $this->plugin->central_mailboxes()->generate_cron_secret();
			if ( is_wp_error( $secret ) ) {
				wp_die( esc_html( $secret->get_error_message() ), '', array( 'response' => 500, 'back_link' => true ) );
			}
			$html  = '<div class="wrap"><h1>' . esc_html__( 'External mail cron secret', 'ahx-wp-dms' ) . '</h1>';
			$html .= '<p>' . esc_html__( 'Copy this bearer secret now. It is shown only once; generating another secret revokes this one.', 'ahx-wp-dms' ) . '</p>';
			$html .= '<p><strong>' . esc_html__( 'Endpoint:', 'ahx-wp-dms' ) . '</strong> <code>' . esc_url( rest_url( \AHX\DMS\Rest\Api::REST_NAMESPACE . '/mail/cron' ) ) . '</code></p>';
			$html .= '<p><strong>' . esc_html__( 'Request header:', 'ahx-wp-dms' ) . '</strong> <code>Authorization: Bearer ' . esc_html( $secret ) . '</code></p>';
			$html .= '<p>' . esc_html__( 'Configure a scheduled HTTPS POST request in cron-job.org. Never put the secret in the URL.', 'ahx-wp-dms' ) . '</p>';
			$html .= '<p><a class="button button-primary" href="' . esc_url( add_query_arg( 'page', self::PAGE_MAILBOXES, admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Return to central mailboxes', 'ahx-wp-dms' ) . '</a></p></div>';
			wp_die( $html, esc_html__( 'External mail cron secret', 'ahx-wp-dms' ), array( 'response' => 200 ) );
		}
		if ( 'revoke' === $operation && isset( $_POST['confirm'] ) && '1' === $_POST['confirm'] ) {
			$result = $this->plugin->central_mailboxes()->revoke_cron_secret();
			$this->redirect_with( self::PAGE_MAILBOXES, is_wp_error( $result ) ? 'mail_cron_secret_failed' : 'mail_cron_secret_revoked' );
		}
		$this->redirect_with( self::PAGE_MAILBOXES, 'mail_cron_secret_failed' );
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

		$category   = isset( $_POST['category'] ) ? absint( $_POST['category'] ) : 0;
		$visibility = isset( $_POST['visibility'] ) && is_string( $_POST['visibility'] )
			? sanitize_key( wp_unslash( $_POST['visibility'] ) )
			: '';
		if ( ! in_array( $visibility, array( 'shared', 'private' ), true ) ) {
			wp_die( esc_html__( 'Invalid document visibility.', 'ahx-wp-dms' ), '', array( 'response' => 400 ) );
		}
		$meta = array(
			'visibility' => $visibility,
		);
		if ( $category > 0 ) {
			$meta['categories'] = array( $category );
		}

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

	/** Saves the primary correspondent independently of the metadata form. */
	public function handle_save_primary(): void {
		$this->require_cap( Capabilities::EDIT );
		check_admin_referer( 'ahx_dms_save_primary', 'ahx_dms_primary_nonce' );
		$id       = isset( $_POST['document_id'] ) ? absint( $_POST['document_id'] ) : 0;
		$primary  = isset( $_POST['primary'] ) && is_string( $_POST['primary'] ) ? wp_unslash( $_POST['primary'] ) : '';
		$expected = isset( $_POST['expected'] ) && is_string( $_POST['expected'] ) ? wp_unslash( $_POST['expected'] ) : '';
		if ( ! preg_match( '/^(0|[1-9][0-9]*)$/D', $primary ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) || (string) (int) $primary !== $primary ) {
			wp_die( esc_html__( 'Select a correspondent assigned to this document.', 'ahx-wp-dms' ), '', array( 'response' => 400 ) );
		}
		$primary  = (int) $primary;
		$result = $this->plugin->storage()->with_folder_write_lock(
			function () use ( $id, $primary, $expected ) {
				if ( ! $this->plugin->documents()->is_document( $id ) || ! $this->plugin->document_access()->can_read( $id ) || 'publish' !== get_post_status( $id ) ) {
					return new \WP_Error( 'ahx_dms_not_found', __( 'Document not found.', 'ahx-wp-dms' ) );
				}
				$service = new PrimaryCorrespondent( $this->plugin->storage() );
				$previous = $service->get( $id );
				if ( is_wp_error( $previous ) ) {
					return $previous;
				}
				$saved = $service->set( $id, $primary, $expected );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				if ( $primary !== $previous && ! $this->plugin->audit()->log( AuditLogger::ACTION_UPDATED, $id, 0, array( 'fields' => array( 'primary_correspondent' ) ) ) ) {
					$this->plugin->log( 'error', 'A primary correspondent changed but its audit entry could not be saved.' );
					return new \WP_Error( 'ahx_dms_primary_audit', __( 'The primary correspondent was changed, but its audit entry could not be saved. Contact an administrator before retrying.', 'ahx-wp-dms' ) );
				}
				return true;
			}
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$this->redirect_with( self::PAGE_DOCUMENT, 'saved', array( 'doc' => $id ) );
	}

	/**
	 * Requeues a failed version for a later index run.
	 */
	public function handle_retry_index(): void {
		$this->require_cap( Capabilities::READ );
		$this->require_cap( Capabilities::EDIT );
		$document_id = isset( $_POST['document_id'] ) && is_string( $_POST['document_id'] ) ? absint( $_POST['document_id'] ) : 0;
		$version_id  = isset( $_POST['version_id'] ) && is_string( $_POST['version_id'] ) ? absint( $_POST['version_id'] ) : 0;
		if ( $document_id < 1 || $version_id < 1 ) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), '', array( 'response' => 404 ) );
		}
		check_admin_referer( 'ahx_dms_retry_index_' . $document_id . '_' . $version_id, 'ahx_dms_index_nonce' );
		$result = $this->plugin->index()->retry_failed( $document_id, $version_id );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			$status = 'ahx_dms_index_retry_document' === $code ? 404 : ( in_array( $code, array( 'ahx_dms_index_retry_conflict', 'ahx_dms_lock_busy' ), true ) ? 409 : 500 );
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => $status, 'back_link' => true ) );
		}
		$this->redirect_with( self::PAGE_DOCUMENT, 'index_queued', array( 'doc' => $document_id ) );
	}

	/**
	 * Reconciles filing rules for one shared document without changing metadata.
	 */
	public function handle_reconcile_filing(): void {
		$this->require_cap( Capabilities::EDIT );
		$document_id = isset( $_POST['document_id'] ) ? absint( $_POST['document_id'] ) : 0;
		if ( $document_id < 1 ) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), 404 );
		}
		check_admin_referer( 'ahx_dms_reconcile_filing_' . $document_id, 'ahx_dms_reconcile_nonce' );
		if (
			! $this->plugin->documents()->is_document( $document_id ) ||
			! $this->plugin->document_access()->can_read( $document_id ) ||
			'publish' !== get_post_status( $document_id ) ||
			\AHX\DMS\Security\DocumentAccessPolicy::PRIVATE === get_post_meta( $document_id, DocumentRepository::META_VISIBILITY, true )
		) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), 404 );
		}

		$result = $this->plugin->filing()->reconcile( $document_id );
		$this->redirect_with(
			self::PAGE_DOCUMENT,
			is_wp_error( $result ) ? 'filing_failed' : 'filing_checked',
			array( 'doc' => $document_id )
		);
	}

	/**
	 * Releases one currently previewed filing exception.
	 */
	public function handle_release_filing_exception(): void {
		$this->require_cap( Capabilities::READ );
		$this->require_cap( Capabilities::EDIT );
		$this->require_cap( Capabilities::MANAGE_FIELDS );
		$document_id = isset( $_POST['document_id'] ) ? absint( $_POST['document_id'] ) : 0;
		$token = isset( $_POST['filing_token'] ) && is_string( $_POST['filing_token'] ) ? wp_unslash( $_POST['filing_token'] ) : '';
		if ( $document_id < 1 ) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), '', array( 'response' => 404 ) );
		}
		check_admin_referer( 'ahx_dms_release_filing_exception_' . $document_id, 'ahx_dms_release_nonce' );
		$result = ( new FilingExceptionRelease( $this->plugin ) )->release( $document_id, $token );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			$status = 'ahx_dms_filing_release_conflict' === $code ? 409 : ( 'ahx_dms_filing_release_document' === $code ? 404 : 500 );
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => $status, 'back_link' => true ) );
		}
		$this->redirect_with( self::PAGE_DOCUMENT, 'filing_exception_released', array( 'doc' => $document_id ) );
	}

	/**
	 * Reconciles one bounded batch of existing shared documents.
	 */
	public function handle_reconcile_filing_batch(): void {
		$this->require_cap( Capabilities::MANAGE_FIELDS );
		$this->require_cap( Capabilities::READ );
		$raw_after_id = isset( $_POST['after_id'] ) && is_string( $_POST['after_id'] ) ? wp_unslash( $_POST['after_id'] ) : '';
		if ( ! preg_match( '/^(0|[1-9][0-9]*)$/D', $raw_after_id ) || (string) (int) $raw_after_id !== $raw_after_id ) {
			wp_die( esc_html__( 'The automatic filing batch cursor is invalid.', 'ahx-wp-dms' ), '', array( 'response' => 400 ) );
		}
		$after_id = (int) $raw_after_id;
		check_admin_referer( 'ahx_dms_reconcile_filing_batch_' . $after_id, 'ahx_dms_batch_nonce' );

		$result = $this->plugin->filing()->reconcile_batch( $after_id );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500, 'back_link' => true ) );
		}
		$this->redirect_with(
			self::PAGE_TYPES,
			'filing_batch',
			array(
				'ok'       => $result['checked'],
				'failed'   => $result['failed'],
				'after_id' => $result['last_id'],
				'more'     => $result['has_more'] ? 1 : 0,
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
		if (
			! $this->plugin->documents()->is_document( $document_id ) ||
			! $this->plugin->document_access()->can_read( $document_id ) ||
			'publish' !== get_post_status( $document_id )
		) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), 404 );
		}

		$data = array(
			'categories'     => isset( $_POST['categories'] ) ? array_map( 'absint', (array) $_POST['categories'] ) : array(),
			'tags'           => $this->split_list( isset( $_POST['tags'] ) ? sanitize_text_field( wp_unslash( $_POST['tags'] ) ) : '' ),
			'correspondents' => $this->split_list( isset( $_POST['correspondents'] ) ? sanitize_text_field( wp_unslash( $_POST['correspondents'] ) ) : '' ),
		);
		foreach ( array( 'doc_title' => 'title', 'doc_date' => 'doc_date', 'reference' => 'reference', 'amount' => 'amount', 'currency' => 'currency', 'due_date' => 'due_date', 'notes' => 'notes', 'document_type' => 'document_type' ) as $input => $key ) {
			if ( isset( $_POST[ $input ] ) && is_string( $_POST[ $input ] ) ) {
				$value = wp_unslash( $_POST[ $input ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized immediately below.
				$data[ $key ] = 'notes' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			}
		}
		if ( ! empty( $data['document_type'] ) ) {
			$revisions = isset( $_POST['type_revisions'] ) && is_array( $_POST['type_revisions'] ) ? wp_unslash( $_POST['type_revisions'] ) : array();
			$data['expected_type_revision'] = isset( $revisions[ $data['document_type'] ] ) && is_string( $revisions[ $data['document_type'] ] ) ? $revisions[ $data['document_type'] ] : '';
		}

		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) && isset( $_POST['retention_until'] ) ) {
			$data['retention_until'] = sanitize_text_field( wp_unslash( $_POST['retention_until'] ) );
		}

		if ( isset( $_POST['custom_fields'] ) && is_array( $_POST['custom_fields'] ) ) {
			$custom = array();
			foreach ( wp_unslash( $_POST['custom_fields'] ) as $key => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- The repository validates and sanitizes values.
				if ( ! is_string( $value ) || '' === (string) $key || sanitize_key( (string) $key ) !== (string) $key ) {
					wp_die( esc_html__( 'A document field has an invalid value.', 'ahx-wp-dms' ), '', array( 'response' => 400, 'back_link' => true ) );
				}
				$custom[ $key ] = $value;
			}
			$data['custom_fields'] = $custom;
		}

		$result = $this->plugin->documents()->update( $document_id, $data );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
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

		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
			wp_die( esc_html__( 'Document not found.', 'ahx-wp-dms' ), 404 );
		}

		switch ( $task ) {
			case 'trash':
				$this->require_cap( Capabilities::DELETE );
				$trashed = $this->plugin->documents()->trash( $document_id );
				$this->redirect_with( self::PAGE_DOCUMENTS, $trashed ? 'trashed' : 'trash_failed' );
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
				$deleted = $this->plugin->documents()->delete_permanently( $document_id );
				$this->redirect_with( self::PAGE_DOCUMENTS, $deleted ? 'deleted' : 'delete_failed' );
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
			'mail_deduplicate'         => ! empty( $raw['mail_deduplicate'] ),
		);

		$mail_lock = $this->plugin->storage()->lock( LOCK_EX, 'mail' );
		if ( is_wp_error( $mail_lock ) ) {
			wp_die( esc_html( $mail_lock->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		try {
			$this->plugin->options()->refresh();
			$saved = $this->plugin->options()->update( $values );
		} finally {
			flock( $mail_lock, LOCK_UN );
			fclose( $mail_lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the mail lock handle.
		}
		if ( ! $saved ) {
			wp_die( esc_html__( 'The settings could not be saved.', 'ahx-wp-dms' ), '', array( 'response' => 500, 'back_link' => true ) );
		}
		$logged = $this->plugin->audit()->log( AuditLogger::ACTION_SETTINGS_SAVED );
		$this->redirect_with( self::PAGE_SETTINGS, $logged ? 'settings_saved' : 'settings_audit_failed' );
	}

	/**
	 * Creates a missing Apache protection file under the storage lock.
	 */
	public function handle_storage_apache(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_storage_apache', 'ahx_dms_nonce' );
		$lock = $this->plugin->storage()->lock( LOCK_EX );
		if ( is_wp_error( $lock ) ) {
			wp_die( esc_html( $lock->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		try {
			$result = $this->plugin->storage()->create_apache_protection();
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the storage lock.
		}
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		$logged = $this->plugin->audit()->log( AuditLogger::ACTION_SETTINGS_SAVED, 0, 0, array( 'apache_rules_created' => true ) );
		$this->redirect_with( self::PAGE_SETTINGS, $logged ? 'storage_apache_created' : 'storage_apache_audit_failed' );
	}

	/**
	 * Copies registered versions and switches to the selected storage directory.
	 */
	public function handle_storage_move(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_storage_move', 'ahx_dms_nonce' );
		if ( empty( $_POST['storage_confirm'] ) || ! isset( $_POST['storage_dir'] ) || ! is_string( $_POST['storage_dir'] ) ) {
			wp_die(
				esc_html__( 'Confirm that the destination is private and the scanner is stopped.', 'ahx-wp-dms' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$path   = trim( wp_unslash( $_POST['storage_dir'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- realpath validates the path; text sanitization would change valid filesystem names.
		$result = ( new StorageMigration( $this->plugin->storage() ) )->migrate( $path );
		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		$this->plugin->audit()->log( AuditLogger::ACTION_SETTINGS_SAVED, 0, 0, array( 'storage_moved' => true ) );
		$this->redirect_with( self::PAGE_SETTINGS, 'storage_moved' );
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
		$result = $this->plugin->storage()->with_folder_write_lock(
			function () use ( $field_id, $data ) {
				if ( $field_id > 0 && empty( $data['is_active'] ) ) {
					$field = $this->plugin->fields()->get( $field_id );
					if ( null === $field ) {
						return new \WP_Error( 'ahx_dms_field_not_found', __( 'Custom field not found.', 'ahx-wp-dms' ) );
					}
					$referenced = $this->plugin->document_types()->references_field( $field['field_key'] );
					if ( is_wp_error( $referenced ) ) {
						return $referenced;
					}
					if ( $referenced ) {
						return new \WP_Error( 'ahx_dms_field_in_use', __( 'Remove this field from document type rules before disabling or deleting it.', 'ahx-wp-dms' ) );
					}
				}
				if ( $field_id > 0 ) {
					$valid = $this->plugin->document_types()->validate_field_update( $field_id, $data );
					if ( is_wp_error( $valid ) ) {
						return $valid;
					}
				}
				return $field_id > 0 ? $this->plugin->fields()->update( $field_id, $data ) : $this->plugin->fields()->create( $data );
			}
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}

		$this->redirect_with( self::PAGE_FIELDS, 'field_saved' );
	}

	/**
	 * Deletes a custom field definition.
	 */
	public function handle_field_delete(): void {
		$this->require_cap( Capabilities::MANAGE_FIELDS );
		$field_id = isset( $_GET['field'] ) ? absint( $_GET['field'] ) : 0;
		check_admin_referer( 'ahx_dms_field_delete_' . $field_id );
		$result = $this->plugin->storage()->with_folder_write_lock(
			function () use ( $field_id ) {
				$field = $this->plugin->fields()->get( $field_id );
				if ( null === $field ) {
					return new \WP_Error( 'ahx_dms_field_not_found', __( 'Custom field not found.', 'ahx-wp-dms' ) );
				}
				$referenced = $this->plugin->document_types()->references_field( $field['field_key'] );
				if ( is_wp_error( $referenced ) ) {
					return $referenced;
				}
				if ( $referenced ) {
					return new \WP_Error( 'ahx_dms_field_in_use', __( 'Remove this field from document type rules before disabling or deleting it.', 'ahx-wp-dms' ) );
				}
				if ( ! $this->plugin->fields()->delete( $field_id ) ) {
					return new \WP_Error( 'ahx_dms_field_delete', __( 'The custom field could not be deleted.', 'ahx-wp-dms' ) );
				}
				return true;
			}
		);
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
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
			$code     = $result->get_error_code();
			$messages = array(
				'ahx_dms_mail_uidplus'       => 'mail_uidplus',
				'ahx_dms_mail_pending'       => 'mail_pending',
				'ahx_dms_mail_pending_write' => 'mail_state_failed',
				'ahx_dms_mailbox_duplicate'  => 'mailbox_duplicate',
			);
			$this->redirect_with( self::PAGE_SETTINGS, $messages[ $code ] ?? 'mail_run_failed' );
		}
		$this->redirect_with(
			self::PAGE_SETTINGS,
			! empty( $result['unprotected'] ) ? 'mail_run_unprotected' : ( $result['failed'] > 0 ? 'mail_run_partial' : 'mail_run_ok' ),
			array(
				'ok'     => (int) $result['documents'],
				'failed' => (int) $result['failed'],
			)
		);
	}

	/**
	 * Resumes mail fetching after an administrator has reconciled the mailbox.
	 */
	public function handle_mail_release(): void {
		$this->require_cap( Capabilities::MANAGE_SETTINGS );
		check_admin_referer( 'ahx_dms_mail_release', 'ahx_dms_nonce' );
		$confirmed = isset( $_POST['mail_confirm'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['mail_confirm'] ) );
		$token     = isset( $_POST['mail_token'] ) ? sanitize_text_field( wp_unslash( $_POST['mail_token'] ) ) : '';
		if ( ! $confirmed || '' === $token ) {
			$this->redirect_with( self::PAGE_SETTINGS, 'mail_release_failed' );
		}
		$decision = isset( $_POST['mail_receipt_decision'] ) && is_string( $_POST['mail_receipt_decision'] )
			? sanitize_key( wp_unslash( $_POST['mail_receipt_decision'] ) ) : '';
		$result = $this->plugin->mail()->release_pending( $token, $decision );
		if ( is_wp_error( $result ) ) {
			$this->redirect_with( self::PAGE_SETTINGS, 'mail_release_failed' );
		}
		$logged = $this->plugin->audit()->log( AuditLogger::ACTION_MAIL_RELEASED, 0, 0, array( 'receipt_decision' => $decision ) );
		$this->redirect_with( self::PAGE_SETTINGS, $logged ? 'mail_release_ok' : 'mail_release_audit_failed' );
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
			'upload_ok'                 => array( 'success', sprintf( /* translators: %d: number of documents */ __( '%d document(s) captured successfully.', 'ahx-wp-dms' ), $ok ) ),
			'upload_partial'            => array( 'warning', sprintf( /* translators: 1: succeeded count, 2: failed count */ __( '%1$d document(s) captured, %2$d failed.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'no_file'                   => array( 'error', __( 'No file was selected.', 'ahx-wp-dms' ) ),
			'rate_limited'              => array( 'error', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ) ),
			'saved'                     => array( 'success', __( 'Document saved.', 'ahx-wp-dms' ) ),
			'index_queued'              => array( 'success', __( 'The version was queued for indexing. Processing may take some time.', 'ahx-wp-dms' ) ),
			'filing_checked'            => array( 'success', __( 'Automatic filing was checked for this document.', 'ahx-wp-dms' ) ),
			'filing_exception_released' => array( 'success', __( 'The filing exception was removed and automatic filing was checked.', 'ahx-wp-dms' ) ),
			'filing_failed'             => array( 'error', __( 'Automatic filing could not be completed. Review the document and its folders.', 'ahx-wp-dms' ) ),
			'filing_batch'              => array(
				$fail > 0 ? 'warning' : 'success',
				sprintf(
					/* translators: 1: shared documents checked in this batch, 2: documents needing attention */
					__( 'This batch checked %1$d shared document(s); %2$d need attention.', 'ahx-wp-dms' ),
					$ok,
					$fail
				),
			),
			'save_failed'               => array( 'error', __( 'The document could not be saved.', 'ahx-wp-dms' ) ),
			'trashed'                   => array( 'success', __( 'Document moved to trash.', 'ahx-wp-dms' ) ),
			'trash_failed'              => array( 'error', __( 'The document could not be moved to the trash. Check that the trash is enabled.', 'ahx-wp-dms' ) ),
			'restored'                  => array( 'success', __( 'Document restored.', 'ahx-wp-dms' ) ),
			'deleted'                   => array( 'success', __( 'Document deleted permanently.', 'ahx-wp-dms' ) ),
			'delete_failed'             => array( 'error', __( 'The document could not be deleted.', 'ahx-wp-dms' ) ),
			'retention_protected'       => array( 'error', __( 'This document is protected by its retention period and cannot be deleted permanently yet.', 'ahx-wp-dms' ) ),
			'settings_saved'            => array( 'success', __( 'Settings saved.', 'ahx-wp-dms' ) ),
			'settings_audit_failed'     => array( 'warning', __( 'The settings were saved, but their audit entry could not be saved.', 'ahx-wp-dms' ) ),
			'storage_moved'             => array( 'success', __( 'Storage location changed. Old files remain in the previous location; protect them and update the scanner path.', 'ahx-wp-dms' ) ),
			'storage_apache_created'    => array( 'warning', __( 'The Apache rules file was created. Its effectiveness must still be verified independently.', 'ahx-wp-dms' ) ),
			'storage_apache_audit_failed' => array( 'warning', __( 'The Apache rules file was created, but the audit entry could not be saved. Its effectiveness must still be verified independently.', 'ahx-wp-dms' ) ),
			'field_saved'               => array( 'success', __( 'Field saved.', 'ahx-wp-dms' ) ),
			'invoice_fields_saved'      => array( 'success', __( 'Invoice fields and their conditional rule were created.', 'ahx-wp-dms' ) ),
			'field_failed'              => array( 'error', __( 'The field could not be saved. Please check key and label.', 'ahx-wp-dms' ) ),
			'field_deleted'             => array( 'success', __( 'Field deleted.', 'ahx-wp-dms' ) ),
			'import_ok'                 => array( 'success', sprintf( /* translators: %d: number of documents */ __( '%d file(s) imported.', 'ahx-wp-dms' ), $ok ) ),
			'import_partial'            => array( 'warning', sprintf( /* translators: 1: succeeded count, 2: failed count */ __( '%1$d file(s) imported, %2$d failed.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'inbox_done'                => array( 'success', sprintf( /* translators: 1: succeeded count, 2: failed count */ __( 'Inbox processed: %1$d imported, %2$d failed.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'mail_test_ok'              => array( 'success', sprintf( /* translators: %d: number of messages */ __( 'Mailbox connection successful (%d messages in mailbox).', 'ahx-wp-dms' ), $msgs ) ),
			'mail_test_failed'          => array( 'error', __( 'The mailbox connection failed. Please check the settings.', 'ahx-wp-dms' ) ),
			'mail_run_ok'               => array( 'success', sprintf( /* translators: 1: documents created, 2: failed count */ __( 'Mail fetch finished: %1$d document(s) created, %2$d failed.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'mail_run_partial'          => array( 'warning', sprintf( /* translators: 1: documents created, 2: failed count */ __( 'Mail fetch: %1$d document(s) created, %2$d message(s) failed. Check the mailbox and any paused mail review in the general settings.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'mail_run_unprotected'      => array( 'warning', sprintf( /* translators: 1: documents created, 2: failed count */ __( 'Mail fetch: %1$d document(s) created, %2$d message(s) failed. Repeat-import protection was unavailable because UIDVALIDITY was not verified.', 'ahx-wp-dms' ), $ok, $fail ) ),
			'mail_uidplus'              => array( 'error', __( 'The mail server does not support safe UID-specific deletion.', 'ahx-wp-dms' ) ),
			'mailbox_duplicate'         => array( 'error', __( 'This mailbox matches another central mailbox. Check the configurations before fetching.', 'ahx-wp-dms' ) ),
			'mail_run_failed'           => array( 'error', __( 'The mail fetch failed. Please check the settings.', 'ahx-wp-dms' ) ),
			'mail_pending'              => array( 'error', __( 'Mail fetch is paused until the previous message has been checked.', 'ahx-wp-dms' ) ),
			'mail_state_failed'         => array( 'error', __( 'The mail review state could not be saved. Documents or mailbox changes may already exist; check both before retrying.', 'ahx-wp-dms' ) ),
			'mail_release_failed'       => array( 'error', __( 'Mail fetch remains paused. Reload the page and check the review confirmation.', 'ahx-wp-dms' ) ),
			'mail_release_ok'           => array( 'success', __( 'Mail fetch has been released. Check the mailbox before the next fetch.', 'ahx-wp-dms' ) ),
			'mail_release_audit_failed' => array( 'warning', __( 'Mail fetch was released, but the audit entry could not be saved.', 'ahx-wp-dms' ) ),
			'mailbox_saved'             => array( 'success', __( 'Central mailbox saved.', 'ahx-wp-dms' ) ),
			'mailbox_deleted'           => array( 'success', __( 'Central mailbox removed.', 'ahx-wp-dms' ) ),
			'mailbox_audit_failed'      => array( 'warning', __( 'The mailbox was changed, but the audit entry could not be saved.', 'ahx-wp-dms' ) ),
			'mail_cron_secret_revoked' => array( 'success', __( 'The external mail cron secret was revoked.', 'ahx-wp-dms' ) ),
			'mail_cron_secret_failed'  => array( 'error', __( 'The external mail cron secret could not be revoked.', 'ahx-wp-dms' ) ),
			'personal_saved'            => array( 'success', __( 'Personal mailbox saved.', 'ahx-wp-dms' ) ),
			'personal_deleted'          => array( 'success', __( 'Personal mailbox removed.', 'ahx-wp-dms' ) ),
			'personal_audit_failed'     => array( 'warning', __( 'The mailbox was changed, but the audit entry could not be saved.', 'ahx-wp-dms' ) ),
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
			wp_die( esc_html__( 'You are not allowed to access this page.', 'ahx-wp-dms' ), '', array( 'response' => 403 ) );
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
