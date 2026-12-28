<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\MediaHandlers;

use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Image\Rotator;
use MediaWiki\Extension\Thumbro\Options\AlternateFormats;
use MediaWiki\Extension\Thumbro\Options\OutputFormatResolver;
use MediaWiki\Extension\Thumbro\ThumbroThumbnailImage;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\MediaTransformError;
use MediaWiki\Media\TransformParameterError;
use MediaWiki\MediaWikiServices;

/**
 * @require-extends \MediaWiki\Media\TransformationalImageHandler
 */
trait ThumbroHandlerTrait {
	/**
	 * @inheritDoc
	 */
	protected function getScalerType( $dstPath, $checkDstPath = true ) {
		return 'libvips';
	}

	/**
	 * Advertise rotation support so MediaWiki auto-rotates EXIF-oriented images.
	 *
	 * getScalerType() above returns 'libvips', which core's BitmapHandler::canRotate()
	 * does not recognise (it only knows im/imext/gd) and so reports as false. That leaves
	 * autoRotateEnabled() false and getRotation() 0, so ExifBitmapHandler never swaps
	 * width/height for the EXIF Orientation tag: a portrait photo stored with landscape
	 * sensor dimensions then reports its raw (swapped) dimensions and renders at the wrong
	 * aspect ratio. vipsthumbnail auto-rotates from EXIF orientation itself, so rotation is
	 * genuinely supported here — we just have to tell core so.
	 *
	 * @see https://github.com/StarCitizenTools/mediawiki-extensions-Thumbro/issues/86
	 * @return bool
	 */
	public function canRotate() {
		return true;
	}

	/**
	 * Rotate the file for action=imagerotate, which uploads the result as the file's new version.
	 *
	 * canRotate() lets the API offer to rotate these files. Core's BitmapHandler::rotate() only knows
	 * ImageMagick, and fails with "libvips rotation not implemented". JpegHandler::rotate() tries
	 * jpegtran first, but runs it outside Shellbox, turns EXIF-oriented files the wrong way, drops
	 * their EXIF data and leaves the edge blocks it cannot rotate unrotated. Rotator replaces both.
	 *
	 * @see https://github.com/StarCitizenTools/mediawiki-extensions-Thumbro/issues/141
	 * @inheritDoc
	 */
	public function rotate( $file, $params ) {
		// libvips would rotate the frames as one tall image, or keep only the first.
		// @phan-suppress-next-line PhanUndeclaredMethod isAnimatedImage from @require-extends parent
		if ( $this->isAnimatedImage( $file ) ) {
			return new MediaTransformError( 'thumbro-rotate-animated', 0, 0 );
		}
		/** @var Rotator $rotator */
		$rotator = MediaWikiServices::getInstance()->getService( 'Thumbro.Rotator' );
		$error = $rotator->rotate(
			$params['srcPath'],
			$params['dstPath'],
			(int)$params['rotation'],
			$this->getRotationSaveOptions( $file )
		);
		if ( $error === null ) {
			return false;
		}
		wfDebug( "[Extension:Thumbro] Could not rotate {$params['srcPath']}: $error" );
		return new MediaTransformError( 'thumbnail_error', 0, 0, $error );
	}

	/**
	 * libvips save options for a rotated copy of the file. Its defaults suit thumbnails, not a
	 * file that replaces the original.
	 *
	 * @return array<string,string>
	 */
	protected function getRotationSaveOptions( File $file ): array {
		return [];
	}

	/**
	 * The format named in the transform params, for a thumbnail in a format other than the
	 * fallback; null for a plain one.
	 */
	private static function alternateFormat( array $params ): ?OutputFormat {
		return OutputFormat::tryFrom( (string)( $params[AlternateFormats::PARAM] ?? '' ) );
	}

	/**
	 * Name a thumbnail in an alternate format "avif-250px-Foo.jpg.avif". Core checks a thumbnail's
	 * extension against getThumbType() for the params in its name, so the format must be there.
	 *
	 * @inheritDoc
	 */
	public function makeParamString( $params ) {
		// @phan-suppress-next-line PhanTraitParentReference parent provided by @require-extends
		$paramString = parent::makeParamString( $params );
		$format = self::alternateFormat( $params );
		return $paramString && $format ? "{$format->value}-$paramString" : $paramString;
	}

	/**
	 * @inheritDoc
	 */
	public function parseParamString( $str ) {
		[ $prefix, $rest ] = array_pad( explode( '-', $str, 2 ), 2, '' );
		$format = OutputFormat::tryFrom( $prefix );
		// @phan-suppress-next-line PhanTraitParentReference parent provided by @require-extends
		$params = parent::parseParamString( $format ? $rest : $str );
		return $params && $format ? $params + [ AlternateFormats::PARAM => $format->value ] : $params;
	}

	/**
	 * Refuse a format this file is not offered in, since a thumbnail URL can ask for any.
	 *
	 * @inheritDoc
	 */
	public function normaliseParams( $image, &$params ) {
		if ( isset( $params[AlternateFormats::PARAM] ) ) {
			/** @var AlternateFormats $alternates */
			$alternates = MediaWikiServices::getInstance()->getService( 'Thumbro.AlternateFormats' );
			if ( !in_array( self::alternateFormat( $params ), $alternates->forFile( $image ), true ) ) {
				return false;
			}
		}
		// @phan-suppress-next-line PhanTraitParentReference parent provided by @require-extends
		return parent::normaliseParams( $image, $params );
	}

	/**
	 * Core names a bucket ($wgThumbnailBuckets) without the format, so it must be made in the
	 * fallback format too.
	 *
	 * @inheritDoc
	 */
	public function sanitizeParamsForBucketing( $params ) {
		// @phan-suppress-next-line PhanTraitParentReference parent provided by @require-extends
		$params = parent::sanitizeParamsForBucketing( $params );
		unset( $params[AlternateFormats::PARAM] );
		return $params;
	}

	/**
	 * @inheritDoc
	 */
	public function getThumbType( $ext, $mime, $params = null ) {
		/** @var OutputFormatResolver $resolver */
		$resolver = MediaWikiServices::getInstance()->getService( 'Thumbro.OutputFormatResolver' );
		$format = self::alternateFormat( $params ?? [] ) ?? $resolver->fallbackFormat( $mime );
		return [ $format->value, $format->mimeType() ];
	}

	/**
	 * We need to override this method to return a ThumbroThumbnailImage instance.
	 * THe transform later flag can happen before the onBitmapHandlerTransform hook
	 *
	 * @see TransformationalImageHandler::doTransform
	 *
	 * @inheritDoc
	 */
	public function doTransform( $image, $dstPath, $dstUrl, $params, $flags = 0 ) {
		// @phan-suppress-next-line PhanTraitParentReference parent provided by @require-extends
		if ( !( $flags & parent::TRANSFORM_LATER ) ) {
			// @phan-suppress-next-line PhanTraitParentReference parent provided by @require-extends
			return parent::doTransform( $image, $dstPath, $dstUrl, $params, $flags );
		}

		if ( !$this->normaliseParams( $image, $params ) ) {
			return new TransformParameterError( $params );
		}

		// Mirror TransformationalImageHandler::doTransform()'s "return unscaled image" guard.
		// normaliseParams() clamps physicalWidth/Height down to the source size when the
		// requested size is larger (e.g. the responsive 1.5x/2x variants of an image that is
		// smaller than the requested density). In that case core serves the original file
		// rather than a thumbnail. Without this, the TRANSFORM_LATER path emits a thumb URL
		// (e.g. 144px-Foo.webp) that thumb_handler.php rejects with HTTP 400 when
		// $wgGenerateThumbnailOnParse = false. See issue #51.
		if (
			!$image->mustRender() &&
			$params['physicalWidth'] == $image->getWidth() &&
			$params['physicalHeight'] == $image->getHeight() &&
			( $params['quality'] ?? null ) !== 'low'
		) {
			return $this->getClientScalingThumbnailImage( $image, $params );
		}

		wfDebug( __METHOD__ . ": Transforming later per flags." );
		return new ThumbroThumbnailImage( $image, $dstUrl, false, $params );
	}

	/**
	 * We need to override this method to return a ThumbroThumbnailImage instance.
	 * Since this can happen before the onBitmapHandlerTransform hook
	 *
	 * @see TransformationalImageHandler::getClientScalingThumbnailImage
	 * @see https://github.com/StarCitizenTools/mediawiki-extensions-Thumbro/issues/85
	 *
	 * @inheritDoc
	 */
	protected function getClientScalingThumbnailImage( $image, $params ) {
		$url = $image->modifyClientThumbUrl( $image->getUrl(), $params );
		return new ThumbroThumbnailImage( $image, $url, null, $params );
	}
}
