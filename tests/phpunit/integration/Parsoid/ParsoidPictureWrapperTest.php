<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Parsoid;

use File;
use MediaHandler;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroPNGHandler;
use MediaWiki\Extension\Thumbro\Parsoid\ParsoidPictureWrapper;
use MediaWiki\Extension\Thumbro\ThumbroThumbnailImage;
use MediaWikiIntegrationTestCase;
use RepoGroup;
use SvgHandler;
use Wikimedia\Parsoid\DOM\Element;
use Wikimedia\Parsoid\Utils\DOMCompat;
use Wikimedia\Parsoid\Utils\DOMUtils;

/**
 * The fixtures are in the shape Parsoid emits media at the point ParserOutputPostCacheTransform
 * runs (MW 1.46+): a relative `resource`, and the srcset on the <img>.
 *
 * @covers \MediaWiki\Extension\Thumbro\Parsoid\ParsoidPictureWrapper
 * @group Thumbro
 */
class ParsoidPictureWrapperTest extends MediaWikiIntegrationTestCase {

	private const SRC = '/w/images/thumb/a/a9/PdImg.png/250px-PdImg.png.webp';
	private const SRCSET = '/w/images/thumb/a/a9/PdImg.png/500px-PdImg.png.webp 2x';

	private const IMG = '<img resource="./File:PdImg.png" src="' . self::SRC . '" decoding="async"'
		. ' loading="lazy" srcset="' . self::SRCSET . '" data-file-width="1000" data-file-height="500"'
		. ' data-file-type="bitmap" height="125" width="250" class="mw-file-element"/>';

	private const CRAWLER = '<a href="/w/images/a/a9/PdImg.png" class="mw-file-source" tabindex="-1"'
		. ' aria-hidden="true"><!-- Image link for Crawlers --></a>';

	private const THUMB = '<figure typeof="mw:File/Thumb">'
		. '<a href="./File:PdImg.png" class="mw-file-description">' . self::IMG . '</a>'
		. self::CRAWLER . '<figcaption>cap</figcaption></figure>';

	private const LINK_PAGE = '<span typeof="mw:File"><a href="./Main_Page" title="Main Page">'
		. self::IMG . '</a>' . self::CRAWLER . '</span>';

	private const LINK_NONE = '<span typeof="mw:File"><span>' . self::IMG . '</span>'
		. self::CRAWLER . '</span>';

	private const GALLERY = '<ul class="gallery mw-gallery-traditional" typeof="mw:Extension/gallery">'
		. '<li class="gallerybox"><div class="thumb"><span typeof="mw:File">'
		. '<a href="./File:PdImg.png" class="mw-file-description">' . self::IMG . '</a>'
		. '</span></div><div class="gallerytext">first</div></li></ul>';

	private const TRANSCLUDED = '<figure typeof="mw:Transclusion mw:File/Thumb" about="#mwt1">'
		. '<a href="./File:PdImg.png" class="mw-file-description">' . self::IMG . '</a></figure>';

	// [https://example.org [[File:PdImg.png]] text]: core and Parsoid both close the external
	// link before the image's own link, so the img ends up outside its mw:File container.
	// The legacy parser still wraps it (toHtml() ran before the split), so this must too.
	private const SPLIT_FROM_EXTLINK = '<a rel="mw:ExtLink" href="https://example.org/" class="external text">'
		. '<span typeof="mw:File"></span></a><a href="./File:PdImg.png" class="mw-file-description">'
		. self::IMG . '</a> text';

	private function file( ?MediaHandler $handler ): File {
		$file = $this->createMock( File::class );
		$file->method( 'getHandler' )->willReturn( $handler ?? false );
		$file->method( 'getName' )->willReturn( 'PdImg.png' );
		$file->method( 'getUrl' )->willReturn( '/w/images/a/a9/PdImg.png' );
		return $file;
	}

	private function thumbroFile(): File {
		return $this->file( $this->createMock( ThumbroPNGHandler::class ) );
	}

	/**
	 * @param File|null $file What every lookup resolves to; null for a missing file
	 */
	private function repoGroup( ?File $file ): RepoGroup {
		$repoGroup = $this->createMock( RepoGroup::class );
		$repoGroup->method( 'findFile' )->willReturn( $file ?? false );
		$repoGroup->method( 'findFiles' )->willReturnCallback(
			static fn ( array $names ) => $file ? array_fill_keys( $names, $file ) : []
		);
		return $repoGroup;
	}

	private function wrapper( ?File $file ): ParsoidPictureWrapper {
		return new ParsoidPictureWrapper(
			$this->repoGroup( $file ),
			$this->getServiceContainer()->getHookContainer()
		);
	}

	private function body( string $html ): Element {
		$body = DOMCompat::getBody( DOMUtils::parseHTML( '<body>' . $html . '</body>' ) );
		$this->assertInstanceOf( Element::class, $body );
		return $body;
	}

	/**
	 * @return Element[]
	 */
	private function pictures( string $html ): array {
		$pictures = [];
		foreach ( DOMCompat::querySelectorAll( $this->body( $html ), 'picture' ) as $picture ) {
			$pictures[] = $picture;
		}
		return $pictures;
	}

	public function testWrapsImgAndMovesSrcsetToSource(): void {
		$out = $this->wrapper( $this->thumbroFile() )->wrap( self::THUMB );

		$this->assertNotNull( $out );
		$this->assertStringContainsString(
			'<picture><source srcset="' . self::SRC . ', ' . self::SRCSET . '"/><img resource="./File:PdImg.png"',
			$out
		);
		$pictures = $this->pictures( $out );
		$this->assertCount( 1, $pictures );
		$img = DOMCompat::querySelector( $pictures[0], 'img' );
		$this->assertNotNull( $img );
		$this->assertNull( DOMCompat::getAttribute( $img, 'srcset' ), 'srcset moves off the img' );
		$this->assertSame( self::SRC, DOMCompat::getAttribute( $img, 'src' ) );
		// The rest of the media structure is untouched.
		$this->assertStringContainsString( '</picture></a>' . self::CRAWLER . '<figcaption>cap</figcaption>', $out );
	}

	/**
	 * The point of the wrapper is that both parsers emit the same <picture>. Render the same
	 * thumbnail through ThumbroThumbnailImage::toHtml() and compare the <source>.
	 */
	public function testSourceMatchesLegacyToHtml(): void {
		$file = $this->thumbroFile();
		$thumbnail = new ThumbroThumbnailImage( $file, self::SRC, false, [ 'width' => 250, 'height' => 125 ] );
		$thumbnail->responsiveUrls = [ '2' => '/w/images/thumb/a/a9/PdImg.png/500px-PdImg.png.webp' ];
		$legacy = $thumbnail->toHtml( [] );

		$parsoid = $this->wrapper( $file )->wrap( self::THUMB );

		$this->assertMatchesRegularExpression( '#<source srcset="([^"]+)"#', $legacy );
		preg_match( '#<source srcset="([^"]+)"#', $legacy, $legacySource );
		preg_match( '#<source srcset="([^"]+)"#', (string)$parsoid, $parsoidSource );
		$this->assertSame( $legacySource[1], $parsoidSource[1] ?? null );
	}

	public function testImgWithoutSrcsetGetsPictureWithoutSource(): void {
		$html = str_replace( ' srcset="' . self::SRCSET . '"', '', self::THUMB );

		$out = (string)$this->wrapper( $this->thumbroFile() )->wrap( $html );

		$this->assertStringContainsString( '<picture><img ', $out );
		$this->assertStringNotContainsString( '<source', $out );
	}

	public static function provideMediaShapes(): array {
		return [
			'thumb' => [ self::THUMB ],
			'link=Page' => [ self::LINK_PAGE ],
			'link= (no link)' => [ self::LINK_NONE ],
			'gallery' => [ self::GALLERY ],
			'template-generated' => [ self::TRANSCLUDED ],
			'split out of an external link' => [ self::SPLIT_FROM_EXTLINK ],
		];
	}

	/**
	 * @dataProvider provideMediaShapes
	 */
	public function testWrapsEveryMediaShape( string $html ): void {
		$out = (string)$this->wrapper( $this->thumbroFile() )->wrap( $html );

		$pictures = $this->pictures( $out );
		$this->assertCount( 1, $pictures );
		$this->assertNotNull( DOMCompat::querySelector( $pictures[0], 'source[srcset]' ) );
	}

	public function testWrapsEachImageOnThePage(): void {
		$out = (string)$this->wrapper( $this->thumbroFile() )->wrap(
			self::THUMB . self::LINK_PAGE . self::LINK_NONE . self::GALLERY
		);

		$this->assertCount( 4, $this->pictures( $out ) );
	}

	/**
	 * Under the legacy parser only Thumbro's handlers render through toHtml(), so an SVG (or
	 * PDF, TIFF...) keeps its bare <img>, and the HTML is returned untouched.
	 */
	public function testLeavesFilesOfOtherHandlersAlone(): void {
		$this->assertNull(
			$this->wrapper( $this->file( $this->createMock( SvgHandler::class ) ) )->wrap( self::THUMB )
		);
	}

	public function testLeavesUnresolvableFilesAlone(): void {
		$this->assertNull( $this->wrapper( null )->wrap( self::THUMB ) );
	}

	public function testIgnoresResourceOutsideTheFileNamespace(): void {
		$html = str_replace( 'resource="./File:PdImg.png"', 'resource="./Main_Page"', self::THUMB );

		$this->assertNull( $this->wrapper( $this->thumbroFile() )->wrap( $html ) );
	}

	/**
	 * Legacy HTML embedded in Parsoid output (e.g. a tag extension that renders its content
	 * with the legacy parser) is already wrapped by toHtml(); a second <picture> would nest.
	 */
	public function testLeavesAlreadyWrappedImagesAlone(): void {
		$html = '<span typeof="mw:File"><a href="/wiki/File:PdImg.png" class="mw-file-description">'
			. '<picture><source srcset="' . self::SRC . ', ' . self::SRCSET . '"/>'
			. '<img resource="./File:PdImg.png" src="' . self::SRC . '" class="mw-file-element"/>'
			. '</picture></a></span>';

		$this->assertNull( $this->wrapper( $this->thumbroFile() )->wrap( $html ) );
	}

	/**
	 * MW 1.43–1.45 expand `resource` to an absolute URL before ParserOutputPostCacheTransform.
	 */
	public function testResolvesResourceExpandedByEarlierOutputStage(): void {
		$html = str_replace(
			'resource="./File:PdImg.png"', 'resource="//example.org/wiki/File:PdImg.png"', self::THUMB
		);

		$this->assertCount( 1, $this->pictures( (string)$this->wrapper( $this->thumbroFile() )->wrap( $html ) ) );
	}

	public function testSkipsParseAndLookupWithoutMedia(): void {
		$repoGroup = $this->createMock( RepoGroup::class );
		$repoGroup->expects( $this->never() )->method( 'findFile' );
		$repoGroup->expects( $this->never() )->method( 'findFiles' );
		$wrapper = new ParsoidPictureWrapper( $repoGroup, $this->getServiceContainer()->getHookContainer() );

		$this->assertNull( $wrapper->wrap( '<p>No media here.</p>' ) );
	}

	public function testLooksUpDistinctFilesInOneBatch(): void {
		$file = $this->thumbroFile();
		$repoGroup = $this->createMock( RepoGroup::class );
		$repoGroup->expects( $this->never() )->method( 'findFile' );
		$repoGroup->expects( $this->once() )->method( 'findFiles' )
			->with( [ 'PdImg.png', 'Other.png' ] )
			->willReturn( [ 'PdImg.png' => $file, 'Other.png' => $file ] );
		$wrapper = new ParsoidPictureWrapper( $repoGroup, $this->getServiceContainer()->getHookContainer() );

		$other = str_replace( 'File:PdImg.png', 'File:Other.png', self::LINK_NONE );
		$out = (string)$wrapper->wrap( self::THUMB . self::LINK_PAGE . $other );

		$this->assertCount( 3, $this->pictures( $out ) );
	}

	/**
	 * ThumbroBeforeProduceHtml runs for Parsoid read views too, with a thumbnail rebuilt from
	 * the rendered <img>, and its sources are rendered with the same rules as toHtml().
	 */
	public function testRunsThumbroBeforeProduceHtml(): void {
		$file = $this->thumbroFile();
		$seen = null;
		$this->setTemporaryHook( 'ThumbroBeforeProduceHtml',
			static function ( ThumbroThumbnailImage $thumbnail, array &$sources ) use ( &$seen ) {
				$seen = $thumbnail;
				$sources[] = [
					'srcset' => '/a.avif',
					'type' => 'image/avif',
					'width' => 250,
					'height' => 999,
				];
				$sources[] = [ 'srcset' => '' ];
			}
		);
		// A comma is legal in a file name, so it can appear inside a srcset URL.
		$html = str_replace( '500px-PdImg.png.webp 2x', '500px-Pd,Img.png.webp 2x', self::THUMB );

		$out = (string)$this->wrapper( $file )->wrap( $html );

		$this->assertInstanceOf( ThumbroThumbnailImage::class, $seen );
		$this->assertSame( $file, $seen->getFile() );
		$this->assertSame( self::SRC, $seen->getUrl() );
		$this->assertSame( 250, $seen->getWidth() );
		$this->assertSame( 125, $seen->getHeight() );
		$this->assertSame(
			[ '2' => '/w/images/thumb/a/a9/PdImg.png/500px-Pd,Img.png.webp' ],
			$seen->responsiveUrls
		);
		// Width matches the img so it is left off; height differs so it stays; the source
		// without a srcset is dropped.
		$this->assertStringContainsString(
			'<source srcset="/a.avif" type="image/avif" height="999"/><img ', $out
		);
		$this->assertSame( 2, substr_count( $out, '<source' ) );
	}

	/**
	 * A leading <style> or <meta> must stay in the body, not be hoisted into <head> by the
	 * HTML parser and dropped.
	 */
	public function testKeepsLeadingHeadElements(): void {
		$html = '<style>.x{color:red}</style><meta property="mw:PageProp/notoc"/>' . self::THUMB;

		$out = (string)$this->wrapper( $this->thumbroFile() )->wrap( $html );

		$this->assertStringStartsWith( '<style>.x{color:red}</style><meta property="mw:PageProp/notoc"/>', $out );
		$this->assertCount( 1, $this->pictures( $out ) );
	}
}
