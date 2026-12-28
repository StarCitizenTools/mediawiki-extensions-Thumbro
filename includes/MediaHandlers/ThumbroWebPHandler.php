<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\WebPHandler;
use MediaWiki\MediaWikiServices;

class ThumbroWebPHandler extends WebPHandler {
	use ThumbroHandlerTrait;
	use ThumbroExifOrientationTrait;

	/**
	 * Cap animated-WebP thumbnails at $wgThumbroMaxAnimatedArea (width × height × frames) — the
	 * same effective threshold the libwebp backend uses for GIF — instead of core WebPHandler's
	 * $wgMaxAnimatedGifArea default, so GIF and WebP animate up to the same size.
	 *
	 * Deliberately NOT shared with the PNG handler: libvips cannot decode APNG (its PNG loader
	 * has no page support), so an APNG must keep returning the core "no animated thumbnail"
	 * answer — otherwise the libvips backend would force n=-1 and vipsthumbnail would error.
	 *
	 * @inheritDoc
	 */
	public function canAnimateThumbnail( $file ) {
		$maxArea = (int)MediaWikiServices::getInstance()->getConfigFactory()
			->makeConfig( 'thumbro' )->get( 'ThumbroMaxAnimatedArea' );
		return $this->getImageArea( $file ) <= $maxArea;
	}

	/**
	 * WebPHandler puts the fields of the EXIF chunk under 'media-metadata'.
	 *
	 * @inheritDoc
	 */
	protected function thumbroSourceOrientation( array $info ): int {
		return (int)( $info['metadata']['media-metadata']['Orientation'] ?? 1 );
	}

	/**
	 * @inheritDoc
	 */
	public function canRender( $file ) {
		return true;
	}

	/**
	 * WebP is browser-renderable, so a non-oriented file can be served as-is. An EXIF-oriented one
	 * must be rendered, though: vipsthumbnail bakes the rotation into the thumbnail (correct in
	 * every browser), whereas serving the original would rely on the browser honouring WebP EXIF
	 * orientation, which is inconsistent. getRotation() reads the cached angle, so this stays cheap.
	 *
	 * @inheritDoc
	 */
	public function mustRender( $file ) {
		return $this->getRotation( $file ) != 0;
	}

	/**
	 * A lossless WebP stays lossless. A lossy one is saved at a quality high enough for a file
	 * that replaces the original.
	 *
	 * @inheritDoc
	 */
	protected function getRotationSaveOptions( File $file ): array {
		if ( ( $file->getMetadataArray()['compression'] ?? '' ) === 'lossy' ) {
			return [ 'Q' => '95', 'smart_subsample' => 'true' ];
		}
		return [ 'lossless' => 'true' ];
	}
}
