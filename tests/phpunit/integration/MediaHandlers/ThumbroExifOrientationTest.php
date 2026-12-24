<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\MediaHandlers;

use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroPNGHandler;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroWebPHandler;
use MediaWiki\Extension\Thumbro\Tests\VipsHeaderProbeTestTrait;
use MediaWiki\FileRepo\File\File;
use MediaWiki\MainConfigNames;
use MediaWiki\Media\MediaHandlerState;
use MediaWiki\Media\MediaTransformError;
use MediaWiki\Media\PNGMetadataExtractor;
use MediaWikiMediaTestCase;

/**
 * vipsthumbnail auto-rotates every format from EXIF orientation, but core's WebPHandler and
 * PNGHandler — unlike JpegHandler — never swap their reported dimensions for it. Thumbro's
 * ThumbroExifOrientationTrait restores the swap so the served dimensions match the rotated
 * output. Follow-up to the #86 JPEG fix, for the formats canRotate() cannot reach.
 *
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroExifOrientationTrait
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroWebPHandler
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroPNGHandler
 * @group Thumbro
 */
class ThumbroExifOrientationTest extends MediaWikiMediaTestCase {

	use VipsHeaderProbeTestTrait;

	private const string DATA_DIR = __DIR__ . '/../../data';

	protected function setUp(): void {
		parent::setUp();
		// autoRotateEnabled() then derives from canRotate() (true), matching a default install.
		$this->overrideConfigValue( MainConfigNames::EnableAutoRotation, null );
		// Core only reads EXIF with this on, the default where PHP has the exif extension.
		$this->overrideConfigValue( MainConfigNames::ShowEXIF, true );
	}

	/** The files under test are made on the fly, in a directory of their own. */
	protected function getFilePath(): string {
		return $this->getNewTempDirectory();
	}

	/**
	 * A WebP with no EXIF orientation must be left exactly as core reports it.
	 */
	public function testWebpPlainIsUnchanged(): void {
		$handler = new ThumbroWebPHandler();
		$info = $handler->getSizeAndMetadata( $this->createMock( MediaHandlerState::class ),
			self::DATA_DIR . '/plain.webp' );

		$this->assertSame( 200, $info['width'] );
		$this->assertSame( 100, $info['height'] );
		$this->assertSame( 0, $handler->getRotation( $this->fileWithMetadata( $info['metadata'] ) ) );
	}

	/**
	 * getRotation() must respect $wgEnableAutoRotation = false even when a rotation is cached,
	 * mirroring ExifBitmapHandler.
	 */
	public function testGetRotationDisabledWhenAutoRotationOff(): void {
		$this->overrideConfigValue( MainConfigNames::EnableAutoRotation, false );

		$handler = new ThumbroWebPHandler();
		$file = $this->fileWithMetadata( [ '_thumbro_exif_rotation' => 90 ] );
		$this->assertSame( 0, $handler->getRotation( $file ) );
	}

	/**
	 * Metadata that an older Thumbro stored, with libvips as the source of the orientation, has the
	 * angle but not core's Orientation field. It must keep working without a refresh.
	 */
	public function testStoredPngMetadataStaysValid(): void {
		$handler = new ThumbroPNGHandler();
		$file = $this->fileWithMetadata( [
			'frameCount' => 0,
			'loopCount' => 1,
			'duration' => 0.0,
			'bitDepth' => 8,
			'colorType' => 'truecolour',
			'metadata' => [ '_MW_PNG_VERSION' => PNGMetadataExtractor::VERSION ],
			'_thumbro_exif_rotation' => 90,
		] );

		$this->assertSame( 90, $handler->getRotation( $file ) );
		$this->assertSame( ThumbroPNGHandler::METADATA_GOOD, $handler->isFileMetadataValid( $file ) );
	}

	/**
	 * Every EXIF orientation: the angle core uses for it (counterclockwise), and whether applying
	 * it swaps width and height. 5 and 7 are mirrored as well as rotated, so they swap too.
	 */
	public static function provideOrientations(): array {
		return [
			'1 (upright)' => [ 1, 0, false ],
			'2 (mirrored)' => [ 2, 0, false ],
			'3 (rotated 180)' => [ 3, 180, false ],
			'4 (flipped)' => [ 4, 0, false ],
			'5 (mirrored and rotated 270)' => [ 5, 270, true ],
			'6 (rotated 270)' => [ 6, 270, true ],
			'7 (mirrored and rotated 90)' => [ 7, 90, true ],
			'8 (rotated 90)' => [ 8, 90, true ],
		];
	}

	/**
	 * @dataProvider provideOrientations
	 */
	public function testPngOrientationMapping( int $orientation, int $rotation, bool $swapped ): void {
		// The orientation comes from core's metadata, so no image tool is needed to read it.
		$this->overrideConfigValue( 'ThumbroLibraries', [] );

		$handler = new ThumbroPNGHandler();
		$info = $handler->getSizeAndMetadata( $this->createMock( MediaHandlerState::class ),
			$this->orientedPng( $orientation ) );

		$this->assertSame( $swapped ? [ 100, 200 ] : [ 200, 100 ], [ $info['width'], $info['height'] ] );
		$this->assertSame( $rotation, $handler->getRotation( $this->fileWithMetadata( $info['metadata'] ) ) );
	}

	/**
	 * @dataProvider provideOrientations
	 */
	public function testWebpOrientationMapping( int $orientation, int $rotation, bool $swapped ): void {
		$handler = new ThumbroWebPHandler();
		$info = $handler->getSizeAndMetadata( $this->createMock( MediaHandlerState::class ),
			$this->orientedWebp( $orientation ) );

		$this->assertSame( $swapped ? [ 120, 160 ] : [ 160, 120 ], [ $info['width'], $info['height'] ] );
		$this->assertSame( $rotation, $handler->getRotation( $this->fileWithMetadata( $info['metadata'] ) ) );
	}

	/**
	 * The dimensions reported for a PNG must be those of the thumbnail real libvips writes.
	 *
	 * @dataProvider provideOrientations
	 */
	public function testPngThumbnailMatchesReportedDimensions(
		int $orientation, int $rotation, bool $swapped
	): void {
		$this->assertThumbnailMatchesFile( $this->orientedPng( $orientation ), 'image/png',
			$swapped ? [ 50, 100 ] : [ 50, 25 ] );
	}

	/**
	 * The dimensions reported for a WebP must be those of the thumbnail real libvips writes.
	 *
	 * @dataProvider provideOrientations
	 */
	public function testWebpThumbnailMatchesReportedDimensions(
		int $orientation, int $rotation, bool $swapped
	): void {
		$this->assertThumbnailMatchesFile( $this->orientedWebp( $orientation ), 'image/webp',
			$swapped ? [ 60, 80 ] : [ 60, 45 ] );
	}

	/**
	 * Make a thumbnail through the whole pipeline, and compare its pixels with $expected and with
	 * the dimensions MediaWiki puts in the page.
	 *
	 * @param string $path File in getFilePath()
	 * @param string $mime
	 * @param int[] $expected Width and height; the width is the one requested.
	 */
	private function assertThumbnailMatchesFile( string $path, string $mime, array $expected ): void {
		$libraries = $this->getServiceContainer()->getConfigFactory()
			->makeConfig( 'thumbro' )->get( 'ThumbroLibraries' );
		$libraries['libvips']['vipsthumbnail'] = $this->bin( 'vipsthumbnail' );
		$this->overrideConfigValue( 'ThumbroLibraries', $libraries );
		// Let the requested width through as it is.
		$this->overrideConfigValue( MainConfigNames::ThumbnailSteps, null );

		$file = $this->dataFile( basename( $path ), $mime );
		$dstPath = $this->getNewTempDirectory() . '/thumb.webp';
		$thumb = $file->getHandler()->doTransform( $file, $dstPath, '/thumb.webp', [ 'width' => $expected[0] ] );

		$this->assertNotInstanceOf( MediaTransformError::class, $thumb );
		$this->assertFileExists( $dstPath );
		$this->assertSame( $expected, array_slice( getimagesize( $dstPath ), 0, 2 ), 'thumbnail pixels' );
		$this->assertSame( $expected, [ $thumb->getWidth(), $thumb->getHeight() ], 'reported dimensions' );
	}

	/** plain.png (200x100) with an eXIf chunk holding only $orientation. */
	private function orientedPng( int $orientation ): string {
		$png = file_get_contents( self::DATA_DIR . '/plain.png' );
		// Big-endian TIFF header, then one IFD with one entry: tag 0x0112, SHORT, count 1.
		$exif = "MM\0\x2A" . pack( 'NnnnNnnN', 8, 1, 0x0112, 3, 1, $orientation, 0, 0 );
		$chunk = pack( 'N', strlen( $exif ) ) . "eXIf$exif" . pack( 'N', crc32( "eXIf$exif" ) );
		// The signature and IHDR take the first 33 bytes.
		return $this->tempFile( 'png', substr( $png, 0, 33 ) . $chunk . substr( $png, 33 ) );
	}

	/** oriented.webp (160x120) with its orientation, 8, replaced by $orientation. */
	private function orientedWebp( int $orientation ): string {
		$tag = pack( 'nnN', 0x0112, 3, 1 );
		$webp = str_replace(
			$tag . pack( 'n', 8 ),
			$tag . pack( 'n', $orientation ),
			file_get_contents( self::DATA_DIR . '/oriented.webp' ),
			$count
		);
		$this->assertSame( 1, $count, 'oriented.webp must hold one orientation tag' );
		return $this->tempFile( 'webp', $webp );
	}

	private function tempFile( string $extension, string $content ): string {
		$path = "$this->filePath/oriented.$extension";
		file_put_contents( $path, $content );
		return $path;
	}

	private function fileWithMetadata( array $metadata ): File {
		$file = $this->createMock( File::class );
		$file->method( 'getMetadataArray' )->willReturn( $metadata );
		return $file;
	}
}
