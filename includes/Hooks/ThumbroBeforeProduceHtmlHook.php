<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Hooks;

use MediaWiki\Extension\Thumbro\ThumbroThumbnailImage;

/**
 * This is a hook handler interface, see docs/Hooks.md in core.
 * Use the hook name "ThumbroBeforeProduceHtml" to register handlers implementing this interface.
 *
 * @stable to implement
 * @ingroup Hooks
 */
interface ThumbroBeforeProduceHtmlHook {
	/**
	 * Called before Thumbro renders the <picture> wrapper of a thumbnail, to add or change its
	 * <source> elements.
	 *
	 * Runs for both parsers. Under the legacy parser $thumbnail is the thumbnail being rendered
	 * by ThumbroThumbnailImage::toHtml(). In Parsoid read views, where Parsoid renders the
	 * media itself, it is rebuilt from the rendered <img>: the file, the URL, the display width
	 * and height, and the srcset densities in $responsiveUrls. Like a thumbnail deferred to the
	 * 404 handler under the legacy parser, it has no storage path.
	 *
	 * @param ThumbroThumbnailImage $thumbnail
	 * @param array &$sources List of sources, each an array with a 'srcset' key and optionally
	 *   'type', 'sizes', 'media', 'width' and 'height'. Starts with one source per
	 *   format preferred over the img's ($wgThumbroFormats), each with its 'type', followed by one
	 *   holding the img's srcset, if it has one.
	 * @return bool|void True or no return value to continue or false to abort
	 */
	public function onThumbroBeforeProduceHtml( ThumbroThumbnailImage $thumbnail, array &$sources );
}
