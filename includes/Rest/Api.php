<?php
/**
 * REST API (namespace ahx-dms/v1).
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Rest;

use AHX\DMS\Audit\AuditLogger;
use AHX\DMS\Domain\DocumentRepository;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Domain\PrimaryCorrespondent;
use AHX\DMS\Mail\OriginalMessage;
use AHX\DMS\Plugin;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Storage\DownloadController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles all REST routes. Cookie-authenticated requests
 * are protected by the standard X-WP-Nonce mechanism; every route has a
 * capability-based permission callback; selected write routes are rate limited.
 */
final class Api {

	public const REST_NAMESPACE = 'ahx-dms/v1';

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
	 * Registers all routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/mail/cron',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_external_mail_cron' ),
				'permission_callback' => array( $this, 'authorize_external_mail_cron' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/documents',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_documents' ),
					'permission_callback' => $this->can( Capabilities::READ ),
					'args'                => $this->list_args(),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_document' ),
					'permission_callback' => $this->can( Capabilities::UPLOAD ),
					'args'                => array(
						'document_type' => array( 'type' => 'string' ),
						'visibility' => array(
							'type'    => 'string',
							'enum'    => array( 'shared', 'private' ),
							'default' => 'shared',
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/documents/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_document' ),
					'permission_callback' => $this->can( Capabilities::READ ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_document' ),
					'permission_callback' => $this->can( Capabilities::EDIT ),
					'args'                => array(
						'document_type' => array( 'type' => 'string' ),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_document' ),
					'permission_callback' => $this->can( Capabilities::DELETE ),
					'args'                => array(
						'trash_only' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/documents/(?P<id>\d+)/primary-correspondent',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_primary_correspondent' ),
					'permission_callback' => $this->can( Capabilities::READ ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_primary_correspondent' ),
					'permission_callback' => $this->can( Capabilities::EDIT ),
					'args'                => array(
						'primary'  => array( 'type' => 'integer', 'minimum' => 0, 'required' => true ),
						'expected' => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{64}$', 'required' => true ),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/documents/(?P<id>\d+)/terms/(?P<kind>category|tag|correspondent)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'update_document_terms' ),
				'permission_callback' => $this->can( Capabilities::EDIT ),
				'args'                => array(
					'terms'    => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'expected' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
					'new_correspondent' => array(
						'type'      => 'string',
						'maxLength' => 200,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/documents/(?P<id>\d+)/restore',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'restore_document' ),
				'permission_callback' => $this->can( Capabilities::EDIT ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/documents/(?P<id>\d+)/versions',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_versions' ),
					'permission_callback' => $this->can( Capabilities::READ ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_version' ),
					'permission_callback' => $this->can( Capabilities::UPLOAD ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/documents/(?P<id>\d+)/audit',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_audit' ),
				'permission_callback' => array( $this, 'can_view_document_audit' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/search',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => $this->can( Capabilities::READ ),
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/terms',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_terms' ),
				'permission_callback' => $this->can( Capabilities::READ ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/document-types',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_document_types' ),
				'permission_callback' => $this->can( Capabilities::READ ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/fields',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_fields' ),
					'permission_callback' => $this->can( Capabilities::READ ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_field' ),
					'permission_callback' => $this->can( Capabilities::MANAGE_FIELDS ),
				),
			)
		);
	}

	/** Returns document type definitions to authorized readers. */
	public function list_document_types() {
		$types = $this->plugin->document_types()->all();
		if ( is_wp_error( $types ) ) {
			$types->add_data( array( 'status' => 500 ) );
			return $types;
		}
		$revisions = array();
		foreach ( $types as $key => $type ) {
			$revisions[ $key ] = $this->plugin->document_types()->document_revision( $type );
			unset( $types[ $key ]['filing_rules'] );
		}
		return new \WP_REST_Response(
			array(
				'types'     => $types,
				'revisions' => $revisions,
			)
		);
	}

	/**
	 * Builds a capability permission callback.
	 *
	 * @param string $capability Required capability.
	 */
	private function can( string $capability ): callable {
		return static function () use ( $capability ): bool|\WP_Error {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'ahx_dms_unauthorized', __( 'Authentication required.', 'ahx-wp-dms' ), array( 'status' => 401 ) );
			}
			return current_user_can( $capability );
		};
	}

	/**
	 * Checks document visibility before the audit capability to avoid disclosing private IDs.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function can_view_document_audit( \WP_REST_Request $request ): bool|\WP_Error {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'ahx_dms_unauthorized', __( 'Authentication required.', 'ahx-wp-dms' ), array( 'status' => 401 ) );
		}

		$document_id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
			return $this->not_found();
		}

		return current_user_can( Capabilities::VIEW_AUDIT );
	}

	/**
	 * Argument schema for the document list.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function list_args(): array {
		return array(
			'q'                 => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status'            => array(
				'type'    => 'string',
				'enum'    => array( 'publish', 'trash', 'any' ),
				'default' => 'publish',
			),
			'view'              => array(
				'type'    => 'string',
				'enum'    => array( 'documents', 'emails' ),
				'default' => 'documents',
			),
			'category'          => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'tag'               => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'correspondent'     => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'folder'            => array(
				'type'    => 'integer',
				'default' => 0,
				'minimum' => 0,
			),
			'folder_assignment' => array(
				'type'    => 'string',
				'enum'    => array( 'all', 'assigned', 'unassigned' ),
				'default' => 'all',
			),
			'paged'             => array(
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			),
			'per_page'          => array(
				'type'    => 'integer',
				'default' => 20,
				'minimum' => 1,
				'maximum' => 100,
			),
		);
	}

	/**
	 * Authorizes the external cron endpoint with HTTPS and a bearer secret.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function authorize_external_mail_cron( \WP_REST_Request $request ) {
		if ( ! is_ssl() ) {
			return new \WP_Error( 'ahx_dms_mail_cron_https', __( 'The external mail cron endpoint requires HTTPS.', 'ahx-wp-dms' ), array( 'status' => 403 ) );
		}
		if ( ! $this->plugin->rate_limiter()->allow( 'external_mail_cron_attempt', 10, MINUTE_IN_SECONDS ) ) {
			return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ), array( 'status' => 429 ) );
		}
		$authorization = $request->get_header( 'authorization' );
		if ( ! is_string( $authorization ) || ! preg_match( '/^Bearer ([A-Za-z0-9]{64})$/D', $authorization, $matches ) ||
			! $this->plugin->central_mailboxes()->verifies_cron_secret( $matches[1] ) ) {
			return new \WP_Error( 'ahx_dms_mail_cron_auth', __( 'External mail cron authentication failed.', 'ahx-wp-dms' ), array( 'status' => 401 ) );
		}
		if ( ! $this->plugin->rate_limiter()->allow( 'external_mail_cron', 1, MINUTE_IN_SECONDS ) ) {
			return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ), array( 'status' => 429 ) );
		}
		return true;
	}

	/**
	 * Runs the enabled central mailboxes for an authenticated external cron.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function run_external_mail_cron() {
		$result = $this->plugin->cron()->run_mail();
		if ( is_wp_error( $result ) ) {
			$this->plugin->log( 'error', 'External mail cron could not complete: ' . $result->get_error_message() );
			return new \WP_Error( 'ahx_dms_mail_cron_failed', __( 'The mail fetch could not be completed.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
		}
		return new \WP_REST_Response(
			array(
				'status'      => 0 < $result['failed'] || 0 < $result['unprotected'] || null !== $this->plugin->mail()->pending() ? 'review_required' : 'completed',
				'mailboxes'   => $result['mailboxes'],
				'fetched'     => $result['fetched'],
				'documents'   => $result['documents'],
				'failed'      => $result['failed'],
				'unprotected' => $result['unprotected'],
				'observed_mailboxes' => $result['observed_mailboxes'],
				'unseen_at_start' => $result['unseen_at_start'],
			),
			200
		);
	}

	/**
	 * GET /documents
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_documents( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$status = (string) $request['status'];
		if (
			in_array( $status, array( 'trash', 'any' ), true ) &&
			! current_user_can( Capabilities::DELETE )
		) {
			return new \WP_Error(
				'ahx_dms_status_forbidden',
				__( 'You are not allowed to view documents in this status.', 'ahx-wp-dms' ),
				array( 'status' => 403 )
			);
		}

		$view = 'emails' === $request['view'] ? 'emails' : 'documents';
		$args = array(
			'post_type'      => PostTypes::POST_TYPE,
			'post_status'    => $status,
			'paged'          => (int) $request['paged'],
			'posts_per_page' => (int) $request['per_page'],
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => array( OriginalMessage::meta_query( $view ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The archive view is a core filter.
		);

		$assignment = (string) ( $request['folder_assignment'] ?? 'all' );
		$search     = trim( (string) ( $request['q'] ?? '' ) );
		if ( '' !== $search ) {
			$ids = $this->plugin->search()->document_ids_matching( $search, $view, $assignment );
			if ( array() === $ids ) {
				return new \WP_REST_Response(
					array(
						'documents' => array(),
						'total'     => 0,
						'pages'     => 0,
					)
				);
			}
			$args['post__in'] = $ids;
		}

		$tax_query = array();
		foreach ( array(
			'category'      => PostTypes::TAX_CATEGORY,
			'tag'           => PostTypes::TAX_TAG,
			'correspondent' => PostTypes::TAX_CORRESPONDENT,
		) as $param => $taxonomy ) {
			$term_id = (int) $request[ $param ];
			if ( $term_id > 0 ) {
				$tax_query[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $term_id,
				);
			}
		}
		$folder = (int) $request['folder'];
		if ( $folder > 0 ) {
			$tax_query[] = array(
				'taxonomy'         => PostTypes::TAX_FOLDER,
				'field'            => 'term_id',
				'terms'            => $folder,
				'include_children' => false,
			);
		}
		if ( in_array( $assignment, array( 'assigned', 'unassigned' ), true ) ) {
			$tax_query[] = array(
				'taxonomy' => PostTypes::TAX_FOLDER,
				'operator' => 'assigned' === $assignment ? 'EXISTS' : 'NOT EXISTS',
			);
		}
		if ( array() !== $tax_query ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering is the core feature here.
		}

		$query     = new \WP_Query( $args );
		$documents = array();
		foreach ( $query->posts as $post ) {
			$documents[] = $this->document_response( (int) $post->ID );
		}

		return new \WP_REST_Response(
			array(
				'documents' => $documents,
				'total'     => (int) $query->found_posts,
				'pages'     => (int) $query->max_num_pages,
			)
		);
	}

	/**
	 * POST /documents (multipart upload).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_document( \WP_REST_Request $request ) {
		$permission = $this->retention_permission( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		if ( ! $this->plugin->rate_limiter()->allow( 'upload', 120, 300 ) ) {
			return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ), array( 'status' => 429 ) );
		}

		$files = $request->get_file_params();
		$file  = $files['file'] ?? null;
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new \WP_Error( 'ahx_dms_no_file', __( 'No file was uploaded.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
		}
		if ( ! empty( $file['error'] ) ) {
			return new \WP_Error( 'ahx_dms_upload_error', __( 'The upload failed. Please try again.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
		}

		$meta     = $this->meta_from_request( $request );
		$ingested = $this->plugin->upload()->ingest_new_document(
			(string) $file['tmp_name'],
			sanitize_file_name( (string) $file['name'] ),
			$meta,
			'upload',
			true
		);
		if ( is_wp_error( $ingested ) ) {
			$ingested->add_data( array( 'status' => 400 ) );
			return $ingested;
		}

		$response                 = $this->document_response( (int) $ingested['document_id'] );
		$response['duplicate_of'] = $ingested['duplicate_of'];
		return new \WP_REST_Response( $response, 201 );
	}

	/**
	 * GET /documents/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_document( \WP_REST_Request $request ) {
		$document_id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
			return $this->not_found();
		}
		return new \WP_REST_Response( $this->document_response( $document_id ) );
	}

	/**
	 * PATCH /documents/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_document( \WP_REST_Request $request ) {
		$permission = $this->retention_permission( $request );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$document_id = (int) $request['id'];
		if (
			! $this->plugin->documents()->is_document( $document_id ) ||
			! $this->plugin->document_access()->can_read( $document_id ) ||
			'publish' !== get_post_status( $document_id )
		) {
			return $this->not_found();
		}
		$meta   = $this->meta_from_request( $request );
		$result = $this->plugin->documents()->update( $document_id, $meta );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}
		$this->plugin->audit()->log( AuditLogger::ACTION_UPDATED, $document_id, 0, array( 'fields' => array_keys( $meta ) ) );
		return new \WP_REST_Response( $this->document_response( $document_id ) );
	}

	/**
	 * Reads the primary correspondent of an accessible active document.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_primary_correspondent( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $id ) || ! $this->plugin->document_access()->can_read( $id ) || 'publish' !== get_post_status( $id ) ) {
			return $this->not_found();
		}
		$primary = ( new PrimaryCorrespondent( $this->plugin->storage() ) )->describe( $id );
		if ( is_wp_error( $primary ) ) {
			$primary->add_data( array( 'status' => 500 ) );
			return $primary;
		}
		return new \WP_REST_Response( $primary );
	}

	/**
	 * Changes the primary correspondent under the shared folder lock.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_primary_correspondent( \WP_REST_Request $request ) {
		if ( ! $this->plugin->rate_limiter()->allow( 'document_terms', 120, 300 ) ) {
			return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ), array( 'status' => 429 ) );
		}
		$id       = (int) $request['id'];
		$primary  = $request->get_param( 'primary' );
		$expected = $request->get_param( 'expected' );
		if ( ! is_int( $primary ) || $primary < 0 || ! is_string( $expected ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected ) ) {
			return new \WP_Error( 'ahx_dms_primary_invalid', __( 'Select a correspondent assigned to this document.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
		}
		$result = $this->plugin->storage()->with_folder_write_lock(
			function () use ( $id, $primary, $expected ) {
				if ( ! $this->plugin->documents()->is_document( $id ) || ! $this->plugin->document_access()->can_read( $id ) || 'publish' !== get_post_status( $id ) ) {
					return $this->not_found();
				}
				$service = new PrimaryCorrespondent( $this->plugin->storage() );
				$previous = $service->get( $id );
				if ( is_wp_error( $previous ) ) {
					$previous->add_data( array( 'status' => 500 ) );
					return $previous;
				}
				$saved = $service->set( $id, $primary, $expected );
				if ( is_wp_error( $saved ) ) {
					$code = $saved->get_error_code();
					$status = 'ahx_dms_primary_invalid' === $code ? 400 : ( 'ahx_dms_primary_conflict' === $code ? 409 : 500 );
					$saved->add_data( array( 'status' => $status ) );
					return $saved;
				}
				if ( $primary !== $previous && ! $this->plugin->audit()->log( AuditLogger::ACTION_UPDATED, $id, 0, array( 'fields' => array( 'primary_correspondent' ) ) ) ) {
					$this->plugin->log( 'error', 'A primary correspondent changed but its audit entry could not be saved.' );
					return new \WP_Error( 'ahx_dms_primary_audit', __( 'The primary correspondent was changed, but its audit entry could not be saved. Contact an administrator before retrying.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
				}
				$filing = $this->plugin->filing()->reconcile( $id );
				if ( is_wp_error( $filing ) ) {
					return new \WP_Error(
						'ahx_dms_primary_filing',
						sprintf(
							/* translators: 1: document ID, 2: filing error message */
							__( 'The primary correspondent changed for document #%1$d, but automatic filing could not be updated: %2$s', 'ahx-wp-dms' ),
							$id,
							$filing->get_error_message()
						),
						array( 'status' => 500 )
					);
				}
				$described = $service->describe( $id );
				if ( is_wp_error( $described ) ) {
					return new \WP_Error( 'ahx_dms_primary_unconfirmed', __( 'The primary correspondent was saved, but its current status could not be confirmed. Reload and check the document before retrying.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
				}
				return new \WP_REST_Response( $described );
			}
		);
		if ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'ahx_dms_lock_busy', 'ahx_dms_lock_failed' ), true ) ) {
			$result->add_data( array( 'status' => 409 ) );
		}
		return $result;
	}

	/**
	 * Replaces one document taxonomy assignment using existing term IDs.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_document_terms( \WP_REST_Request $request ) {
		if ( ! $this->plugin->rate_limiter()->allow( 'document_terms', 120, 300 ) ) {
			return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ), array( 'status' => 429 ) );
		}
		$document_id = (int) $request['id'];
		$taxonomies  = array(
			'category'      => PostTypes::TAX_CATEGORY,
			'tag'           => PostTypes::TAX_TAG,
			'correspondent' => PostTypes::TAX_CORRESPONDENT,
		);
		$kind        = (string) $request['kind'];
		$term_ids    = $request->get_param( 'terms' );
		$expected    = $request->get_param( 'expected' );
		$new_name    = $request->get_param( 'new_correspondent' );
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) || 'publish' !== get_post_status( $document_id ) ) {
			return $this->not_found();
		}
		if ( ! isset( $taxonomies[ $kind ] ) || ! is_array( $term_ids ) || ! array_is_list( $term_ids ) || ! is_array( $expected ) || ! array_is_list( $expected ) ) {
			return new \WP_Error( 'ahx_dms_terms_invalid', __( 'Invalid document terms.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
		}
		if ( null !== $new_name && ( ! is_string( $new_name ) || ( '' !== trim( $new_name ) && 'correspondent' !== $kind ) ) ) {
			return new \WP_Error( 'ahx_dms_terms_invalid', __( 'Invalid document terms.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
		}
		$raw_name = is_string( $new_name ) ? trim( $new_name ) : '';
		$new_name = sanitize_text_field( $raw_name );
		if ( '' !== $raw_name && '' === $new_name ) {
			return new \WP_Error( 'ahx_dms_terms_invalid', __( 'Invalid document terms.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
		}
		foreach ( $expected as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				return new \WP_Error( 'ahx_dms_terms_invalid', __( 'Invalid document terms.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
			}
		}
		$locked = $this->plugin->storage()->begin_folder_write();
		if ( is_wp_error( $locked ) ) {
			return new \WP_Error( 'ahx_dms_terms_busy', __( 'Assignments are busy. Please try again later.', 'ahx-wp-dms' ), array( 'status' => 409 ) );
		}
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) || 'publish' !== get_post_status( $document_id ) ) {
			return $this->not_found();
		}
		if ( '' !== $new_name && \AHX\DMS\Security\DocumentAccessPolicy::PRIVATE === get_post_meta( $document_id, \AHX\DMS\Domain\DocumentRepository::META_VISIBILITY, true ) ) {
			return new \WP_Error( 'ahx_dms_private_correspondent', __( 'New correspondents cannot be created from private documents. Select an existing correspondent instead.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
		}
		$current = wp_get_object_terms( $document_id, $taxonomies[ $kind ], array( 'fields' => 'ids' ) );
		if ( is_wp_error( $current ) ) {
			return new \WP_Error( 'ahx_dms_terms_read', __( 'Document filters could not be loaded.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
		}
		$current  = array_values( array_unique( array_map( 'intval', $current ) ) );
		$expected = array_values( array_unique( $expected ) );
		sort( $current );
		sort( $expected );
		if ( $current !== $expected ) {
			return new \WP_Error( 'ahx_dms_terms_conflict', __( 'The assignments changed elsewhere. Reload the document before retrying.', 'ahx-wp-dms' ), array( 'status' => 409 ) );
		}
		$terms = array();
		foreach ( $term_ids as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				return new \WP_Error( 'ahx_dms_terms_invalid', __( 'Invalid document terms.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
			}
			$term = $this->plugin->document_access()->visible_term( $id, $taxonomies[ $kind ] );
			if ( is_wp_error( $term ) ) {
				return new \WP_Error( 'ahx_dms_terms_read', __( 'Document filters could not be loaded.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
			}
			if ( ! $term instanceof \WP_Term ) {
				return new \WP_Error( 'ahx_dms_terms_invalid', __( 'Invalid document terms.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
			}
			$terms[ $id ] = $id;
		}
		if ( 'correspondent' === $kind ) {
			$retained = ( new PrimaryCorrespondent( $this->plugin->storage() ) )->require_retained( $document_id, array_values( $terms ) );
			if ( is_wp_error( $retained ) ) {
				$retained->add_data( array( 'status' => 'ahx_dms_primary_retained' === $retained->get_error_code() ? 409 : 500 ) );
				return $retained;
			}
		}
		$new_term = null;
		if ( '' !== $new_name ) {
			$matches = get_terms(
				array(
					'taxonomy'   => $taxonomies[ $kind ],
					'name'       => $new_name,
					'hide_empty' => false,
				)
			);
			global $wpdb;
			if ( is_wp_error( $matches ) || '' !== $wpdb->last_error ) {
				return new \WP_Error( 'ahx_dms_terms_read', __( 'Document filters could not be loaded.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
			}
			$new_id = 0;
			foreach ( $matches as $match ) {
				if ( $match instanceof \WP_Term && strtolower( $match->name ) === strtolower( $new_name ) ) {
					$new_id = (int) $match->term_id;
					break;
				}
			}
			if ( 0 === $new_id ) {
				$created = wp_insert_term( wp_slash( $new_name ), $taxonomies[ $kind ], array( 'slug' => 'ahx-' . wp_generate_uuid4() ) );
				if ( is_wp_error( $created ) ) {
					return new \WP_Error( 'ahx_dms_correspondent_create', __( 'The correspondent could not be added.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
				}
				$new_id = (int) $created['term_id'];
			}
			$resolved = $this->plugin->document_access()->visible_term( $new_id, $taxonomies[ $kind ] );
			if ( is_wp_error( $resolved ) ) {
				return new \WP_Error( 'ahx_dms_terms_read', __( 'Document filters could not be loaded.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
			}
			if ( ! $resolved instanceof \WP_Term ) {
				return new \WP_Error( 'ahx_dms_correspondent_create', __( 'The correspondent could not be added.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
			}
			$terms[ $new_id ] = $new_id;
			$new_term = array( 'id' => $new_id, 'name' => $resolved->name, 'parent' => (int) $resolved->parent );
		}
		$normalized = array_values( $terms );
		sort( $normalized );
		if ( $normalized === $current ) {
			return new \WP_REST_Response( array( 'updated' => true, 'new_term' => $new_term ) );
		}
		$result = wp_set_object_terms( $document_id, $normalized, $taxonomies[ $kind ], false );
		if ( is_wp_error( $result ) || false === $result ) {
			if ( null !== $new_term ) {
				return new \WP_Error( 'ahx_dms_terms_write', __( 'The correspondent or its assignment could not be confirmed. Reload and check before retrying.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
			}
			return new \WP_Error( 'ahx_dms_terms_write', __( 'The assignments could not be confirmed. Refresh the document before retrying.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
		}
		$details = array(
			'taxonomy' => $kind,
			'term_ids' => $normalized,
		);
		if ( ! $this->plugin->audit()->log( AuditLogger::ACTION_UPDATED, $document_id, 0, $details ) ) {
			$this->plugin->log( 'error', 'A document assignment changed but its audit entry could not be saved.' );
			return new \WP_Error( 'ahx_dms_terms_audit_failed', __( 'The assignments were changed, but their audit entry could not be saved. Contact an administrator before retrying.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
		}
		$filing = $this->plugin->filing()->reconcile( $document_id );
		if ( is_wp_error( $filing ) ) {
			return new \WP_Error(
				'ahx_dms_terms_filing',
				sprintf(
					/* translators: 1: document ID, 2: filing error message */
					__( 'The assignments changed for document #%1$d, but automatic filing could not be updated: %2$s', 'ahx-wp-dms' ),
					$document_id,
					$filing->get_error_message()
				),
				array( 'status' => 500 )
			);
		}
		return new \WP_REST_Response( array( 'updated' => true, 'new_term' => $new_term ) );
	}

	/**
	 * DELETE /documents/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_document( \WP_REST_Request $request ) {
		$document_id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
			return $this->not_found();
		}
		$force      = rest_sanitize_boolean( $request['force'] ?? false );
		$trash_only = rest_sanitize_boolean( $request['trash_only'] ?? false );
		if ( $trash_only && ( $force || ! EMPTY_TRASH_DAYS || 'publish' !== get_post_status( $document_id ) ) ) {
			return new \WP_Error(
				'ahx_dms_trash_unavailable',
				__( 'The document cannot be moved to the trash. Check that the trash is enabled and the document is active.', 'ahx-wp-dms' ),
				array( 'status' => 409 )
			);
		}
		if ( $force ) {
			if ( $this->plugin->retention()->is_protected( $document_id ) ) {
				return new \WP_Error(
					'ahx_dms_retention_protected',
					__( 'This document is protected by its retention period and cannot be deleted permanently yet.', 'ahx-wp-dms' ),
					array( 'status' => 409 )
				);
			}
			$deleted = $this->plugin->documents()->delete_permanently( $document_id );
		} else {
			$deleted = $this->plugin->documents()->trash( $document_id );
		}
		if ( ! $deleted || ( $trash_only && 'trash' !== get_post_status( $document_id ) ) ) {
			return new \WP_Error( 'ahx_dms_delete_failed', __( 'The document could not be deleted.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
		}
		return new \WP_REST_Response(
			array(
				'deleted' => true,
				'force'   => $force,
			)
		);
	}

	/**
	 * POST /documents/{id}/restore
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function restore_document( \WP_REST_Request $request ) {
		$document_id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
			return $this->not_found();
		}
		if ( ! $this->plugin->documents()->restore( $document_id ) ) {
			return new \WP_Error( 'ahx_dms_restore_failed', __( 'The document could not be restored.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
		}
		return new \WP_REST_Response( $this->document_response( $document_id ) );
	}

	/**
	 * GET /documents/{id}/versions
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_versions( \WP_REST_Request $request ) {
		$document_id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
			return $this->not_found();
		}
		$versions = array_map(
			array( $this, 'version_response' ),
			$this->plugin->versions()->for_document( $document_id )
		);
		return new \WP_REST_Response( array( 'versions' => $versions ) );
	}

	/**
	 * POST /documents/{id}/versions
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_version( \WP_REST_Request $request ) {
		if ( ! $this->plugin->rate_limiter()->allow( 'upload', 120, 300 ) ) {
			return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ), array( 'status' => 429 ) );
		}
		$document_id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
			return $this->not_found();
		}
		if ( 'publish' !== get_post_status( $document_id ) ) {
			return $this->not_found();
		}
		$files = $request->get_file_params();
		$file  = $files['file'] ?? null;
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new \WP_Error( 'ahx_dms_no_file', __( 'No file was uploaded.', 'ahx-wp-dms' ), array( 'status' => 400 ) );
		}
		$ingested = $this->plugin->upload()->ingest_new_version(
			$document_id,
			(string) $file['tmp_name'],
			sanitize_file_name( (string) $file['name'] ),
			true
		);
		if ( is_wp_error( $ingested ) ) {
			$ingested->add_data( array( 'status' => 400 ) );
			return $ingested;
		}
		return new \WP_REST_Response( $this->document_response( $document_id ), 201 );
	}

	/**
	 * GET /documents/{id}/audit
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_audit( \WP_REST_Request $request ) {
		$document_id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
			return $this->not_found();
		}
		$result = $this->plugin->audit_repository()->query(
			array(
				'document_id' => $document_id,
				'paged'       => max( 1, (int) ( $request['paged'] ?? 1 ) ),
				'per_page'    => 50,
			)
		);
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 500 ) );
			return $result;
		}
		return new \WP_REST_Response( $result );
	}

	/**
	 * GET /search
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function search( \WP_REST_Request $request ): \WP_REST_Response {
		$ids       = array_values(
			array_filter(
				$this->plugin->search()->document_ids_matching( (string) $request['q'] ),
				function ( int $document_id ): bool {
					return 'publish' === get_post_status( $document_id ) && $this->plugin->document_access()->can_read( $document_id );
				}
			)
		);
		$documents = array();
		foreach ( array_slice( $ids, 0, 50 ) as $id ) {
			if ( $this->plugin->documents()->is_document( $id ) && 'trash' !== get_post_status( $id ) ) {
				$documents[] = $this->document_response( $id );
			}
		}
		return new \WP_REST_Response(
			array(
				'documents' => $documents,
				'total'     => count( $ids ),
			)
		);
	}

	/**
	 * GET /terms: filter choices for the document taxonomies.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_terms() {
		$result = array();
		foreach ( array(
			'categories'     => PostTypes::TAX_CATEGORY,
			'tags'           => PostTypes::TAX_TAG,
			'correspondents' => PostTypes::TAX_CORRESPONDENT,
		) as $key => $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);
			if ( is_wp_error( $terms ) ) {
				return new \WP_Error( 'ahx_dms_terms_read', __( 'Document filters could not be loaded.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
			}
			$result[ $key ] = array_map(
				static fn( \WP_Term $term ): array => array(
					'id'     => (int) $term->term_id,
					'parent' => (int) $term->parent,
					'name'   => $term->name,
				),
				$terms
			);
		}
		return new \WP_REST_Response( $result );
	}

	/**
	 * GET /fields
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function list_fields() {
		global $wpdb;
		$fields = $this->plugin->fields()->all( true );
		if ( '' !== $wpdb->last_error ) {
			return new \WP_Error( 'ahx_dms_fields_read', __( 'Custom fields could not be loaded.', 'ahx-wp-dms' ), array( 'status' => 500 ) );
		}
		return new \WP_REST_Response( array( 'fields' => $fields ) );
	}

	/**
	 * POST /fields
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_field( \WP_REST_Request $request ) {
		if ( ! $this->plugin->rate_limiter()->allow( 'fields', 30, 300 ) ) {
			return new \WP_Error( 'ahx_dms_rate_limited', __( 'Too many requests. Please wait a moment.', 'ahx-wp-dms' ), array( 'status' => 429 ) );
		}
		$created = $this->plugin->storage()->with_folder_write_lock(
			fn() => $this->plugin->fields()->create( array(
				'field_key'     => (string) $request['field_key'],
				'label'         => (string) $request['label'],
				'field_type'    => (string) $request['field_type'],
				'field_options' => $request['field_options'] ?? array(),
				'sort_order'    => (int) ( $request['sort_order'] ?? 0 ),
				'is_active'     => true,
			) )
		);
		if ( is_wp_error( $created ) ) {
			$created->add_data( array( 'status' => 400 ) );
			return $created;
		}
		return new \WP_REST_Response( $this->plugin->fields()->get( (int) $created ), 201 );
	}

	/**
	 * Prevents changing retention without the settings capability.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	private function retention_permission( \WP_REST_Request $request ) {
		if ( null !== $request->get_param( 'retention_until' ) && ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			return new \WP_Error( 'ahx_dms_retention_forbidden', __( 'You are not allowed to change the retention period.', 'ahx-wp-dms' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Extracts document metadata from a request body.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function meta_from_request( \WP_REST_Request $request ): array {
		$meta = array();
		foreach ( array( 'title', 'doc_date', 'reference', 'amount', 'currency', 'due_date', 'notes', 'retention_until', 'visibility', 'document_type', 'expected_type_revision' ) as $key ) {
			$value = $request->get_param( $key );
			if ( null !== $value ) {
				$meta[ $key ] = (string) $value;
			}
		}
		foreach ( array( 'categories', 'tags', 'correspondents' ) as $key ) {
			$value = $request->get_param( $key );
			if ( null !== $value ) {
				$meta[ $key ] = is_string( $value ) ? array_filter( array_map( 'trim', explode( ',', $value ) ) ) : (array) $value;
			}
		}
		$custom = $request->get_param( 'custom_fields' );
		if ( is_array( $custom ) ) {
			$meta['custom_fields'] = $custom;
		}
		return $meta;
	}

	/**
	 * Builds the public representation of a document.
	 *
	 * @param int $document_id Document id.
	 * @return array<string, mixed>
	 */
	private function document_response( int $document_id ): array {
		$document = $this->plugin->documents()->get( $document_id );
		if ( null === $document ) {
			return array( 'id' => $document_id );
		}
		$latest = $this->plugin->versions()->latest( $document_id );
		if ( null !== $latest ) {
			$document['latest_version'] = $this->version_response( $latest );
		}
		$original = OriginalMessage::readable_original( $document_id, $this->plugin->document_access() );
		if ( $original > 0 ) {
			$document['original_email'] = array(
				'id'    => $original,
				'title' => get_the_title( $original ),
			);
		}
		$document['is_archived_email'] = '1' === get_post_meta( $document_id, OriginalMessage::META_ARCHIVED, true );
		$document['filing_pending'] = '1' === get_post_meta( $document_id, \AHX\DMS\Domain\FilingService::META_PENDING, true );
		$document['edit_url'] = add_query_arg(
			array(
				'page' => 'ahx-dms-document',
				'doc'  => $document_id,
			),
			admin_url( 'admin.php' )
		);
		return $document;
	}

	/**
	 * Builds the public representation of a version row.
	 *
	 * @param array<string, mixed> $version Version row.
	 * @return array<string, mixed>
	 */
	public function version_response( array $version ): array {
		return array(
			'id'                => (int) $version['id'],
			'version_no'        => (int) $version['version_no'],
			'original_filename' => (string) $version['original_filename'],
			'mime_type'         => (string) $version['mime_type'],
			'file_size'         => (int) $version['file_size'],
			'sha256'            => (string) $version['sha256'],
			'index_status'      => (string) $version['index_status'],
			'created_at'        => (string) $version['created_at'],
			'download_url'      => DownloadController::url( (int) $version['id'] ),
			'preview_url'       => DownloadController::url( (int) $version['id'], true ),
		);
	}

	/**
	 * Standard 404 error.
	 */
	private function not_found(): \WP_Error {
		return new \WP_Error( 'ahx_dms_not_found', __( 'Document not found.', 'ahx-wp-dms' ), array( 'status' => 404 ) );
	}
}
