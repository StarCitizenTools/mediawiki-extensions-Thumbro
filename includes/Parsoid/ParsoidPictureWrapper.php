<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Parsoid;

use MediaWiki\Extension\Thumbro\Hooks\HookRunner as ThumbroHookRunner;
use MediaWiki\Extension\Thumbro\Linker\AlternateSources;
use MediaWiki\Extension\Thumbro\Linker\PictureSource;
use MediaWiki\Extension\Thumbro\MediaHandlers;
use MediaWiki\Extension\Thumbro\ThumbroThumbnailImage;
use MediaWiki\FileRepo\File\File;
use MediaWiki\FileRepo\RepoGroup;
use MediaWiki\HookContainer\HookContainer;
use MediaWiki\Parser\ContentHolder;
use Wikimedia\Parsoid\DOM\Element;
use Wikimedia\Parsoid\Utils\DOMCompat;

/**
 * Adds Thumbro's <picture> wrapper to media in Parsoid read views.
 *
 * Under the legacy parser every thumbnail of a Thumbro-handled file is rendered by
 * ThumbroThumbnailImage::toHtml(), which wraps the <img> in a <picture>, moves its srcset to a
 * <source>, and lets ThumbroBeforeProduceHtml handlers add further sources. Parsoid builds the
 * media DOM itself and never calls toHtml(), so its output has a bare <img> instead. This puts
 * the same structure back, built from the same PictureSource helper.
 *
 * It runs on read views from OutputTransformFirstStage, not as a Parsoid DOM processor, on
 * purpose. A DOM processor writes to the canonical Parsoid HTML that the parser cache stores
 * and that editors load: VisualEditor takes the media element's parent as its link wrapper, so a
 * <picture> there would make it read the image as unlinked. The output pipeline only shapes
 * what readers get, so the canonical HTML keeps the structure the Parsoid media spec defines.
 */
class ParsoidPictureWrapper {

	public function __construct(
		private readonly RepoGroup $repoGroup,
		private readonly HookContainer $hookContainer,
		private readonly AlternateSources $alternateSources,
	) {
	}

	/**
	 * Wrap the Thumbro-handled media in the page body, in place. Other fragments, such as page
	 * indicators, are left as they are.
	 *
	 * @param ContentHolder $content Content of a Parsoid rendering
	 */
	public function wrap( ContentHolder $content ): void {
		// Leave a page without media in the form it is in. Core's later DOM stages convert it
		// anyway, but a ParserOutputPostCacheTransform handler would first need it as a string
		// again. For the same reason, only look at the string if the content is not a DOM yet.
		if ( !$content->preferDom() &&
			!str_contains( $content->getAsHtmlString() ?? '', 'mw-file-element' )
		) {
			return;
		}
		$body = $content->getAsDom();
		if ( !$body ) {
			return;
		}

		$targets = [];
		foreach ( DOMCompat::querySelectorAll( $body, 'img.mw-file-element[resource]' ) as $img ) {
			// Already wrapped: legacy HTML embedded in Parsoid output, such as a tag extension
			// that renders its content with the legacy parser, comes from toHtml().
			$parent = $img->parentNode;
			if ( !$parent || strtolower( $parent->nodeName ) === 'picture' ) {
				continue;
			}
			$title = MediaResource::fileTitle( DOMCompat::getAttribute( $img, 'resource' ) ?? '' );
			if ( $title ) {
				$targets[] = [ $img, $title->getDBkey() ];
			}
		}
		if ( !$targets ) {
			return;
		}

		$files = $this->findFiles( array_unique( array_column( $targets, 1 ) ) );
		foreach ( $targets as [ $img, $name ] ) {
			$file = $files[$name] ?? null;
			// Only Thumbro's handlers render through toHtml(), so only their thumbnails get a
			// <picture> under the legacy parser; leave every other file (SVG, PDF...) as it is.
			if ( !$file instanceof File || !MediaHandlers::isThumbroHandler( $file->getHandler() ) ) {
				continue;
			}
			$this->wrapImg( $img, $file );
		}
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
	 */
	private function wrapImg( Element $img, File $file ): void {
		$doc = $img->ownerDocument;
		// Not always an Element: the parent of a top-level <img> is the body's DocumentFragment.
		$parent = $img->parentNode;
		if ( !$parent ) {
			return;
		}

		$src = DOMCompat::getAttribute( $img, 'src' ) ?? '';
		$srcset = DOMCompat::getAttribute( $img, 'srcset' );
		$width = self::intAttribute( $img, 'width' );
		$height = self::intAttribute( $img, 'height' );

		// ThumbroBeforeProduceHtml takes the thumbnail being rendered. Parsoid has already
		// rendered it, so rebuild an equivalent from the <img> rather than transforming the file
		// again, which would cost a file-storage round trip per image. (Preferred formats do cost
		// that, unless there is a 404 handler.) Like a thumbnail deferred to the 404 handler under
		// the legacy parser, it has no storage path.
		$thumbnail = new ThumbroThumbnailImage( $file, $src, false, [
			'width' => $width ?? 0,
			'height' => $height ?? 0,
		] );
		$thumbnail->responsiveUrls = PictureSource::responsiveUrls( $srcset );

		$sources = $this->alternateSources->sourcesFor( $thumbnail, $srcset );
		( new ThumbroHookRunner( $this->hookContainer ) )->onThumbroBeforeProduceHtml( $thumbnail, $sources );

		$picture = $doc->createElement( 'picture' );
		if ( !$picture instanceof Element ) {
			return;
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
	}

	private static function intAttribute( Element $element, string $name ): ?int {
		$value = DOMCompat::getAttribute( $element, $name );
		return $value !== null && ctype_digit( $value ) ? (int)$value : null;
	}
}
