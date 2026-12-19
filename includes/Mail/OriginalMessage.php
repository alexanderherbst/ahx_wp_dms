<?php
/**
 * Links imported attachments to their archived original message.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

use AHX\DMS\Domain\PostTypes;
use AHX\DMS\Security\DocumentAccessPolicy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OriginalMessage {
	public const META_ARCHIVED = '_ahx_dms_archived_original_mail';
	public const META_ORIGINAL = '_ahx_dms_original_mail_id';

	/**
	 * Links only a complete import, then moves its original to the mail view.
	 *
	 * @param int   $original Original document ID.
	 * @param int[] $attachments Attachment document IDs.
	 */
	public static function link( int $original, array $attachments ): bool {
		foreach ( $attachments as $attachment ) {
			if ( ! add_post_meta( $attachment, self::META_ORIGINAL, $original, true ) ) {
				return false;
			}
		}
		return (bool) add_post_meta( $original, self::META_ARCHIVED, '1', true );
	}

	/**
	 * Returns a readable original ID without disclosing inaccessible documents.
	 */
	public static function readable_original( int $document_id, DocumentAccessPolicy $access ): int {
		$original = (int) get_post_meta( $document_id, self::META_ORIGINAL, true );
		if ( $original < 1 || PostTypes::POST_TYPE !== get_post_type( $original ) ||
			'publish' !== get_post_status( $original ) ||
			'1' !== get_post_meta( $original, self::META_ARCHIVED, true ) ||
			! $access->can_read( $original ) ) {
			return 0;
		}
		return $original;
	}

	/**
	 * Returns the WP_Query filter for normal documents or archived messages.
	 *
	 * @return array<string, string>
	 */
	public static function meta_query( string $view ): array {
		if ( 'emails' === $view ) {
			return array( 'key' => self::META_ARCHIVED, 'value' => '1' );
		}
		return array( 'key' => self::META_ARCHIVED, 'compare' => 'NOT EXISTS' );
	}

	/**
	 * Returns the equivalent search filter for the fixed posts alias.
	 */
	public static function search_sql( string $view ): string {
		global $wpdb;
		if ( 'all' === $view ) {
			return '1=1';
		}
		if ( 'emails' === $view ) {
			return $wpdb->prepare(
				"EXISTS (SELECT 1 FROM {$wpdb->postmeta} ahx_original WHERE ahx_original.post_id = p.ID AND ahx_original.meta_key = %s AND ahx_original.meta_value = %s)",
				self::META_ARCHIVED,
				'1'
			);
		}
		return $wpdb->prepare(
			"NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} ahx_original WHERE ahx_original.post_id = p.ID AND ahx_original.meta_key = %s)",
			self::META_ARCHIVED
		);
	}
}
