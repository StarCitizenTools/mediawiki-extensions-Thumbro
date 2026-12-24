<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Linker;

/**
 * Builds the <source> children of the <picture> element Thumbro wraps around a thumbnail.
 *
 * Two code paths emit the <picture>, because each parser exposes the thumbnail differently:
 * ThumbroThumbnailImage::toHtml() renders it for the legacy parser, and ParsoidPictureWrapper
 * adds it to Parsoid read views, where toHtml() never runs. Both build their <source> elements
 * from here, so the markup cannot drift between parsers.
 *
 * @see \MediaWiki\Extension\Thumbro\ThumbroThumbnailImage::toHtml()
 * @see \MediaWiki\Extension\Thumbro\Parsoid\ParsoidPictureWrapper
 */
class PictureSource {

	/**
	 * The source for the thumbnail's own format, which follows any {@see AlternateSources}: one
	 * <source> carrying the img's srcset, with the img's own URL as its 1x candidate.
	 *
	 * @param string $url The img's src
	 * @param string|null $srcset The img's srcset (the higher-density candidates), if any
	 * @return array[] A list of source descriptors, as passed to ThumbroBeforeProduceHtml
	 */
	public static function initialSources( string $url, ?string $srcset ): array {
		if ( $srcset === null ) {
			return [];
		}
		return [ [ 'srcset' => $url . ', ' . $srcset ] ];
	}

	/**
	 * The attributes of the <source> element for one source descriptor.
	 *
	 * @param array $source A descriptor: srcset, and optionally type, sizes, media, width, height
	 * @param mixed $imgWidth The img's width attribute, if any
	 * @param mixed $imgHeight The img's height attribute, if any
	 * @return array<string,mixed>|null The attributes, or null when the descriptor has no srcset
	 *   (a <source> inside <picture> must always have one)
	 */
	public static function attributes( array $source, $imgWidth, $imgHeight ): ?array {
		if ( empty( $source['srcset'] ) ) {
			return null;
		}

		$attribs = [
			'srcset' => $source['srcset'],
		];

		if ( !empty( $source['type'] ) ) {
			$attribs['type'] = $source['type'];
		}
		if ( !empty( $source['sizes'] ) ) {
			$attribs['sizes'] = $source['sizes'];
		}
		if ( !empty( $source['media'] ) ) {
			$attribs['media'] = $source['media'];
		}
		if ( !empty( $source['width'] ) && $imgWidth && $source['width'] !== $imgWidth ) {
			$attribs['width'] = $source['width'];
		}
		if ( !empty( $source['height'] ) && $imgHeight && $source['height'] !== $imgHeight ) {
			$attribs['height'] = $source['height'];
		}

		return $attribs;
	}

	/**
	 * The density => URL map a srcset describes, in the form of
	 * MediaTransformOutput::$responsiveUrls. A thumbnail URL may contain commas (they are legal
	 * in file names), so candidates are split on the comma after a density descriptor.
	 *
	 * @param string|null $srcset
	 * @return array<string,string>
	 */
	public static function responsiveUrls( ?string $srcset ): array {
		$urls = [];
		if ( $srcset !== null && preg_match_all(
			'/(\S+)\s+(\d+(?:\.\d+)?)x\s*(?:,|$)/', $srcset, $matches, PREG_SET_ORDER
		) ) {
			foreach ( $matches as [ , $url, $density ] ) {
				$urls[$density] = $url;
			}
		}
		return $urls;
	}
}
