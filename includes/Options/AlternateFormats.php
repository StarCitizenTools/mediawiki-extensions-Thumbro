<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Options;

use MediaWiki\Extension\Thumbro\Backend\Encoder\Encoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\FileTraits;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\MediaHandlers;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\TransformationalImageHandler;

/**
 * Decides which formats besides the fallback a given file's thumbnails are offered in.
 *
 * A browser picks a <source> by its type and does not try the next one when it fails to load, so
 * a format is only listed when this wiki can make it for this very file.
 */
class AlternateFormats {

	/** Transform parameter naming the format of a thumbnail that is not in the fallback format. */
	public const string PARAM = 'thumbroFormat';

	/**
	 * @param OutputFormatResolver $formatResolver
	 * @param TransformOptionsResolver $optionsResolver
	 * @param array<string,Encoder> $encoders Encoder name => encoder.
	 * @param int $maxAnimatedArea $wgThumbroMaxAnimatedArea
	 */
	public function __construct(
		private readonly OutputFormatResolver $formatResolver,
		private readonly TransformOptionsResolver $optionsResolver,
		private readonly array $encoders,
		private readonly int $maxAnimatedArea,
	) {
	}

	/** @return OutputFormat[] Most preferred first, without the fallback; often empty */
	public function forFile( File $file ): array {
		$formats = array_slice( $this->formatResolver->formatsFor( (string)$file->getMimeType() ), 0, -1 );
		// Another repo's thumbnails may be made by another wiki, which need not know the format.
		if ( $formats === [] || !$file->isLocal() ) {
			return [];
		}
		$handler = $file->getHandler();
		if ( !$handler instanceof TransformationalImageHandler || !MediaHandlers::isThumbroHandler( $handler ) ) {
			return [];
		}
		$options = $this->optionsResolver->resolve( $handler, $file );
		if ( $options === null ) {
			return [];
		}

		// Transparency would need a probe of the source file, so it is left unknown here.
		$traits = new FileTraits(
			$handler->isAnimatedImage( $file ),
			false,
			$handler->getImageArea( $file ) <= $this->maxAnimatedArea
		);
		return array_values( array_filter(
			$formats,
			fn ( OutputFormat $format ): bool => $this->canEncode( $format, $options->encodeList(), $traits )
		) );
	}

	private function canEncode( OutputFormat $format, array $encodeList, FileTraits $traits ): bool {
		foreach ( $encodeList as $entry ) {
			$encoder = $this->encoders[$entry['encoder']] ?? null;
			$when = $entry['when'] ?? [];
			if (
				$encoder?->outputFormat() === $format &&
				!isset( $when['alpha'] ) &&
				$traits->satisfies( $when ) &&
				// Never trade an animated fallback for a still image.
				( $encoder->supportsAnimation() || !( $traits->animated && $traits->underThreshold ) ) &&
				$encoder->isAvailable()
			) {
				return true;
			}
		}
		return false;
	}
}
