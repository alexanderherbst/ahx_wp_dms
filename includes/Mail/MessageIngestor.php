<?php
/**
 * Stores the selected parts of one email.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Mail;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tracks failures independently from successfully created documents.
 */
final class MessageIngestor {
	/**
	 * Imports the parts selected by the capture mode.
	 *
	 * @param string   $raw Raw message.
	 * @param string   $mode Capture mode.
	 * @param callable $ingest Function accepting content, filename and metadata.
	 * @param callable|null $link Optional function linking a complete original and its attachments.
	 * @return array{created:int,failed:int}
	 */
	public function store( string $raw, string $mode, callable $ingest, ?callable $link = null ): array {
		$message = ( new MimeMessageParser() )->parse( $raw );
		$subject = '' !== $message['subject'] ? $message['subject'] : __( 'E-mail without subject', 'ahx-wp-dms' );
		$result  = array(
			'created' => 0,
			'failed'  => 0,
		);
		if ( ! in_array( $mode, array( 'eml', 'attachments', 'both' ), true ) ) {
			++$result['failed'];
			return $result;
		}
		if ( 'eml' !== $mode && array() !== $message['errors'] ) {
			++$result['failed'];
			return $result;
		}
		if ( 'eml' !== $mode ) {
			foreach ( $message['attachments'] as $attachment ) {
				if ( '' === sanitize_file_name( (string) $attachment['filename'] ) || '' === (string) $attachment['content'] ) {
					++$result['failed'];
				}
			}
			if ( $result['failed'] > 0 ) {
				return $result;
			}
		}

		$from = trim( $message['from'] );
		if ( preg_match( '/^"?([^"<]+)"?\s*<([^>]+)>/', $from, $match ) ) {
			$from = '' !== trim( $match[1] ) ? trim( $match[1] ) : trim( $match[2] );
		}
		$date = strtotime( $message['date'] );
		$meta = array(
			'title'          => $subject,
			'correspondents' => '' === $from ? array() : array( sanitize_text_field( $from ) ),
			'doc_date'       => false === $date ? '' : gmdate( 'Y-m-d', $date ),
		);

		$original_id   = 0;
		$attachment_ids = array();
		if ( in_array( $mode, array( 'eml', 'both' ), true ) || ( 'attachments' === $mode && array() === $message['attachments'] ) ) {
			$original_id = $ingest( $raw, sanitize_file_name( $subject . '.eml' ), $meta );
			$this->record( $result, $original_id );
		}
		if ( in_array( $mode, array( 'attachments', 'both' ), true ) ) {
			foreach ( $message['attachments'] as $attachment ) {
				$filename                 = sanitize_file_name( (string) $attachment['filename'] );
				$content                  = (string) $attachment['content'];
				$attachment_meta          = $meta;
				$attachment_meta['title'] = $subject . ' – ' . pathinfo( $filename, PATHINFO_FILENAME );
				$attachment_id = $ingest( $content, $filename, $attachment_meta );
				$this->record( $result, $attachment_id );
				$attachment_ids[] = $attachment_id;
			}
		}
		if ( null !== $link && 'both' === $mode && array() !== $attachment_ids && 0 === $result['failed'] &&
			! $link( $original_id, $attachment_ids ) ) {
			++$result['failed'];
		}
		return $result;
	}

	/**
	 * Records the outcome of one import.
	 *
	 * @param array{created:int,failed:int} $result Counters.
	 * @param int                           $document_id Created document ID, or zero.
	 */
	private function record( array &$result, int $document_id ): void {
		if ( $document_id > 0 ) {
			++$result['created'];
		} else {
			++$result['failed'];
		}
	}
}
