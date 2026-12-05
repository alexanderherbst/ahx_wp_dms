<?php
/**
 * Registry of available text extractors.
 *
 * @package AHX\DMS
 */

namespace AHX\DMS\Indexing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds and resolves text extractors. Extensible via the
 * `ahx_dms_text_extractors` filter.
 */
final class ExtractorRegistry {

	/**
	 * Registered extractors.
	 *
	 * @var TextExtractorInterface[]|null
	 */
	private ?array $extractors = null;

	/**
	 * Returns all extractors.
	 *
	 * @return TextExtractorInterface[]
	 */
	public function all(): array {
		if ( null === $this->extractors ) {
			$defaults = array(
				new PlainTextExtractor(),
				new OfficeExtractor(),
				new EmlExtractor(),
				new PdfExtractor(),
			);

			/**
			 * Filters the list of text extractors.
			 *
			 * @param TextExtractorInterface[] $defaults Default extractors.
			 */
			$filtered = (array) apply_filters( 'ahx_dms_text_extractors', $defaults );

			$this->extractors = array_values(
				array_filter(
					$filtered,
					static fn( $extractor ): bool => $extractor instanceof TextExtractorInterface
				)
			);
		}
		return $this->extractors;
	}

	/**
	 * Finds the first extractor supporting the given file type.
	 *
	 * @param string $mime      MIME type.
	 * @param string $extension Lowercase extension.
	 */
	public function find( string $mime, string $extension ): ?TextExtractorInterface {
		foreach ( $this->all() as $extractor ) {
			if ( $extractor->supports( $mime, $extension ) ) {
				return $extractor;
			}
		}
		return null;
	}
}
