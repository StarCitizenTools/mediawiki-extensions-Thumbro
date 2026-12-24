<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

use MediaWiki\Extension\Thumbro\Image\OrientationDetector;
use MediaWiki\Media\PNGHandler;
use MediaWiki\MediaWikiServices;

class ThumbroPNGHandler extends PNGHandler {
	use ThumbroHandlerTrait;
	use ThumbroExifOrientationTrait;

	/**
	 * Core only reads the PNG eXIf chunk with PHP's exif extension and $wgShowEXIF, so the
	 * orientation may not be in metadata. Probe libvips instead: it needs neither, and as the
	 * engine that will auto-rotate, its answer matches the rendered output.
	 * Runs only at upload/refreshImageMetadata (cached in img_metadata), never on the render path.
	 *
	 * @inheritDoc
	 */
	protected function thumbroSourceOrientation( array $info, string $filename ): int {
		/** @var OrientationDetector $detector */
		$detector = MediaWikiServices::getInstance()->getService( 'Thumbro.OrientationDetector' );
		return $detector->getOrientation( $filename );
	}
}
