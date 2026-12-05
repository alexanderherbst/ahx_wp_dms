<?php
/**
 * Roles and capabilities for the DMS.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installs plugin roles and grants capabilities.
 */
final class Capabilities {

	public const READ            = 'ahx_dms_read';
	public const UPLOAD          = 'ahx_dms_upload';
	public const EDIT            = 'ahx_dms_edit';
	public const DELETE          = 'ahx_dms_delete';
	public const MANAGE_SETTINGS = 'ahx_dms_manage_settings';
	public const MANAGE_FIELDS   = 'ahx_dms_manage_fields';
	public const VIEW_AUDIT      = 'ahx_dms_view_audit';

	public const ROLE_MANAGER = 'ahx_dms_manager';
	public const ROLE_USER    = 'ahx_dms_user';

	/**
	 * Returns every capability the plugin defines.
	 *
	 * @return string[]
	 */
	public static function all_caps(): array {
		return array(
			self::READ,
			self::UPLOAD,
			self::EDIT,
			self::DELETE,
			self::MANAGE_SETTINGS,
			self::MANAGE_FIELDS,
			self::VIEW_AUDIT,
		);
	}

	/**
	 * Creates roles and grants caps to administrators.
	 */
	public static function install(): void {
		add_role(
			self::ROLE_MANAGER,
			__( 'DMS Manager', 'ahx-wp-dms' ),
			array_merge( array( 'read' => true ), array_fill_keys( self::all_caps(), true ) )
		);
		add_role(
			self::ROLE_USER,
			__( 'DMS User', 'ahx-wp-dms' ),
			array(
				'read'       => true,
				self::READ   => true,
				self::UPLOAD => true,
				self::EDIT   => true,
			)
		);

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all_caps() as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/**
	 * Removes plugin roles and caps (uninstall cleanup).
	 */
	public static function uninstall(): void {
		remove_role( self::ROLE_MANAGER );
		remove_role( self::ROLE_USER );
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::all_caps() as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
	}
}
