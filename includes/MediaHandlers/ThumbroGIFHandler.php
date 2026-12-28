<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\GIFHandler;

class ThumbroGIFHandler extends GIFHandler {
	use ThumbroHandlerTrait;

	/**
	 * Keep the file's own palette rather than making a new one.
	 *
	 * @inheritDoc
	 */
	protected function getRotationSaveOptions( File $file ): array {
		return [ 'reuse' => 'true' ];
	}
}
