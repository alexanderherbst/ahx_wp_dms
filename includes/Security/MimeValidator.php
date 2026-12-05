<?php
/**
 * File type validation (extension and real MIME type).
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Security;

use AHX\DMS\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates uploaded files against the configured type groups.
 */
final class MimeValidator {

	/**
	 * Plugin options.
	 *
	 * @var Options
	 */
	private Options $options;

	/**
	 * Constructor.
	 *
	 * @param Options $options Plugin options.
	 */
	public function __construct( Options $options ) {
		$this->options = $options;
	}

	/**
	 * Returns the built-in type groups: group => [ extension => accepted MIME types ].
	 *
	 * @return array<string, array<string, string[]>>
	 */
	public static function type_groups(): array {
		return array(
			'pdf'     => array(
				'pdf' => array( 'application/pdf' ),
			),
			'image'   => array(
				'jpg'  => array( 'image/jpeg' ),
				'jpeg' => array( 'image/jpeg' ),
				'png'  => array( 'image/png' ),
				'tif'  => array( 'image/tiff' ),
				'tiff' => array( 'image/tiff' ),
				'webp' => array( 'image/webp' ),
			),
			'office'  => array(
				'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip' ),
				'xlsx' => array( 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip' ),
				'odt'  => array( 'application/vnd.oasis.opendocument.text', 'application/zip' ),
				'ods'  => array( 'application/vnd.oasis.opendocument.spreadsheet', 'application/zip' ),
			),
			'text'    => array(
				'txt' => array( 'text/plain' ),
				'csv' => array( 'text/csv', 'text/plain', 'application/csv' ),
				'md'  => array( 'text/markdown', 'text/plain' ),
			),
			'email'   => array(
				'eml' => array( 'message/rfc822', 'text/plain' ),
				'msg' => array( 'application/vnd.ms-outlook', 'application/CDFV2', 'application/octet-stream' ),
			),
			'archive' => array(
				'zip' => array( 'application/zip' ),
			),
		);
	}

	/**
	 * Returns the extension => MIME map for all enabled type groups.
	 *
	 * Third parties can extend the map via the `ahx_dms_allowed_file_types`
	 * filter, e.g. to allow additional formats.
	 *
	 * @return array<string, string[]>
	 */
	public function allowed(): array {
		$enabled = (array) $this->options->get( 'allowed_types', array() );
		$map     = array();
		foreach ( self::type_groups() as $group => $types ) {
			if ( in_array( $group, $enabled, true ) ) {
				$map = array_merge( $map, $types );
			}
		}

		/**
		 * Filters the allowed file types.
		 *
		 * @param array<string, string[]> $map Extension => accepted MIME types.
		 */
		$map = (array) apply_filters( 'ahx_dms_allowed_file_types', $map );

		$clean = array();
		foreach ( $map as $ext => $mimes ) {
			$ext = strtolower( preg_replace( '/[^a-z0-9]/', '', (string) $ext ) );
			if ( '' !== $ext && is_array( $mimes ) && array() !== $mimes ) {
				$clean[ $ext ] = array_values( array_map( 'strval', $mimes ) );
			}
		}
		return $clean;
	}

	/**
	 * Validates a file on disk against the allowed types.
	 *
	 * @param string $absolute_path Absolute path of the file to inspect.
	 * @param string $original_name Original client file name (for the extension).
	 * @return array{extension: string, mime: string}|\WP_Error
	 */
	public function validate( string $absolute_path, string $original_name ) {
		$extension = strtolower( (string) pathinfo( $original_name, PATHINFO_EXTENSION ) );
		$allowed   = $this->allowed();

		if ( '' === $extension || ! isset( $allowed[ $extension ] ) ) {
			return new \WP_Error(
				'ahx_dms_type_not_allowed',
				sprintf(
					/* translators: %s: file extension */
					__( 'The file type "%s" is not allowed.', 'ahx-wp-dms' ),
					$extension
				)
			);
		}

		if ( ! is_readable( $absolute_path ) ) {
			return new \WP_Error( 'ahx_dms_file_unreadable', __( 'The uploaded file could not be read.', 'ahx-wp-dms' ) );
		}

		$real_mime = '';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( false !== $finfo ) {
				$detected = finfo_file( $finfo, $absolute_path );
				finfo_close( $finfo );
				if ( false !== $detected ) {
					$real_mime = (string) $detected;
				}
			}
		}

		if ( '' !== $real_mime && ! $this->mime_matches( $real_mime, $allowed[ $extension ] ) ) {
			return new \WP_Error(
				'ahx_dms_mime_mismatch',
				sprintf(
					/* translators: 1: detected MIME type, 2: file extension */
					__( 'The file content (%1$s) does not match the file extension "%2$s".', 'ahx-wp-dms' ),
					$real_mime,
					$extension
				)
			);
		}

		$mime = '' !== $real_mime ? $real_mime : $allowed[ $extension ][0];

		return array(
			'extension' => $extension,
			'mime'      => $mime,
		);
	}

	/**
	 * Checks whether a detected MIME type is acceptable.
	 *
	 * @param string   $detected Detected MIME type.
	 * @param string[] $accepted Accepted MIME types.
	 */
	private function mime_matches( string $detected, array $accepted ): bool {
		$detected = strtolower( $detected );
		foreach ( $accepted as $candidate ) {
			if ( strtolower( $candidate ) === $detected ) {
				return true;
			}
		}
		// Text formats are often detected with charset variants or as octet-stream by older libmagic.
		if ( in_array( $detected, array( 'application/octet-stream', 'inode/x-empty' ), true ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Returns the configured upload limit in bytes (also capped by PHP/WP limits).
	 */
	public function max_upload_bytes(): int {
		$configured = (int) $this->options->get( 'max_upload_mb', 50 ) * MB_IN_BYTES;
		$server_max = wp_max_upload_size();
		return $server_max > 0 ? min( $configured, $server_max ) : $configured;
	}
}
