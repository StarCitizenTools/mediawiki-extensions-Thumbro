<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\PNGHandler;

class ThumbroPNGHandler extends PNGHandler {
	use ThumbroHandlerTrait;
	use ThumbroExifOrientationTrait;

	/**
	 * PNGHandler puts the fields of the eXIf chunk under 'metadata'.
	 *
	 * libvips, which rotates the pixels, looks for EXIF in other places than core:
	 *  - It ignores an eXIf chunk after the image data, where core still reads it.
	 *  - From 8.19, it also reads "Raw profile type exif" and "Raw profile type APP1" text.
	 *
	 * @inheritDoc
	 */
	protected function thumbroSourceOrientation( array $info ): int {
		return (int)( $info['metadata']['metadata']['Orientation'] ?? 1 );
	}

	/**
	 * A palette image stays one, at its bit depth. libvips reads it as RGB, but finds the same
	 * colours again when it makes the palette, so nothing is lost.
	 *
	 * @inheritDoc
	 */
	protected function getRotationSaveOptions( File $file ): array {
		$metadata = $file->getMetadataArray();
		if ( ( $metadata['colorType'] ?? '' ) !== 'index-coloured' ) {
			return [];
		}
		$bitDepth = (int)( $metadata['bitDepth'] ?? 0 );
		$bitDepth = in_array( $bitDepth, [ 1, 2, 4 ], true ) ? $bitDepth : 8;
		return [ 'palette' => 'true', 'bitdepth' => (string)$bitDepth ];
	}
}
