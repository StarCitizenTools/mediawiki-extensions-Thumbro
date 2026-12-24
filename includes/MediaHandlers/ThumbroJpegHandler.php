<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

use MediaWiki\Media\JpegHandler;

class ThumbroJpegHandler extends JpegHandler {
	use ThumbroHandlerTrait;
}
