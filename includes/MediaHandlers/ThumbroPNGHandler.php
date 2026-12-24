<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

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
}
