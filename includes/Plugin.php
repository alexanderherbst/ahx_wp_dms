<?php
/**
 * Central plugin bootstrap and service container.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS;

use AHX\DMS\Admin\Admin;
use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Audit\AuditRepository;
use AHX\DMS\Capture\InboxImporter;
use AHX\DMS\Capture\MediaLibraryImporter;
use AHX\DMS\Capture\UploadService;
use AHX\DMS\Database\Schema;
use AHX\DMS\Domain\DocumentRepository;
use AHX\DMS\Domain\DocumentTypes;
use AHX\DMS\Domain\FieldRepository;
use AHX\DMS\Domain\FilingService;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Domain\VersionRepository;
use AHX\DMS\Indexing\ExtractorRegistry;
use AHX\DMS\Indexing\IndexService;
use AHX\DMS\Indexing\SearchService;
use AHX\DMS\Frontend\Browser;
use AHX\DMS\Mail\MailFetcher;
use AHX\DMS\Mail\CentralMailboxes;
use AHX\DMS\Mail\PersonalMailbox;
use AHX\DMS\Rest\Api;
use AHX\DMS\Rest\FolderApi;
use AHX\DMS\Retention\RetentionService;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Security\DocumentAccessPolicy;
use AHX\DMS\Security\MimeValidator;
use AHX\DMS\Security\RateLimiter;
use AHX\DMS\Setup\Cron;
use AHX\DMS\Storage\DownloadController;
use AHX\DMS\Storage\FileStorage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton that wires all plugin services together.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Instantiated services keyed by identifier.
	 *
	 * @var array<string, object>
	 */
	private array $services = array();

	/**
	 * Returns (and on first call boots) the plugin instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Private constructor; use instance().
	 */
	private function __construct() {
	}

	/**
	 * Lazily resolves a service by id.
	 *
	 * @param string $id Service identifier.
	 * @return object The service instance.
	 */
	public function get( string $id ): object {
		if ( ! isset( $this->services[ $id ] ) ) {
			$this->services[ $id ] = $this->create( $id );
		}
		return $this->services[ $id ];
	}

	/**
	 * Service factory.
	 *
	 * @param string $id Service identifier.
	 * @return object The created service.
	 * @throws \InvalidArgumentException When the service id is unknown.
	 */
	private function create( string $id ): object {
		switch ( $id ) {
			case 'options':
				return new Options();
			case 'schema':
				return new Schema();
			case 'post_types':
				return new PostTypes();
			case 'capabilities':
				return new Capabilities();
			case 'document_access':
				return new DocumentAccessPolicy();
			case 'storage':
				return new FileStorage();
			case 'mime_validator':
				return new MimeValidator( $this->options() );
			case 'documents':
				return new DocumentRepository();
			case 'document_types':
				return new DocumentTypes( $this );
			case 'filing':
				return new FilingService( $this );
			case 'versions':
				return new VersionRepository();
			case 'fields':
				return new FieldRepository();
			case 'audit_repository':
				return new AuditRepository( $this->document_access() );
			case 'audit':
				return new AuditLogger( $this->audit_repository(), $this->options() );
			case 'upload':
				return new UploadService( $this );
			case 'download':
				return new DownloadController( $this );
			case 'extractors':
				return new ExtractorRegistry();
			case 'index':
				return new IndexService( $this );
			case 'search':
				return new SearchService( $this->document_access() );
			case 'retention':
				return new RetentionService( $this );
			case 'inbox':
				return new InboxImporter( $this );
			case 'media_import':
				return new MediaLibraryImporter( $this );
			case 'mail':
				return new MailFetcher( $this );
			case 'central_mailboxes':
				return new CentralMailboxes( $this );
			case 'personal_mailbox':
				return new PersonalMailbox( $this );
			case 'rate_limiter':
				return new RateLimiter();
			case 'rest':
				return new Api( $this );
			case 'admin':
				return new Admin( $this );
			case 'cron':
				return new Cron( $this );
		}
		throw new \InvalidArgumentException( 'Unknown service: ' . esc_html( $id ) );
	}

	/**
	 * Registers all WordPress hooks.
	 */
	private function boot(): void {
		add_action( 'init', array( $this, 'on_init' ) );
		add_action( 'rest_api_init', array( $this, 'on_rest_api_init' ) );
		( new Browser() )->register_hooks();
		( new DocumentAccessPolicy() )->register_hooks();

		$this->cron()->register_hooks();
		$this->download()->register_hooks();
		$this->retention()->register_hooks();
		( new Privacy( $this ) )->register_hooks();
		add_action( 'remove_user_from_blog', array( $this->personal_mailbox(), 'on_remove_from_site' ), 10, 2 );
		add_action( 'deleted_user', array( $this->personal_mailbox(), 'on_deleted_user' ), 10, 1 );

		if ( is_admin() ) {
			$this->admin()->register_hooks();
		}

		add_action( 'admin_init', array( $this, 'maybe_upgrade' ) );
	}

	/**
	 * Init hook: text domain, post types, taxonomies.
	 */
	public function on_init(): void {
		load_plugin_textdomain( 'ahx-wp-dms', false, dirname( plugin_basename( AHX_DMS_FILE ) ) . '/languages' );
		$this->post_types()->register();
	}

	/**
	 * Registers REST routes.
	 */
	public function on_rest_api_init(): void {
		$this->rest()->register_routes();
		( new FolderApi( $this ) )->register_routes();
	}

	/**
	 * Runs database migrations when the stored schema version is outdated.
	 */
	public function maybe_upgrade(): void {
		$installed = get_option( 'ahx_dms_db_version', '' );
		if ( Schema::DB_VERSION !== $installed ) {
			if ( ! $this->schema()->install() ) {
				add_action( 'admin_notices', array( $this, 'schema_upgrade_notice' ) );
			}
		}
	}

	/**
	 * Warns administrators when a database migration could not be completed.
	 */
	public function schema_upgrade_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'AHX DMS could not update its database tables. Check the database permissions and server logs.', 'ahx-wp-dms' ) . '</p></div>';
		}
	}

	/**
	 * Returns the Options service.
	 */
	public function options(): Options {
		return $this->get( 'options' );
	}

	/**
	 * Returns the Schema service.
	 */
	public function schema(): Schema {
		return $this->get( 'schema' );
	}

	/**
	 * Returns the PostTypes service.
	 */
	public function post_types(): PostTypes {
		return $this->get( 'post_types' );
	}

	/**
	 * Returns the Capabilities service.
	 */
	public function capabilities(): Capabilities {
		return $this->get( 'capabilities' );
	}

	/**
	 * Returns the document visibility policy.
	 */
	public function document_access(): DocumentAccessPolicy {
		return $this->get( 'document_access' );
	}

	/**
	 * Returns the FileStorage service.
	 */
	public function storage(): FileStorage {
		return $this->get( 'storage' );
	}

	/**
	 * Returns the MimeValidator service.
	 */
	public function mime_validator(): MimeValidator {
		return $this->get( 'mime_validator' );
	}

	/**
	 * Returns the DocumentRepository service.
	 */
	public function documents(): DocumentRepository {
		return $this->get( 'documents' );
	}

	/** Returns document type definitions. */
	public function document_types(): DocumentTypes {
		return $this->get( 'document_types' );
	}

	/** Returns the automatic filing service. */
	public function filing(): FilingService {
		return $this->get( 'filing' );
	}

	/**
	 * Returns the VersionRepository service.
	 */
	public function versions(): VersionRepository {
		return $this->get( 'versions' );
	}

	/**
	 * Returns the FieldRepository service.
	 */
	public function fields(): FieldRepository {
		return $this->get( 'fields' );
	}

	/**
	 * Returns the AuditRepository service.
	 */
	public function audit_repository(): AuditRepository {
		return $this->get( 'audit_repository' );
	}

	/**
	 * Returns the AuditLogger service.
	 */
	public function audit(): AuditLogger {
		return $this->get( 'audit' );
	}

	/**
	 * Returns the UploadService service.
	 */
	public function upload(): UploadService {
		return $this->get( 'upload' );
	}

	/**
	 * Returns the DownloadController service.
	 */
	public function download(): DownloadController {
		return $this->get( 'download' );
	}

	/**
	 * Returns the ExtractorRegistry service.
	 */
	public function extractors(): ExtractorRegistry {
		return $this->get( 'extractors' );
	}

	/**
	 * Returns the IndexService service.
	 */
	public function index(): IndexService {
		return $this->get( 'index' );
	}

	/**
	 * Returns the SearchService service.
	 */
	public function search(): SearchService {
		return $this->get( 'search' );
	}

	/**
	 * Returns the RetentionService service.
	 */
	public function retention(): RetentionService {
		return $this->get( 'retention' );
	}

	/**
	 * Returns the InboxImporter service.
	 */
	public function inbox(): InboxImporter {
		return $this->get( 'inbox' );
	}

	/**
	 * Returns the MediaLibraryImporter service.
	 */
	public function media_import(): MediaLibraryImporter {
		return $this->get( 'media_import' );
	}

	/**
	 * Returns the MailFetcher service.
	 */
	public function mail(): MailFetcher {
		return $this->get( 'mail' );
	}

	/**
	 * Returns the central mailbox service.
	 */
	public function central_mailboxes(): CentralMailboxes {
		return $this->get( 'central_mailboxes' );
	}

	/**
	 * Returns the personal mailbox service.
	 */
	public function personal_mailbox(): PersonalMailbox {
		return $this->get( 'personal_mailbox' );
	}

	/**
	 * Returns the RateLimiter service.
	 */
	public function rate_limiter(): RateLimiter {
		return $this->get( 'rate_limiter' );
	}

	/**
	 * Returns the Api service.
	 */
	public function rest(): Api {
		return $this->get( 'rest' );
	}

	/**
	 * Returns the Admin service.
	 */
	public function admin(): Admin {
		return $this->get( 'admin' );
	}

	/**
	 * Returns the Cron service.
	 */
	public function cron(): Cron {
		return $this->get( 'cron' );
	}

	/**
	 * Logs a message, preferring the ahx_wp_core facade when available.
	 *
	 * @param string $level   Log level (info, warning, error).
	 * @param string $message Log message.
	 */
	public function log( string $level, string $message ): void {
		if ( function_exists( 'ahx_wp_core_log' ) ) {
			ahx_wp_core_log( $level, $message, 'ahx_wp_dms' );
			return;
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logger when ahx_wp_core is absent.
			error_log( sprintf( '[ahx_wp_dms] [%s] %s', $level, $message ) );
		}
	}
}
