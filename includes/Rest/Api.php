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
use AHX\DMS\Plugin;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Storage\DownloadController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles all REST routes. Cookie-authenticated requests
 * are protected by the standard X-WP-Nonce mechanism; every route has a
 * capability-based permission callback and write routes are rate limited.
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
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_document' ),
					'permission_callback' => $this->can( Capabilities::DELETE ),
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
				'permission_callback' => $this->can( Capabilities::VIEW_AUDIT ),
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
	 * Argument schema for the document list.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function list_args(): array {
		return array(
			'q'             => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status'        => array(
				'type'    => 'string',
				'enum'    => array( 'publish', 'trash', 'any' ),
				'default' => 'publish',
			),
			'category'      => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'tag'           => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'correspondent' => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'paged'         => array(
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			),
			'per_page'      => array(
				'type'    => 'integer',
				'default' => 20,
				'minimum' => 1,
				'maximum' => 100,
			),
		);
	}

	/**
	 * GET /documents
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function list_documents( \WP_REST_Request $request ): \WP_REST_Response {
		$args = array(
			'post_type'      => PostTypes::POST_TYPE,
			'post_status'    => (string) $request['status'],
			'paged'          => (int) $request['paged'],
			'posts_per_page' => (int) $request['per_page'],
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$search = trim( (string) ( $request['q'] ?? '' ) );
		if ( '' !== $search ) {
			$ids = $this->plugin->search()->document_ids_matching( $search );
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

		$this->plugin->retention()->apply_default_retention( (int) $ingested['document_id'] );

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
		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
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
		$document_id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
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
	 * DELETE /documents/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_document( \WP_REST_Request $request ) {
		$document_id = (int) $request['id'];
		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
			return $this->not_found();
		}
		$force = rest_sanitize_boolean( $request['force'] ?? false );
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
		if ( ! $deleted ) {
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
		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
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
		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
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
		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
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
		if ( ! $this->plugin->documents()->is_document( $document_id ) ) {
			return $this->not_found();
		}
		$result = $this->plugin->audit_repository()->query(
			array(
				'document_id' => $document_id,
				'paged'       => max( 1, (int) ( $request['paged'] ?? 1 ) ),
				'per_page'    => 50,
			)
		);
		return new \WP_REST_Response( $result );
	}

	/**
	 * GET /search
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function search( \WP_REST_Request $request ): \WP_REST_Response {
		$ids       = $this->plugin->search()->document_ids_matching( (string) $request['q'] );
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
	 * GET /fields
	 */
	public function list_fields(): \WP_REST_Response {
		return new \WP_REST_Response( array( 'fields' => $this->plugin->fields()->all( true ) ) );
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
		$created = $this->plugin->fields()->create(
			array(
				'field_key'     => (string) $request['field_key'],
				'label'         => (string) $request['label'],
				'field_type'    => (string) $request['field_type'],
				'field_options' => $request['field_options'] ?? array(),
				'sort_order'    => (int) ( $request['sort_order'] ?? 0 ),
				'is_active'     => true,
			)
		);
		if ( is_wp_error( $created ) ) {
			$created->add_data( array( 'status' => 400 ) );
			return $created;
		}
		return new \WP_REST_Response( $this->plugin->fields()->get( (int) $created ), 201 );
	}

	/**
	 * Extracts document metadata from a request body.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function meta_from_request( \WP_REST_Request $request ): array {
		$meta = array();
		foreach ( array( 'title', 'doc_date', 'reference', 'amount', 'currency', 'due_date', 'notes', 'retention_until' ) as $key ) {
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
		);
	}

	/**
	 * Standard 404 error.
	 */
	private function not_found(): \WP_Error {
		return new \WP_Error( 'ahx_dms_not_found', __( 'Document not found.', 'ahx-wp-dms' ), array( 'status' => 404 ) );
	}
}
