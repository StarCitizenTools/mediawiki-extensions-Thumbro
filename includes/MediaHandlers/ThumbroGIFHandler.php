<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

use MediaWiki\Media\GIFHandler;

class ThumbroGIFHandler extends GIFHandler {
	use ThumbroHandlerTrait;
}
