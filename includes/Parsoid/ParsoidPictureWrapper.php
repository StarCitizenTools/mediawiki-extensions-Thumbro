<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Parsoid;

use File;
use MediaWiki\Extension\Thumbro\Hooks\HookRunner as ThumbroHookRunner;
use MediaWiki\Extension\Thumbro\Linker\PictureSource;
use MediaWiki\Extension\Thumbro\MediaHandlers;
use MediaWiki\Extension\Thumbro\ThumbroThumbnailImage;
use MediaWiki\HookContainer\HookContainer;
use RepoGroup;
use Wikimedia\Parsoid\DOM\Document;
use Wikimedia\Parsoid\DOM\Element;
use Wikimedia\Parsoid\Utils\ContentUtils;
use Wikimedia\Parsoid\Utils\DOMCompat;
use Wikimedia\Parsoid\Utils\DOMUtils;

/**
 * Adds Thumbro's <picture> wrapper to media in Parsoid read views.
 *
 * Under the legacy parser every thumbnail of a Thumbro-handled file is rendered by
 * ThumbroThumbnailImage::toHtml(), which wraps the <img> in a <picture>, moves its srcset to a
 * <source>, and lets ThumbroBeforeProduceHtml handlers add further sources. Parsoid builds the
 * media DOM itself and never calls toHtml(), so its output has a bare <img> instead. This puts
 * the same structure back, built from the same PictureSource helper.
 *
 * It runs on read-view HTML from ParserOutputPostCacheTransform, not as a Parsoid DOM processor,
 * on purpose. A DOM processor writes to the canonical Parsoid HTML that the parser cache stores
 * and that editors load: VisualEditor takes the media element's parent as its link wrapper, so a
 * <picture> there would make it read the image as unlinked. The output pipeline only shapes
 * what readers get, so the canonical HTML keeps the structure the Parsoid media spec defines.
 */
class ParsoidPictureWrapper {

	public function __construct(
		private readonly RepoGroup $repoGroup,
		private readonly HookContainer $hookContainer,
	) {
	}

	/**
	 * @param string $html Body HTML of a Parsoid rendering
	 * @return string|null The HTML with Thumbro-handled media wrapped, or null if nothing
	 *   changed (callers then keep their HTML byte for byte)
	 */
	public function wrap( string $html ): ?string {
		// Skip the parse for the common case of a page without media.
		if ( !str_contains( $html, 'mw-file-element' ) ) {
			return null;
		}

		// Parse in body context: a leading <style>, <link> or <meta> would otherwise be hoisted
		// into <head> and lost when the body is serialized back.
		$doc = DOMUtils::parseHTML( '<body>' . $html . '</body>' );
		$body = DOMCompat::getBody( $doc );

		$targets = [];
		foreach ( DOMCompat::querySelectorAll( $body, 'img.mw-file-element[resource]' ) as $img ) {
			// Already wrapped: legacy HTML embedded in Parsoid output, such as a tag extension
			// that renders its content with the legacy parser, comes from toHtml().
			$parent = $img->parentNode;
			if ( !$parent instanceof Element || strtolower( $parent->nodeName ) === 'picture' ) {
				continue;
			}
			$title = MediaResource::fileTitle( DOMCompat::getAttribute( $img, 'resource' ) ?? '' );
			if ( $title ) {
				$targets[] = [ $img, $title->getDBkey() ];
			}
		}
		if ( !$targets ) {
			return null;
		}

		$files = $this->findFiles( array_unique( array_column( $targets, 1 ) ) );
		$changed = false;
		foreach ( $targets as [ $img, $name ] ) {
			$file = $files[$name] ?? null;
			// Only Thumbro's handlers render through toHtml(), so only their thumbnails get a
			// <picture> under the legacy parser; leave every other file (SVG, PDF...) as it is.
			if ( !$file instanceof File || !MediaHandlers::isThumbroHandler( $file->getHandler() ) ) {
				continue;
			}
			if ( $this->wrapImg( $img, $file ) ) {
				$changed = true;
			}
		}

		return $changed ? ContentUtils::toXML( $body, [ 'innerXML' => true ] ) : null;
	}

	/**
	 * @param string[] $names File DB keys
	 * @return array<string,File> Map of DB key => file, for the files that exist
	 */
	private function findFiles( array $names ): array {
		// A single lookup goes through findFile() to use its WAN cache, as core's Parsoid
		// DataAccess::getFileInfo() does.
		if ( count( $names ) === 1 ) {
			$name = reset( $names );
			$file = $this->repoGroup->findFile( $name );
			return $file ? [ $name => $file ] : [];
		}
		return $this->repoGroup->findFiles( array_values( $names ) );
	}

	/**
	 * Wrap one <img> the way ThumbroThumbnailImage::toHtml() does: <picture>, then the sources,
	 * then the <img> with its srcset moved onto the first <source>.
	 *
	 * @param Element $img
	 * @param File $file
	 * @return bool Whether the img was wrapped
	 */
	private function wrapImg( Element $img, File $file ): bool {
		$doc = $img->ownerDocument;
		$parent = $img->parentNode;
		// Parsoid's DOM\Document is a class_alias, so this is a no-op at runtime; the check
		// narrows the type for static analysis, which resolves the alias differently across the
		// supported MediaWiki versions.
		if ( !$doc instanceof Document || !$parent instanceof Element ) {
			return false;
		}

		$src = DOMCompat::getAttribute( $img, 'src' ) ?? '';
		$srcset = DOMCompat::getAttribute( $img, 'srcset' );
		$width = self::intAttribute( $img, 'width' );
		$height = self::intAttribute( $img, 'height' );

		// ThumbroBeforeProduceHtml takes the thumbnail being rendered. Parsoid has already
		// rendered it, so rebuild an equivalent from the <img> rather than transforming the file
		// again, which would cost a file-storage round trip per image on every view. Like a
		// thumbnail deferred to the 404 handler under the legacy parser, it has no storage path.
		$thumbnail = new ThumbroThumbnailImage( $file, $src, false, [
			'width' => $width ?? 0,
			'height' => $height ?? 0,
		] );
		$thumbnail->responsiveUrls = self::responsiveUrls( $srcset );

		$sources = PictureSource::initialSources( $src, $srcset );
		( new ThumbroHookRunner( $this->hookContainer ) )->onThumbroBeforeProduceHtml( $thumbnail, $sources );

		$picture = $doc->createElement( 'picture' );
		if ( !$picture instanceof Element ) {
			return false;
		}
		foreach ( $sources as $source ) {
			$attribs = PictureSource::attributes( $source, $width, $height );
			if ( $attribs === null ) {
				continue;
			}
			$sourceElement = $doc->createElement( 'source' );
			if ( !$sourceElement instanceof Element ) {
				continue;
			}
			foreach ( $attribs as $name => $value ) {
				$sourceElement->setAttribute( $name, (string)$value );
			}
			$picture->appendChild( $sourceElement );
		}

		// The srcset now lives on the <source>; toHtml() never leaves it on the <img>.
		$img->removeAttribute( 'srcset' );
		$parent->replaceChild( $picture, $img );
		$picture->appendChild( $img );
		return true;
	}

	private static function intAttribute( Element $element, string $name ): ?int {
		$value = DOMCompat::getAttribute( $element, $name );
		return $value !== null && ctype_digit( $value ) ? (int)$value : null;
	}

	/**
	 * The density => URL map a srcset describes, in the form of
	 * MediaTransformOutput::$responsiveUrls. A thumbnail URL may contain commas (they are legal
	 * in file names), so candidates are split on the comma after a density descriptor.
	 *
	 * @param string|null $srcset
	 * @return array<string,string>
	 */
	private static function responsiveUrls( ?string $srcset ): array {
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
