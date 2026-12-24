<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Linker;

use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Options\AlternateFormats;
use MediaWiki\Extension\Thumbro\ThumbroThumbnailImage;
use MediaWiki\FileRepo\File\File;

/**
 * Builds the <source> descriptors that offer a thumbnail in the formats preferred over the
 * fallback ($wgThumbroFormats). The <img> and its own srcset stay in the fallback format.
 *
 * Both parser paths use it: ThumbroThumbnailImage::toHtml() and ParsoidPictureWrapper.
 */
class AlternateSources {

	public function __construct(
		private readonly AlternateFormats $alternateFormats,
	) {
	}

	/**
	 * All sources a thumbnail starts with, before the ThumbroBeforeProduceHtml hook runs: the
	 * preferred formats, then the fallback.
	 *
	 * @param ThumbroThumbnailImage $thumbnail The thumbnail in the fallback format
	 * @param string|null $srcset The img's srcset, if any
	 * @return array[] Source descriptors
	 */
	public function sourcesFor( ThumbroThumbnailImage $thumbnail, ?string $srcset ): array {
		return [
			...$this->forThumbnail( $thumbnail, $srcset ),
			...PictureSource::initialSources( (string)$thumbnail->getUrl(), $srcset ),
		];
	}

	/**
	 * Asks core for the same thumbnails in each format. With a 404 handler that only builds the
	 * URLs; without one, thumbnails that do not exist yet are rendered, as the fallback was.
	 *
	 * @param ThumbroThumbnailImage $thumbnail The thumbnail in the fallback format
	 * @param string|null $fallbackSrcset The srcset being rendered. Hooks can change it, so the
	 *   densities to cover are read from it and not from the thumbnail.
	 * @return array[] Source descriptors, most preferred format first
	 */
	private function forThumbnail( ThumbroThumbnailImage $thumbnail, ?string $fallbackSrcset ): array {
		$file = $thumbnail->getFile();
		$width = (int)$thumbnail->getWidth();
		if ( !$file || $width <= 0 ) {
			return [];
		}

		// Widths ("300w") cannot be matched to a density
		if ( preg_match( '/\s\d+w\s*(?:,|$)/', (string)$fallbackSrcset ) ) {
			return [];
		}

		$fallbackUrls = [ '1' => (string)$thumbnail->getUrl() ] + PictureSource::responsiveUrls( $fallbackSrcset );
		// Largest first: it is the one the source can be too small for, and without a 404 handler
		// the others would be rendered for nothing.
		krsort( $fallbackUrls, SORT_NUMERIC );
		$sources = [];
		foreach ( $this->alternateFormats->forFile( $file ) as $format ) {
			$srcset = $this->srcset( $file, $format, $width, $fallbackUrls );
			if ( $srcset !== null ) {
				$sources[] = [ 'srcset' => $srcset, 'type' => $format->mimeType() ];
			}
		}
		return $sources;
	}

	/**
	 * @param File $file
	 * @param OutputFormat $format
	 * @param int $width Display width
	 * @param array<string,string> $fallbackUrls Density => URL of the fallback thumbnail, largest first
	 * @return string|null Null unless every density the fallback has can be offered: one that is
	 *   missing here would make dense screens show a blurrier image than the fallback.
	 */
	private function srcset( File $file, OutputFormat $format, int $width, array $fallbackUrls ): ?string {
		$candidates = [];
		foreach ( $fallbackUrls as $density => $fallbackUrl ) {
			$thumbnail = $file->transform( [
				'width' => (int)round( $width * (float)$density ),
				AlternateFormats::PARAM => $format->value,
			] );
			$url = $thumbnail && !$thumbnail->isError() ? (string)$thumbnail->getUrl() : '';
			// At or above the source's size core serves the original file, which is not in $format.
			// The query is cut off here and not in fromPath(), which also takes file system paths,
			// where "?" is an ordinary character.
			if ( OutputFormat::fromPath( explode( '?', $url, 2 )[0] ) !== $format ) {
				return null;
			}
			$url = self::withQueryOf( $fallbackUrl, $url );
			$candidates[] = (string)$density === '1' ? $url : "$url {$density}x";
		}
		return implode( ', ', array_reverse( $candidates ) );
	}

	/**
	 * Carry the fallback URL's query over: core versions the URLs it uses on file pages, so that
	 * a new upload shows. With $wgTrackMediaRequestProvenance both URLs already have a query, and
	 * the fallback's values win, as only that thumbnail knows what asked for it (utm_campaign).
	 */
	private static function withQueryOf( string $fallbackUrl, string $url ): string {
		$query = parse_url( $fallbackUrl, PHP_URL_QUERY );
		if ( !is_string( $query ) ) {
			return $url;
		}
		[ $base, $ownQuery ] = explode( '?', $url, 2 ) + [ 1 => '' ];
		$missing = array_diff_key( wfCgiToArray( $ownQuery ), wfCgiToArray( $query ) );
		return wfAppendQuery( "$base?$query", $missing );
	}
}
