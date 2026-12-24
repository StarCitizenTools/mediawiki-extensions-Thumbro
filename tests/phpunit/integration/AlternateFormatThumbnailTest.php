<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration;

use MediaWiki\Context\RequestContext;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroJpegHandler;
use MediaWiki\Extension\Thumbro\Options\AlternateFormats;
use MediaWiki\Extension\Thumbro\Tests\AvifSupportTestTrait;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Linker\Linker;
use MediaWiki\MainConfigNames;
use MediaWiki\Tests\FileRepo\TestRepoTrait;
use MediaWikiIntegrationTestCase;

/**
 * Names, accepts and offers thumbnails in a format preferred over the fallback, on real files
 * and through core's own thumbnail naming. Transforms are deferred, so no image library runs.
 *
 * @covers \MediaWiki\Extension\Thumbro\Options\AlternateFormats
 * @covers \MediaWiki\Extension\Thumbro\Linker\AlternateSources
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroHandlerTrait
 * @covers \MediaWiki\Extension\Thumbro\ThumbroThumbnailImage
 * @group Thumbro
 * @group Database
 */
class AlternateFormatThumbnailTest extends MediaWikiIntegrationTestCase {
	use AvifSupportTestTrait;
	use TestRepoTrait;

	private const string CORPUS = __DIR__ . '/../../bench/corpus/';

	public function addDBDataOnce() {
		RequestContext::getMain()->setUser( $this->getTestUser()->getUser() );
		$this->initTestRepoGroup();
		$this->importFileToTestRepo( self::CORPUS . 'portrait.jpg', 'Photo.jpg' );
		$this->importFileToTestRepo( self::CORPUS . 'photo.webp', 'Photo.webp' );
		$this->importFileToTestRepo( self::CORPUS . 'anim.webp', 'Anim.webp' );
		$this->importFileToTestRepo( self::CORPUS . 'flat-graphic.png', 'Graphic.png' );
		$this->importFileToTestRepo( self::CORPUS . 'anim-opaque.gif', 'Anim.gif' );
	}

	public static function tearDownAfterClass(): void {
		self::destroyTestRepo();
		parent::tearDownAfterClass();
	}

	protected function setUp(): void {
		parent::setUp();
		// Widths are not rounded up to standard ones, so the names below are predictable.
		$this->overrideConfigValue( MainConfigNames::ThumbnailSteps, null );
	}

	/** Look a file up after the services were reset by enableAvif(). */
	private function file( string $name ): File {
		$this->installTestRepoGroup( [
			// The name real local repos have; formats are only offered for local files.
			'name' => 'local', 'transformVia404' => true, 'thumbScriptUrl' => false,
		] );
		return $this->getServiceContainer()->getRepoGroup()->findFile( $name );
	}

	private function html( File $file, int $width, array $params = [] ): string {
		$params += [ 'width' => $width ];
		$thumbnail = $file->transform( $params );
		Linker::processResponsiveImages( $file, $thumbnail, $params );
		return $thumbnail->toHtml( [] );
	}

	/** @dataProvider provideThumbNames */
	public function testThumbNameRoundTrips( string $fileName, array $params, string $expected ): void {
		$this->enableAvif();
		$file = $this->file( $fileName );

		$this->assertSame( $expected, $file->thumbName( $params ) );
		$parsed = $file->parseThumbName( $expected );
		$this->assertEquals( $params, array_intersect_key( $parsed ?? [], $params ) );
		$this->assertSame( $expected, $file->thumbName( $parsed ) );
	}

	/** The format prefix must combine with one that core adds itself. */
	public function testLowQualityThumbNameRoundTrips(): void {
		if ( !( new ThumbroJpegHandler() )->validateParam( 'quality', 'low' ) ) {
			$this->markTestSkipped( 'MediaWiki 1.48 removed low-quality thumbnails (T439053)' );
		}
		$this->testThumbNameRoundTrips(
			'Photo.jpg',
			[ 'width' => 200, 'quality' => 'low', AlternateFormats::PARAM => 'avif' ],
			'avif-qlow-200px-Photo.jpg.avif'
		);
	}

	public static function provideThumbNames(): array {
		$avif = [ AlternateFormats::PARAM => 'avif' ];
		return [
			'fallback' => [ 'Photo.jpg', [ 'width' => 200 ], '200px-Photo.jpg.webp' ],
			'avif' => [ 'Photo.jpg', [ 'width' => 200 ] + $avif, 'avif-200px-Photo.jpg.avif' ],
			'avif of a webp' => [ 'Photo.webp', [ 'width' => 200 ] + $avif, 'avif-200px-Photo.webp.avif' ],
		];
	}

	/** Core stores a bucket under its plain name, so it must not be made in the alternate format. */
	public function testBucketsAreMadeInTheFallbackFormat(): void {
		$this->enableAvif();
		$file = $this->file( 'Photo.jpg' );
		$params = $file->getHandler()->sanitizeParamsForBucketing(
			[ 'width' => 200, AlternateFormats::PARAM => 'avif' ]
		);

		$this->assertSame( '200px-Photo.jpg.webp', $file->thumbName( $params ) );
	}

	/** @dataProvider provideInvalidThumbNames */
	public function testThumbNameWithMismatchedFormatIsRejected( string $name ): void {
		$this->enableAvif();
		$this->assertNull( $this->file( 'Photo.jpg' )->parseThumbName( $name ) );
	}

	public static function provideInvalidThumbNames(): array {
		return [
			[ '200px-Photo.jpg.avif' ],
			[ 'avif-200px-Photo.jpg.webp' ],
			[ 'webp-200px-Photo.jpg.avif' ],
			[ 'avif-avif-200px-Photo.jpg.avif' ],
			[ 'bogus-200px-Photo.jpg.avif' ],
		];
	}

	/** @dataProvider provideOffered */
	public function testFormatIsOnlyMadeForFilesItIsOfferedFor(
		string $fileName, array $formats, bool $offered
	): void {
		$this->enableAvif( $formats );
		$thumbnail = $this->file( $fileName )->transform( [ 'width' => 100, AlternateFormats::PARAM => 'avif' ] );
		$this->assertSame( $offered, !$thumbnail->isError() );
		$this->assertSame( $offered, str_contains( $this->html( $this->file( $fileName ), 100 ), 'image/avif' ) );
	}

	public static function provideOffered(): array {
		$both = [ 'default' => [ 'avif', 'webp' ] ];
		return [
			'JPEG' => [ 'Photo.jpg', $both, true ],
			'static WebP' => [ 'Photo.webp', $both, true ],
			'animated WebP' => [ 'Anim.webp', $both, false ],
			'PNG' => [ 'Graphic.png', $both, true ],
			'GIF: no AVIF entry in its encode list' => [ 'Anim.gif', $both, false ],
			'not configured' => [ 'Photo.jpg', [ 'default' => [ 'webp' ] ], false ],
			'only as the fallback' => [ 'Photo.jpg', [ 'default' => [ 'avif' ] ], false ],
		];
	}

	public function testPictureOffersAvifFirstAndKeepsTheWebpFallback(): void {
		$this->enableAvif();
		$html = $this->html( $this->file( 'Photo.jpg' ), 200 );

		$this->assertMatchesRegularExpression(
			'#<picture><source srcset="\S+/avif-200px-Photo\.jpg\.avif, \S+/avif-400px-Photo\.jpg\.avif 2x"'
				. ' type="image/avif"\s*/?><source srcset="\S+/200px-Photo\.jpg\.webp,'
				. ' \S+/400px-Photo\.jpg\.webp 2x"\s*/?><img src="\S+/200px-Photo\.jpg\.webp"#',
			$html
		);
	}

	/** Core serves the original at 2x, so AVIF could only offer 1x: worse on a dense screen. */
	public function testNotOfferedWhenItCannotCoverEveryDensity(): void {
		$this->enableAvif();
		$file = $this->file( 'Photo.jpg' );
		$html = $this->html( $file, $file->getWidth() - 10 );

		$this->assertStringContainsString( ' 2x"', $html, 'precondition: the fallback has a 2x candidate' );
		$this->assertStringNotContainsString( 'avif', $html );
	}

	/** @dataProvider provideHookSrcsets */
	public function testCoversTheSrcsetThatHooksLeave( string $added, int $width, ?string $expected ): void {
		$this->enableAvif();
		$this->setTemporaryHook(
			'ThumbnailBeforeProduceHTML',
			static function ( $thumbnail, &$attribs ) use ( $added ) {
				$attribs['srcset'] .= ", $added";
			}
		);
		$html = $this->html( $this->file( 'Photo.jpg' ), $width );

		if ( $expected === null ) {
			$this->assertStringNotContainsString( 'image/avif', $html );
		} else {
			$this->assertStringContainsString( $expected, $html );
		}
	}

	public static function provideHookSrcsets(): array {
		return [
			'larger density' => [ '/x.webp 3x', 100, '/avif-300px-Photo.jpg.avif 3x" type="image/avif"' ],
			'density the source is too small for' => [ '/x.webp 99x', 100, null ],
			'width descriptor' => [ '/x.webp 300w', 100, null ],
		];
	}

	public function testFilePageUrlsKeepTheirVersion(): void {
		$this->enableAvif();
		$html = $this->file( 'Photo.jpg' )
			->transform( [ 'width' => 200, 'isFilePageThumb' => true ] )->toHtml( [] );

		$this->assertMatchesRegularExpression( '#/200px-Photo\.jpg\.webp\?_=(\d+)"#', $html );
		$this->assertMatchesRegularExpression( '#/avif-200px-Photo\.jpg\.avif\?_=(\d+)"#', $html );
	}

	/** @dataProvider provideRequestProvenance */
	public function testAvifUrlsHaveTheSameQueryAsTheFallback(
		bool $track, array $params, string $expectedQuery
	): void {
		$this->overrideConfigValues( [
			MainConfigNames::TrackMediaRequestProvenance => $track,
			MainConfigNames::ServerName => 'wiki.example',
		] );
		$this->enableAvif();
		$file = $this->file( 'Photo.jpg' );
		$query = str_replace( 'TIMESTAMP', $file->getTimestamp(), $expectedQuery );

		$srcsets = $this->sourceSrcsets( $this->html( $file, 200, $params ) );

		$this->assertCount( 2, $srcsets, 'AVIF and the fallback' );
		$this->assertMatchesRegularExpression(
			'#^\S+/avif-200px-Photo\.jpg\.avif' . preg_quote( $query, '#' )
				. ', \S+/avif-400px-Photo\.jpg\.avif' . preg_quote( $query, '#' ) . ' 2x$#D',
			$srcsets[0]
		);
		$this->assertSame(
			$srcsets[1],
			preg_replace( '#/avif-(\d+px-Photo\.jpg)\.avif#', '/$1.webp', $srcsets[0] ),
			'only the thumbnail name differs from the fallback'
		);
	}

	public static function provideRequestProvenance(): array {
		$tracked = '?utm_source=wiki.example&utm_campaign=';
		return [
			'off' => [ false, [ 'requestProvenance' => 'parser' ], '' ],
			'off, file page' => [ false, [ 'isFilePageThumb' => true ], '?_=TIMESTAMP' ],
			'on' => [ true, [], $tracked . MW_ENTRY_POINT . '&utm_content=thumbnail' ],
			'on, from the parser' => [
				true, [ 'requestProvenance' => 'parser' ], $tracked . 'parser&utm_content=thumbnail'
			],
			'on, file page' => [
				true, [ 'isFilePageThumb' => true ],
				$tracked . MW_ENTRY_POINT . '&utm_content=thumbnail&_=TIMESTAMP'
			],
		];
	}

	/** A hook's candidate may lack the provenance that core gave the AVIF thumbnail. */
	public function testQueryOfAHookCandidateIsAddedToTheProvenance(): void {
		$this->overrideConfigValues( [
			MainConfigNames::TrackMediaRequestProvenance => true,
			MainConfigNames::ServerName => 'wiki.example',
		] );
		$this->enableAvif();
		$this->setTemporaryHook(
			'ThumbnailBeforeProduceHTML',
			static function ( $thumbnail, &$attribs ) {
				$attribs['srcset'] .= ', /x.webp?v=1 3x';
			}
		);

		$srcsets = $this->sourceSrcsets( $this->html( $this->file( 'Photo.jpg' ), 100 ) );

		$this->assertStringEndsWith(
			'/avif-300px-Photo.jpg.avif?v=1&utm_source=wiki.example&utm_campaign=' . MW_ENTRY_POINT
				. '&utm_content=thumbnail 3x',
			$srcsets[0]
		);
	}

	/** @return string[] The srcset of each source element, decoded */
	private function sourceSrcsets( string $html ): array {
		preg_match_all( '#<source srcset="([^"]*)"#', $html, $matches );
		return array_map( 'html_entity_decode', $matches[1] );
	}
}
