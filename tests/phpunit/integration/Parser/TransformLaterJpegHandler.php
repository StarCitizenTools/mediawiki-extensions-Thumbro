<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Parser;

use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroJpegHandler;

/**
 * Thumbro's JPEG handler, always deferring the transform as it does when thumbnails are
 * rendered by the 404 handler. That returns a ThumbroThumbnailImage without running vips,
 * which the parser test runner needs: its file repo always transforms during the parse.
 */
class TransformLaterJpegHandler extends ThumbroJpegHandler {

	/**
	 * @inheritDoc
	 */
	public function doTransform( $image, $dstPath, $dstUrl, $params, $flags = 0 ) {
		return parent::doTransform( $image, $dstPath, $dstUrl, $params, $flags | self::TRANSFORM_LATER );
	}
}
