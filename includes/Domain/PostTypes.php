<?php
/**
 * Custom post type and taxonomy registration.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Domain;

use AHX\DMS\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the document post type and its taxonomies.
 */
final class PostTypes {

	public const POST_TYPE         = 'ahx_dms_doc';
	public const TAX_CATEGORY      = 'ahx_dms_category';
	public const TAX_TAG           = 'ahx_dms_tag';
	public const TAX_CORRESPONDENT = 'ahx_dms_correspondent';
	public const TAX_FOLDER        = 'ahx_dms_folder';

	/**
	 * Registers post type and taxonomies.
	 */
	public function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Documents', 'ahx-wp-dms' ),
					'singular_name' => __( 'Document', 'ahx-wp-dms' ),
				),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capabilities'        => array(
					'edit_post'           => Capabilities::EDIT,
					'read_post'           => Capabilities::READ,
					'delete_post'         => Capabilities::DELETE,
					'edit_posts'          => Capabilities::EDIT,
					'edit_others_posts'   => Capabilities::EDIT,
					'publish_posts'       => Capabilities::UPLOAD,
					'read_private_posts'  => Capabilities::READ,
					'delete_posts'        => Capabilities::DELETE,
					'delete_others_posts' => Capabilities::DELETE,
					'create_posts'        => Capabilities::UPLOAD,
				),
			)
		);

		register_taxonomy(
			self::TAX_FOLDER,
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Folders', 'ahx-wp-dms' ),
					'singular_name' => __( 'Folder', 'ahx-wp-dms' ),
				),
				'hierarchical' => true,
				'public'       => false,
				'show_ui'      => false,
				'show_in_rest' => false,
				'rewrite'      => false,
				'query_var'    => false,
				'capabilities' => $this->tax_caps(),
			)
		);

		register_taxonomy(
			self::TAX_CATEGORY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Document Categories', 'ahx-wp-dms' ),
					'singular_name' => __( 'Document Category', 'ahx-wp-dms' ),
				),
				'hierarchical'      => true,
				'public'            => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_in_rest'      => false,
				'show_admin_column' => false,
				'rewrite'           => false,
				'capabilities'      => $this->tax_caps( true ),
			)
		);

		register_taxonomy(
			self::TAX_TAG,
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Document Tags', 'ahx-wp-dms' ),
					'singular_name' => __( 'Document Tag', 'ahx-wp-dms' ),
				),
				'hierarchical' => false,
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => false,
				'show_in_rest' => false,
				'rewrite'      => false,
				'capabilities' => $this->tax_caps( true ),
			)
		);

		register_taxonomy(
			self::TAX_CORRESPONDENT,
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Correspondents', 'ahx-wp-dms' ),
					'singular_name' => __( 'Correspondent', 'ahx-wp-dms' ),
				),
				'hierarchical' => false,
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => false,
				'show_in_rest' => false,
				'rewrite'      => false,
				'capabilities' => $this->tax_caps( true ),
			)
		);
	}

	/**
	 * Shared taxonomy capability map.
	 *
	 * @param bool $site_admin_only Whether only site administrators may manage terms.
	 * @return array<string, string>
	 */
	private function tax_caps( bool $site_admin_only = false ): array {
		$management_capability = $site_admin_only ? 'manage_options' : Capabilities::EDIT;
		return array(
			'manage_terms' => $management_capability,
			'edit_terms'   => $management_capability,
			'delete_terms' => 'manage_options',
			'assign_terms' => Capabilities::EDIT,
		);
	}
}
