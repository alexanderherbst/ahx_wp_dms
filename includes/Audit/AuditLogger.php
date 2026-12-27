<?php
/**
 * Audit logging facade.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Audit;

use AHX\DMS\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes audit trail entries for every relevant DMS action.
 */
final class AuditLogger {

	public const ACTION_CREATED         = 'created';
	public const ACTION_UPDATED         = 'updated';
	public const ACTION_VERSION_ADDED   = 'version_added';
	public const ACTION_DOWNLOADED      = 'downloaded';
	public const ACTION_TRASHED         = 'trashed';
	public const ACTION_RESTORED        = 'restored';
	public const ACTION_DELETED         = 'deleted';
	public const ACTION_INDEXED         = 'indexed';
	public const ACTION_INDEX_RETRY     = 'index_retry';
	public const ACTION_IMPORTED        = 'imported';
	public const ACTION_MAIL_FETCHED    = 'mail_fetched';
	public const ACTION_MAIL_RELEASED   = 'mail_released';
	public const ACTION_SETTINGS_SAVED  = 'settings_saved';
	public const ACTION_FOLDER_CREATED  = 'folder_created';
	public const ACTION_FOLDER_RENAMED  = 'folder_renamed';
	public const ACTION_FOLDER_DELETED  = 'folder_deleted';
	public const ACTION_FOLDER_LINKED   = 'folder_linked';
	public const ACTION_FOLDER_UNLINKED = 'folder_unlinked';
	public const ACTION_FILING_EXCEPTION_RELEASED = 'filing_exception_released';

	/**
	 * Audit repository.
	 *
	 * @var AuditRepository
	 */
	private AuditRepository $repository;

	/**
	 * Plugin options.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Constructor.
	 *
	 * @param AuditRepository $repository Audit repository.
	 * @param Options         $options    Plugin options.
	 */
	public function __construct( AuditRepository $repository, Options $options ) {
		$this->repository = $repository;
		$this->options    = $options;
	}

	/**
	 * Writes an audit entry.
	 *
	 * @param string               $action      One of the ACTION_* constants.
	 * @param int                  $document_id Related document id (0 for global actions).
	 * @param int                  $version_id  Related version id (0 when not applicable).
	 * @param array<string, mixed> $details     Additional context (stored as JSON).
	 * @return bool Whether the entry was saved.
	 */
	public function log( string $action, int $document_id = 0, int $version_id = 0, array $details = array() ): bool {
		if ( $this->options->get( 'store_ip_in_audit' ) && ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) );
			if ( false !== filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				$details['ip'] = $ip;
			}
		}

		return $this->repository->insert(
			array(
				'document_id' => $document_id,
				'version_id'  => $version_id,
				'user_id'     => get_current_user_id(),
				'action'      => sanitize_key( $action ),
				'details'     => array() === $details ? null : wp_json_encode( $details ),
				'created_at'  => current_time( 'mysql', true ),
			)
		);
	}
}
