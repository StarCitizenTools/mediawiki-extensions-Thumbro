<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\JpegHandler;

class ThumbroJpegHandler extends JpegHandler {
	use ThumbroHandlerTrait;

	/**
	 * Only used where jpegtran cannot rotate the file losslessly. ImageMagick, which core rotates
	 * with, keeps the quality it estimates for the source; libvips cannot tell, so it uses one
	 * high enough for a file that replaces the original.
	 *
	 * @inheritDoc
	 */
	protected function getRotationSaveOptions( File $file ): array {
		return [ 'Q' => '95', 'optimize_coding' => 'true' ];
	}
}
