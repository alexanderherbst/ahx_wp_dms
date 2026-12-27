<?php
/**
 * Documents list table.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Admin;

use AHX\DMS\Database\Schema;
use AHX\DMS\Domain\DocumentRepository;
use AHX\DMS\Domain\FilingService;
use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Domain\VersionRepository;
use AHX\DMS\Mail\OriginalMessage;
use AHX\DMS\Plugin;
use AHX\DMS\Security\Capabilities;
use AHX\DMS\Storage\DownloadController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List table for DMS documents with filters, search and bulk actions.
 */
final class DocumentsListTable extends \WP_List_Table {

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
		parent::__construct(
			array(
				'singular' => 'ahx_dms_document',
				'plural'   => 'ahx_dms_documents',
				'ajax'     => false,
			)
		);
		$this->plugin = $plugin;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_columns() {
		return array(
			'cb'            => '<input type="checkbox" />',
			'title'         => __( 'Title', 'ahx-wp-dms' ),
			'correspondent' => __( 'Correspondent', 'ahx-wp-dms' ),
			'category'      => __( 'Category', 'ahx-wp-dms' ),
			'doc_date'      => __( 'Document date', 'ahx-wp-dms' ),
			'reference'     => __( 'Reference', 'ahx-wp-dms' ),
			'amount'        => __( 'Amount', 'ahx-wp-dms' ),
			'file'          => __( 'File', 'ahx-wp-dms' ),
			'created'       => __( 'Captured', 'ahx-wp-dms' ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_sortable_columns() {
		return array(
			'title'    => array( 'title', false ),
			'doc_date' => array( 'doc_date', false ),
			'created'  => array( 'date', true ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_bulk_actions() {
		if ( ! current_user_can( Capabilities::DELETE ) ) {
			return array();
		}
		if ( 'trash' === $this->current_status() ) {
			return array(
				'restore' => __( 'Restore', 'ahx-wp-dms' ),
				'delete'  => __( 'Delete permanently', 'ahx-wp-dms' ),
			);
		}
		return array(
			'trash' => __( 'Move to trash', 'ahx-wp-dms' ),
		);
	}

	/**
	 * Handles bulk actions (called before prepare_items).
	 */
	public function process_bulk_action(): void {
		$action = $this->current_action();
		if ( ! $action ) {
			return;
		}
		check_admin_referer( 'bulk-' . $this->_args['plural'] );
		if ( ! current_user_can( Capabilities::DELETE ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'ahx-wp-dms' ), 403 );
		}
		$ids = isset( $_REQUEST['document'] ) ? array_map( 'absint', (array) $_REQUEST['document'] ) : array();
		$trash_failed = false;
		foreach ( $ids as $document_id ) {
			if ( ! $this->plugin->documents()->is_document( $document_id ) || ! $this->plugin->document_access()->can_read( $document_id ) ) {
				continue;
			}
			switch ( $action ) {
				case 'trash':
					if ( ! $this->plugin->documents()->trash( $document_id ) ) {
						$trash_failed = true;
					}
					break;
				case 'restore':
					$this->plugin->documents()->restore( $document_id );
					break;
				case 'delete':
					if ( ! $this->plugin->retention()->is_protected( $document_id ) ) {
						$this->plugin->documents()->delete_permanently( $document_id );
					}
					break;
			}
		}
		if ( $trash_failed ) {
			wp_die( esc_html__( 'Some documents could not be moved to the trash. Check the document list and trash before retrying.', 'ahx-wp-dms' ), '', array( 'response' => 409 ) );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function prepare_items() {
		$per_page = 20;
		$paged    = max( 1, (int) $this->get_pagenum() );

		$args = array(
			'post_type'      => PostTypes::POST_TYPE,
			'post_status'    => $this->current_status(),
			'posts_per_page' => $per_page,
			'paged'          => $paged,
		);
		$view = 'trash' === $this->current_status() ? 'all' : $this->current_view();
		if ( 'all' !== $view ) {
			$args['meta_query'] = array( OriginalMessage::meta_query( $view ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Separates archived mail from the document list.
		}
		if ( 'publish' === $this->current_status() && $this->filing_attention_only() ) {
			$args['meta_query'][] = array(
				'key'   => FilingService::META_PENDING,
				'value' => '1',
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'date';
		$order   = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
		if ( 'title' === $orderby ) {
			$args['orderby'] = 'title';
		} elseif ( 'doc_date' === $orderby ) {
			$args['meta_key'] = DocumentRepository::META_DOC_DATE; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting by document date is a core feature.
			$args['orderby']  = 'meta_value';
		} else {
			$args['orderby'] = 'date';
		}
		$args['order'] = $order;

		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		if ( '' !== $search ) {
			$ids              = $this->plugin->search()->document_ids_matching( $search, $view );
			$args['post__in'] = array() !== $ids ? $ids : array( 0 );
		}

		$tax_query = array();
		foreach ( array(
			'dms_category'      => PostTypes::TAX_CATEGORY,
			'dms_correspondent' => PostTypes::TAX_CORRESPONDENT,
		) as $param => $taxonomy ) {
			$term_id = isset( $_GET[ $param ] ) ? absint( $_GET[ $param ] ) : 0;
			if ( $term_id > 0 ) {
				$tax_query[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $term_id,
				);
			}
		}
		// phpcs:enable
		if ( array() !== $tax_query ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering is the core feature here.
		}

		$query       = 'publish' === $this->current_status() && $this->index_failed_only()
			? $this->query_with_failed_versions( $args )
			: new \WP_Query( $args );
		$this->items = $query->posts;

		$this->set_pagination_args(
			array(
				'total_items' => (int) $query->found_posts,
				'per_page'    => $per_page,
				'total_pages' => (int) $query->max_num_pages,
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
	}

	/**
	 * Restricts this list query to documents with at least one failed version.
	 *
	 * @param array<string, mixed> $args Document query arguments.
	 */
	private function query_with_failed_versions( array $args ): \WP_Query {
		global $wpdb;
		$query = new \WP_Query();
		$table = Schema::table( 'versions' );
		// Version status changes do not invalidate WordPress post-query caches.
		$args['cache_results'] = false;
		$where = static function ( $sql, $current ) use ( $query, $table, $wpdb ) {
			if ( $current === $query ) {
				$sql .= $wpdb->prepare(
					" AND EXISTS (SELECT 1 FROM {$table} ahx_failed_version WHERE ahx_failed_version.document_id = {$wpdb->posts}.ID AND ahx_failed_version.index_status = %s)",
					VersionRepository::INDEX_FAILED
				);
			}
			return $sql;
		};
		$split = static fn( $value, $current ) => $current === $query ? false : $value;
		$check_error = static function ( $value, $current ) use ( $query, $wpdb ) {
			if ( $current === $query && '' !== $wpdb->last_error ) {
				wp_die( esc_html__( 'Documents with failed indexing could not be loaded.', 'ahx-wp-dms' ), '', array( 'response' => 500 ) );
			}
			return $value;
		};
		add_filter( 'posts_where', $where, 10, 2 );
		add_filter( 'split_the_query', $split, 10, 2 );
		add_filter( 'found_posts_query', $check_error, 10, 2 );
		add_filter( 'posts_results', $check_error, 10, 2 );
		try {
			$query->query( $args );
		} finally {
			remove_filter( 'posts_where', $where, 10 );
			remove_filter( 'split_the_query', $split, 10 );
			remove_filter( 'found_posts_query', $check_error, 10 );
			remove_filter( 'posts_results', $check_error, 10 );
		}
		return $query;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function get_views() {
		$counts  = wp_count_posts( PostTypes::POST_TYPE );
		$current = $this->current_status();
		$view    = $this->current_view();
		$base    = admin_url( 'admin.php?page=' . Admin::PAGE_DOCUMENTS );
		$totals  = array();
		foreach ( array( 'documents', 'emails' ) as $scope ) {
			$query = new \WP_Query(
				array(
					'post_type'      => PostTypes::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array( OriginalMessage::meta_query( $scope ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Counts match the separate list views.
				)
			);
			$totals[ $scope ] = (int) $query->found_posts;
		}

		$views = array(
			'all'   => sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $base ),
				'publish' === $current && 'documents' === $view ? ' class="current"' : '',
				esc_html__( 'Active', 'ahx-wp-dms' ),
				$totals['documents']
			),
			'emails' => sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'view', 'emails', $base ) ),
				'publish' === $current && 'emails' === $view ? ' class="current"' : '',
				esc_html__( 'E-mail archive', 'ahx-wp-dms' ),
				$totals['emails']
			),
			'trash' => sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', 'trash', $base ) ),
				'trash' === $current ? ' class="current"' : '',
				esc_html__( 'Trash', 'ahx-wp-dms' ),
				(int) ( $counts->trash ?? 0 )
			),
		);
		if ( ! current_user_can( Capabilities::DELETE ) ) {
			unset( $views['trash'] );
		}
		return $views;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $which Table navigation position (top|bottom).
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$category      = isset( $_GET['dms_category'] ) ? absint( $_GET['dms_category'] ) : 0;
		$correspondent = isset( $_GET['dms_correspondent'] ) ? absint( $_GET['dms_correspondent'] ) : 0;
		// phpcs:enable
		echo '<div class="alignleft actions">';
		$this->dropdown( PostTypes::TAX_CATEGORY, 'dms_category', __( 'All categories', 'ahx-wp-dms' ), $category );
		$this->dropdown( PostTypes::TAX_CORRESPONDENT, 'dms_correspondent', __( 'All correspondents', 'ahx-wp-dms' ), $correspondent );
		if ( 'publish' === $this->current_status() ) {
			echo '<label class="screen-reader-text" for="ahx-dms-filing-filter">' . esc_html__( 'Automatic filing status', 'ahx-wp-dms' ) . '</label>';
			echo '<select id="ahx-dms-filing-filter" name="filing_attention">';
			echo '<option value="">' . esc_html__( 'All filing statuses', 'ahx-wp-dms' ) . '</option>';
			echo '<option value="1"' . selected( $this->filing_attention_only(), true, false ) . '>' . esc_html__( 'Automatic filing needs attention', 'ahx-wp-dms' ) . '</option>';
			echo '</select>';
			echo '<label class="screen-reader-text" for="ahx-dms-index-filter">' . esc_html__( 'Indexing status', 'ahx-wp-dms' ) . '</label>';
			echo '<select id="ahx-dms-index-filter" name="index_failed">';
			echo '<option value="">' . esc_html__( 'All indexing statuses', 'ahx-wp-dms' ) . '</option>';
			echo '<option value="1"' . selected( $this->index_failed_only(), true, false ) . '>' . esc_html__( 'At least one failed version', 'ahx-wp-dms' ) . '</option>';
			echo '</select>';
		}
		submit_button( __( 'Filter', 'ahx-wp-dms' ), '', 'filter_action', false );
		echo '</div>';
	}

	/**
	 * Renders a taxonomy dropdown.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param string $name     Query parameter.
	 * @param string $label    Empty option label.
	 * @param int    $selected Selected term id.
	 */
	private function dropdown( string $taxonomy, string $name, string $label, int $selected ): void {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		if ( ! is_array( $terms ) ) {
			return;
		}
		printf( '<select name="%s">', esc_attr( $name ) );
		printf( '<option value="0">%s</option>', esc_html( $label ) );
		foreach ( $terms as $term ) {
			printf(
				'<option value="%d"%s>%s</option>',
				(int) $term->term_id,
				selected( $selected, (int) $term->term_id, false ),
				esc_html( $term->name )
			);
		}
		echo '</select>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_Post $item Current post.
	 */
	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="document[]" value="%d" />', (int) $item->ID );
	}

	/**
	 * Title column with row actions.
	 *
	 * @param \WP_Post $item Current post.
	 */
	public function column_title( $item ): string {
		$document_id = (int) $item->ID;
		$edit_url    = add_query_arg(
			array(
				'page' => Admin::PAGE_DOCUMENT,
				'doc'  => $document_id,
			),
			admin_url( 'admin.php' )
		);

		$actions = array();
		if ( 'trash' !== $item->post_status ) {
			$actions['edit'] = sprintf( '<a href="%s">%s</a>', esc_url( $edit_url ), esc_html__( 'Edit', 'ahx-wp-dms' ) );
			$latest          = $this->plugin->versions()->latest( $document_id );
			if ( null !== $latest ) {
				$actions['download'] = sprintf(
					'<a href="%s">%s</a>',
					esc_url( DownloadController::url( (int) $latest['id'] ) ),
					esc_html__( 'Download', 'ahx-wp-dms' )
				);
			}
			if ( current_user_can( Capabilities::DELETE ) ) {
				$actions['trash'] = sprintf(
					'<a href="%s">%s</a>',
					esc_url( $this->action_url( $document_id, 'trash' ) ),
					esc_html__( 'Trash', 'ahx-wp-dms' )
				);
			}
		} elseif ( current_user_can( Capabilities::DELETE ) ) {
				$actions['restore'] = sprintf(
					'<a href="%s">%s</a>',
					esc_url( $this->action_url( $document_id, 'restore' ) ),
					esc_html__( 'Restore', 'ahx-wp-dms' )
				);
			if ( ! $this->plugin->retention()->is_protected( $document_id ) ) {
				$actions['delete'] = sprintf(
					'<a href="%s" onclick="return confirm(%s);">%s</a>',
					esc_url( $this->action_url( $document_id, 'delete' ) ),
					esc_js( '"' . __( 'Delete this document permanently?', 'ahx-wp-dms' ) . '"' ),
					esc_html__( 'Delete permanently', 'ahx-wp-dms' )
				);
			}
		}

		$title = '' !== $item->post_title ? $item->post_title : __( '(no title)', 'ahx-wp-dms' );
		$filing_attention = 'publish' === $item->post_status && '1' === get_post_meta( $document_id, FilingService::META_PENDING, true )
			? ' <span class="description">— ' . esc_html__( 'Automatic filing needs attention', 'ahx-wp-dms' ) . '</span>'
			: '';
		return sprintf(
			'<strong><a class="row-title" href="%s">%s</a></strong>%s%s',
			esc_url( $edit_url ),
			esc_html( $title ),
			$filing_attention,
			$this->row_actions( $actions )
		);
	}

	/**
	 * Builds a nonce-protected document action URL.
	 *
	 * @param int    $document_id Document id.
	 * @param string $task        Action task.
	 */
	private function action_url( int $document_id, string $task ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'ahx_dms_doc_action',
					'doc'    => $document_id,
					'task'   => $task,
				),
				admin_url( 'admin-post.php' )
			),
			'ahx_dms_doc_action_' . $document_id
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param \WP_Post $item        Current post.
	 * @param string   $column_name Column key.
	 */
	protected function column_default( $item, $column_name ) {
		$document_id = (int) $item->ID;
		switch ( $column_name ) {
			case 'correspondent':
				return esc_html( $this->term_names( $document_id, PostTypes::TAX_CORRESPONDENT ) );
			case 'category':
				return esc_html( $this->term_names( $document_id, PostTypes::TAX_CATEGORY ) );
			case 'doc_date':
				return esc_html( (string) get_post_meta( $document_id, DocumentRepository::META_DOC_DATE, true ) );
			case 'reference':
				return esc_html( (string) get_post_meta( $document_id, DocumentRepository::META_REFERENCE, true ) );
			case 'amount':
				$amount   = (string) get_post_meta( $document_id, DocumentRepository::META_AMOUNT, true );
				$currency = (string) get_post_meta( $document_id, DocumentRepository::META_CURRENCY, true );
				return '' === $amount ? '&#8211;' : esc_html( trim( $amount . ' ' . $currency ) );
			case 'file':
				$latest = $this->plugin->versions()->latest( $document_id );
				if ( null === $latest ) {
					return '&#8211;';
				}
				return sprintf(
					'%s<br /><span class="description">%s · v%d</span>',
					esc_html( strtoupper( (string) pathinfo( (string) $latest['original_filename'], PATHINFO_EXTENSION ) ) ),
					esc_html( size_format( (int) $latest['file_size'] ) ),
					(int) $latest['version_no']
				);
			case 'created':
				return esc_html( get_date_from_gmt( $item->post_date_gmt, get_option( 'date_format' ) . ' H:i' ) );
		}
		return '';
	}

	/**
	 * Current status filter (publish|trash).
	 */
	private function current_status(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'publish';
		return 'trash' === $status && current_user_can( Capabilities::DELETE ) ? 'trash' : 'publish';
	}

	/**
	 * Current active list view.
	 */
	private function current_view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( $_GET['view'] ) && is_string( $_GET['view'] ) && 'emails' === sanitize_key( wp_unslash( $_GET['view'] ) ) ? 'emails' : 'documents';
	}

	/**
	 * Whether the read-only filing attention filter is active.
	 */
	private function filing_attention_only(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( $_GET['filing_attention'] ) && is_string( $_GET['filing_attention'] ) && '1' === wp_unslash( $_GET['filing_attention'] );
	}

	/**
	 * Whether the read-only failed indexing filter is active.
	 */
	private function index_failed_only(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( $_GET['index_failed'] ) && is_string( $_GET['index_failed'] ) && '1' === wp_unslash( $_GET['index_failed'] );
	}

	/**
	 * Comma-separated term names.
	 *
	 * @param int    $document_id Document id.
	 * @param string $taxonomy    Taxonomy name.
	 */
	private function term_names( int $document_id, string $taxonomy ): string {
		$terms = get_the_terms( $document_id, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return '';
		}
		return implode( ', ', wp_list_pluck( $terms, 'name' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function no_items() {
		esc_html_e( 'No documents found.', 'ahx-wp-dms' );
	}
}
