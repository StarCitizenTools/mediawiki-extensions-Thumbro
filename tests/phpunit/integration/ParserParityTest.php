<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration;

use MediaWiki\Content\WikitextContent;
use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroPNGHandler;
use MediaWiki\Extension\Thumbro\Tests\AvifSupportTestTrait;
use MediaWiki\MainConfigNames;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Tests\FileRepo\TestRepoTrait;
use MediaWiki\Title\Title;
use MediaWikiIntegrationTestCase;
use Wikimedia\Parsoid\DOM\Element;
use Wikimedia\Parsoid\Utils\DOMCompat;
use Wikimedia\Parsoid\Utils\DOMUtils;

/**
 * Renders the same wikitext with the legacy parser and with Parsoid, each through the
 * read-view output pipeline, and compares the image markup Thumbro owns: the <picture>
 * wrapper and its <source> elements, the img's srcset, and the crawler anchor.
 *
 * Under the legacy parser this markup comes from ThumbroThumbnailImage::toHtml(); under
 * Parsoid, which never calls toHtml(), from CrawlerAnchorProcessor and ParsoidPictureWrapper.
 * Running both parsers end to end also covers where in the output pipeline
 * OutputTransformFirstStage runs.
 *
 * Thumbnails are deferred to the 404 handler (transformVia404, i.e.
 * $wgGenerateThumbnailOnParse = false), so no image library is needed.
 *
 * @covers \MediaWiki\Extension\Thumbro\Parsoid\ParsoidPictureWrapper
 * @covers \MediaWiki\Extension\Thumbro\Parsoid\CrawlerAnchorProcessor
 * @covers \MediaWiki\Extension\Thumbro\Hooks\MediaWikiHooks::onOutputTransformFirstStage
 * @covers \MediaWiki\Extension\Thumbro\ThumbroThumbnailImage
 * @group Thumbro
 * @group Database
 */
class ParserParityTest extends MediaWikiIntegrationTestCase {
	use AvifSupportTestTrait;
	use TestRepoTrait;

	private const string PAGE = 'Thumbro parser parity';

	private const string WIKITEXT = <<<'WIKITEXT'
sized [[File:Plain.png|50px]] end
thumb [[File:Plain.png|thumb|50px|Thumb caption]]
frameless [[File:Plain.png|frameless|upright=0.3]]
native [[File:Plain.png]] end
linkpage [[File:Plain.png|50px|link=Main Page]]
linknone [[File:Plain.png|50px|link=]]
linkext [[File:Plain.png|50px|link=https://example.org/target]]
alt [[File:Plain.png|50px|alt=Alt text]]
extlink [https://example.org/wrap [[File:Plain.png|40px|link=]] Wrapped text]
template {{ThumbroParity|Plain.png|Template caption}}
svg [[File:Vector.svg|50px]]

<gallery>
File:Plain.png|Gallery caption
File:Vector.svg|Gallery SVG
</gallery>
WIKITEXT;

	public function addDBDataOnce() {
		// The upload needs a registered uploader: temporary accounts refuse an IP actor.
		RequestContext::getMain()->setUser( $this->getTestUser()->getUser() );
		$this->initTestRepoGroup();
		$this->importFileToTestRepo( __DIR__ . '/../data/plain.png', 'Plain.png' );

		$this->importFileToTestRepo( __DIR__ . '/../../bench/corpus/portrait.jpg', 'Photo.jpg' );

		$svg = $this->getNewTempFile();
		file_put_contents( $svg, '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="100">'
			. '<rect width="200" height="100" fill="#36c"/></svg>' );
		$this->importFileToTestRepo( $svg, 'Vector.svg' );

		$this->editPage( 'Template:ThumbroParity', '[[File:{{{1}}}|thumb|50px|{{{2}}}]]' );
	}

	public static function tearDownAfterClass(): void {
		self::destroyTestRepo();
		parent::tearDownAfterClass();
	}

	protected function setUp(): void {
		parent::setUp();
		$this->installRepo();
	}

	private function installRepo(): void {
		$this->installTestRepoGroup( [
			// The name real local repos have; preferred formats are only offered for local files.
			'name' => 'local',
			'transformVia404' => true,
			// Path-style thumbnail URLs, MediaWiki's default ($wgThumbnailScriptPath = false).
			// With thumb.php URLs the legacy parser renders thumbnails through core's
			// ImageHandler::getScriptedTransform(), which returns a core ThumbnailImage, so
			// legacy output has no <picture> or crawler anchor there to compare against.
			'thumbScriptUrl' => false,
		] );
	}

	private function parserOptions( bool $parsoid ): ParserOptions {
		$popts = ParserOptions::newFromAnon();
		// Set it both ways: the default follows $wgUseParsoidParser.
		$popts->setUseParsoid( $parsoid );
		return $popts;
	}

	/**
	 * Parse without running the output pipeline: what the parser cache stores and editors load.
	 */
	private function parse( ParserOptions $popts, string $wikitext = self::WIKITEXT ): ParserOutput {
		return $this->getServiceContainer()->getContentRenderer()->getParserOutput(
			new WikitextContent( $wikitext ),
			Title::makeTitle( NS_MAIN, self::PAGE ),
			null,
			$popts
		);
	}

	private function render( bool $parsoid, string $wikitext = self::WIKITEXT ): string {
		$popts = $this->parserOptions( $parsoid );
		return $this->parse( $popts, $wikitext )->runOutputPipeline( $popts, [] )->getContentHolderText();
	}

	/**
	 * One entry per media element, in document order, reduced to the markup Thumbro owns.
	 *
	 * @return array[]
	 */
	private function thumbroMarkup( string $html ): array {
		$body = DOMCompat::getBody( DOMUtils::parseHTML( '<body>' . $html . '</body>' ) );
		$items = [];
		foreach ( DOMCompat::querySelectorAll( $body, 'img.mw-file-element' ) as $img ) {
			$parent = $img->parentNode;
			$picture = $parent instanceof Element && strtolower( $parent->nodeName ) === 'picture' ? $parent : null;
			$sources = [];
			foreach ( $picture ? DOMCompat::querySelectorAll( $picture, 'source' ) : [] as $source ) {
				$sources[] = [
					'srcset' => DOMCompat::getAttribute( $source, 'srcset' ),
					'type' => DOMCompat::getAttribute( $source, 'type' ),
				];
			}

			$container = $img->parentNode;
			while ( $container instanceof Element &&
				DOMUtils::matchTypeOf( $container, '#^mw:File($|/)#D' ) === null
			) {
				$container = $container->parentNode;
			}
			$anchor = $container instanceof Element
				? DOMCompat::querySelector( $container, 'a.mw-file-source' )
				: null;

			$items[] = [
				'src' => DOMCompat::getAttribute( $img, 'src' ),
				'img srcset' => DOMCompat::getAttribute( $img, 'srcset' ),
				'width' => DOMCompat::getAttribute( $img, 'width' ),
				'height' => DOMCompat::getAttribute( $img, 'height' ),
				'alt' => DOMCompat::getAttribute( $img, 'alt' ),
				'picture' => $picture !== null,
				'sources' => $sources,
				'crawler anchor' => $anchor ? DOMCompat::getAttribute( $anchor, 'href' ) : null,
				'anchor nested in a link' => $anchor && DOMUtils::findAncestorOfName( $anchor, 'a' ) !== null,
			];
		}
		return $items;
	}

	public function testParsoidMatchesLegacyImageMarkup(): void {
		$this->assertInstanceOf(
			ThumbroPNGHandler::class,
			$this->getServiceContainer()->getRepoGroup()->findFile( 'Plain.png' )->getHandler(),
			'precondition: Thumbro handles the PNG fixture'
		);

		$legacyHtml = $this->render( false );
		$parsoidHtml = $this->render( true );
		$this->assertStringNotContainsString( 'data-mw-parsoid-version', $legacyHtml, 'legacy parser output' );
		$this->assertStringContainsString( 'data-mw-parsoid-version', $parsoidHtml, 'Parsoid output' );

		$legacy = $this->thumbroMarkup( $legacyHtml );
		$parsoid = $this->thumbroMarkup( $parsoidHtml );

		// Guard against a vacuous pass: the legacy rendering must actually carry the markup.
		$this->assertCount( 13, $legacy );
		$this->assertCount( 11, array_filter( $legacy, static fn ( $i ) => $i['picture'] ) );
		$this->assertNotEmpty( array_filter( $legacy, static fn ( $i ) => $i['sources'] ) );

		$this->assertSame( $legacy, $parsoid );
	}

	/** @dataProvider provideTrackRequestProvenance */
	public function testParsoidMatchesLegacyWithAPreferredFormat( bool $trackProvenance ): void {
		$this->overrideConfigValue( MainConfigNames::TrackMediaRequestProvenance, $trackProvenance );
		$this->enableAvif();
		$this->installRepo();
		$wikitext = <<<'WIKITEXT'
sized [[File:Photo.jpg|50px]] end
thumb [[File:Photo.jpg|thumb|Thumb caption]]
height [[File:Photo.jpg|x70px]] end
native [[File:Photo.jpg]] end
png [[File:Plain.png|50px]]

<gallery>
File:Photo.jpg|Gallery caption
</gallery>
WIKITEXT;
		$legacy = $this->thumbroMarkup( $this->render( false, $wikitext ) );
		$parsoid = $this->thumbroMarkup( $this->render( true, $wikitext ) );

		$this->assertCount( 6, $legacy );
		$this->assertCount( 5, array_filter(
			$legacy, static fn ( $i ) => ( $i['sources'][0]['type'] ?? null ) === 'image/avif'
		), 'every image but the native-size one offers AVIF' );
		foreach ( $legacy as $item ) {
			$this->assertSame( $trackProvenance, str_contains( $item['src'], 'utm_campaign=parser' ) );
		}
		$this->assertSame( $legacy, $parsoid );
	}

	public static function provideTrackRequestProvenance(): array {
		return [
			'without request provenance' => [ false ],
			'with request provenance ($wgTrackMediaRequestProvenance)' => [ true ],
		];
	}

	/**
	 * The two cases the comparison above would also catch, spelled out so a failure names the
	 * behaviour: no anchor nested in an external link, and nothing added to non-Thumbro files.
	 */
	public function testParsoidLinkAndNonThumbroFileHandling(): void {
		$items = $this->thumbroMarkup( $this->render( true ) );

		foreach ( $items as $item ) {
			$this->assertFalse( $item['anchor nested in a link'], 'no <a> nested in another link' );
			if ( str_contains( (string)$item['src'], 'Vector.svg' ) ) {
				$this->assertFalse( $item['picture'], 'SVG is not wrapped' );
				$this->assertNull( $item['crawler anchor'], 'SVG gets no crawler anchor' );
			}
		}
	}

	/**
	 * The <picture> must stay out of the canonical Parsoid HTML: VisualEditor takes the media
	 * element's parent as its link wrapper, so it would read a wrapped image as unlinked.
	 */
	public function testCanonicalParsoidHtmlStaysUnwrapped(): void {
		$popts = $this->parserOptions( true );
		$output = $this->parse( $popts );
		$canonical = $output->getContentHolderText();
		$pageBundle = $output->getContentHolder()->getBasePageBundle()->parsoid;
		$this->assertStringContainsString( 'mw-file-element', $canonical, 'precondition: has media' );
		$this->assertStringNotContainsString( '<picture', $canonical );

		$readView = $output->runOutputPipeline( $popts, [] )->getContentHolderText();

		$this->assertSame( 11, substr_count( $readView, '<picture' ) );
		$this->assertSame( $canonical, $output->getContentHolderText() );
		$this->assertEquals( $pageBundle, $output->getContentHolder()->getBasePageBundle()->parsoid );
	}

	/**
	 * OutputPage (like action=parse) runs the pipeline with allowClone => false, so the
	 * wrapper works on the caller's own ParserOutput. Core puts the old HTML back afterwards.
	 */
	public function testCanonicalParsoidHtmlStaysUnwrappedWithoutAClone(): void {
		$popts = $this->parserOptions( true );
		$output = $this->parse( $popts );
		$canonical = $output->getContentHolderText();
		$context = new RequestContext();
		$context->setTitle( Title::makeTitle( NS_MAIN, self::PAGE ) );
		$outputPage = $context->getOutput();

		$outputPage->addParserOutputContent( $output, $popts );

		$this->assertSame( 11, substr_count( $outputPage->getHTML(), '<picture' ) );
		$this->assertSame( $canonical, $output->getContentHolderText() );
	}
}
