<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

/**
 * EXIF-orientation handling for the BitmapHandler-based handlers (WebP, PNG).
 *
 * Unlike JpegHandler/ExifBitmapHandler, core's WebPHandler and PNGHandler never translate an
 * EXIF Orientation tag into a width/height swap — they only stash it under a nested metadata key.
 * vipsthumbnail, however, auto-rotates every format from EXIF by default, so without this an
 * oriented WebP/PNG is resized against its raw (unswapped) dimensions and served at the wrong
 * aspect ratio: the issue #86 class of bug, but for formats canRotate() cannot reach (they have no
 * ExifBitmapHandler to consume a non-zero rotation).
 *
 * We swap the reported dimensions for the 90°/270° cases and cache the applied angle so
 * getRotation() stays cheap (mustRender() calls it during parsing). Both the swap and
 * getRotation() are gated on autoRotateEnabled(), mirroring ExifBitmapHandler.
 *
 * Known limitations: the reported dimensions come from core's reading of the EXIF data, the pixels
 * from libvips's own. They do not match when the two differ:
 *  - Core reads no EXIF with $wgShowEXIF = false. It is on by default.
 *  - PHP's exif extension gives up on some malformed EXIF that libvips still reads.
 *  - The two look for it in different places. See ThumbroPNGHandler.
 *
 * vipsthumbnail also auto-rotates unconditionally (it is a libvips setting, not a
 * MediaWiki one), so setting $wgEnableAutoRotation = false does not stop the pixels being rotated
 * — it only stops the dimension swap here, reintroducing the mismatch. This matches how the JPEG
 * path behaves under Thumbro and is not something this seam can fix without passing vips a
 * no-rotate flag; the default ($wgEnableAutoRotation = null) is unaffected.
 *
 * @require-extends \MediaWiki\Media\BitmapHandler
 */
trait ThumbroExifOrientationTrait {

	/** Metadata key caching the rotation (degrees) of the EXIF orientation, read back by getRotation(). */
	private const string ROTATION_META_KEY = '_thumbro_exif_rotation';

	/**
	 * @inheritDoc
	 */
	public function getSizeAndMetadata( $state, $filename ) {
		// @phan-suppress-next-line PhanTraitParentReference parent provided by @require-extends
		$info = parent::getSizeAndMetadata( $state, $filename );

		// Broken-file results carry no dimensions — nothing to rotate.
		if ( !is_array( $info ) || !isset( $info['width'] ) || !isset( $info['height'] ) ) {
			return $info;
		}
		// Only swap when autorotation is on, mirroring ExifBitmapHandler::applyExifRotation.
		// @phan-suppress-next-line PhanUndeclaredMethod autoRotateEnabled from @require-extends parent
		if ( !$this->autoRotateEnabled() ) {
			return $info;
		}

		$rotation = $this->thumbroExifRotation( $info );
		if ( $rotation === 0 ) {
			return $info;
		}
		$info['metadata'][self::ROTATION_META_KEY] = $rotation;
		if ( $rotation === 90 || $rotation === 270 ) {
			[ $info['width'], $info['height'] ] = [ $info['height'], $info['width'] ];
		}
		return $info;
	}

	/**
	 * @inheritDoc
	 */
	public function getRotation( $file ) {
		// @phan-suppress-next-line PhanUndeclaredMethod autoRotateEnabled from @require-extends parent
		if ( !$this->autoRotateEnabled() ) {
			return 0;
		}
		return (int)( $file->getMetadataArray()[self::ROTATION_META_KEY] ?? 0 );
	}

	/**
	 * The rotation (degrees) for the source's EXIF orientation. The same mapping as
	 * ExifBitmapHandler::getRotationForExifFromOrientation().
	 *
	 * Orientations 5 and 7 are mirrored as well as rotated. The angle leaves the mirroring out,
	 * but they swap width and height like 6 and 8 do.
	 */
	private function thumbroExifRotation( array $info ): int {
		return match ( $this->thumbroSourceOrientation( $info ) ) {
			7, 8 => 90,
			3 => 180,
			5, 6 => 270,
			default => 0,
		};
	}

	/**
	 * The source's EXIF orientation, from the metadata core just read. Each core handler nests it
	 * under a different key.
	 *
	 * @param array $info The size+metadata array returned by parent::getSizeAndMetadata().
	 * @return int EXIF orientation, 1 (upright) if the file has none. Not checked to be 1-8.
	 */
	abstract protected function thumbroSourceOrientation( array $info ): int;
}
