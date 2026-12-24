<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro;

use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroGIFHandler;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroJpegHandler;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroPNGHandler;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroWebPHandler;

class MediaHandlers {
	public const array HANDLERS = [
		'image/gif' => ThumbroGIFHandler::class,
		'image/jpeg' => ThumbroJpegHandler::class,
		'image/png' => ThumbroPNGHandler::class,
		'image/webp' => ThumbroWebPHandler::class
	];

	/**
	 * Whether $handler is one of Thumbro's media handlers. Only those produce a
	 * ThumbroThumbnailImage, so under the legacy parser only their thumbnails get the <picture>
	 * wrapper and the crawler anchor; the Parsoid code paths use this to match that.
	 *
	 * @param mixed $handler A MediaHandler, or false/null when the file has none
	 * @return bool
	 */
	public static function isThumbroHandler( $handler ): bool {
		foreach ( self::HANDLERS as $class ) {
			if ( $handler instanceof $class ) {
				return true;
			}
		}
		return false;
	}
}
