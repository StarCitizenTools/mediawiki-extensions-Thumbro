<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\MediaHandlers;

use MediaWiki\Extension\Thumbro\Image\Rotator;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroGIFHandler;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroJpegHandler;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroPNGHandler;
use MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroWebPHandler;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\MediaTransformError;
use MediaWikiIntegrationTestCase;

/**
 * The handlers' rotate(), for action=imagerotate.
 *
 * @see https://github.com/StarCitizenTools/mediawiki-extensions-Thumbro/issues/141
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroHandlerTrait
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroGIFHandler
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroJpegHandler
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroPNGHandler
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroWebPHandler
 * @group Thumbro
 */
class ThumbroRotateTest extends MediaWikiIntegrationTestCase {

	/** As ApiImageRotate passes them, with the rotation as a string. */
	private const array PARAMS = [ 'srcPath' => '/src', 'dstPath' => '/dst', 'rotation' => '90' ];

	private function file( array $metadata ): File {
		$file = $this->createMock( File::class );
		$file->method( 'getMetadataArray' )->willReturn( $metadata );
		$file->method( 'getMetadataItem' )->willReturnCallback(
			static fn ( string $key ): mixed => $metadata[$key] ?? null
		);
		return $file;
	}

	/** @dataProvider provideAnimations */
	public function testAnimationsAreRefused( string $handlerClass, array $metadata ): void {
		$this->setService( 'Thumbro.Rotator', $this->createNoOpMock( Rotator::class ) );

		$error = ( new $handlerClass() )->rotate( $this->file( $metadata ), self::PARAMS );

		$this->assertInstanceOf( MediaTransformError::class, $error );
		$this->assertSame( 'thumbro-rotate-animated', $error->getMsg()->getKey() );
	}

	public static function provideAnimations(): iterable {
		yield 'GIF' => [ ThumbroGIFHandler::class, [ 'frameCount' => 3 ] ];
		yield 'APNG' => [ ThumbroPNGHandler::class, [ 'frameCount' => 3 ] ];
		yield 'WebP' => [ ThumbroWebPHandler::class, [ 'animated' => true, 'frameCount' => 3 ] ];
	}

	/** @dataProvider provideFormats */
	public function testRotatorGetsTheFormatsSaveOptions(
		string $handlerClass, array $metadata, array $saveOptions
	): void {
		$rotator = $this->createMock( Rotator::class );
		$rotator->expects( $this->once() )->method( 'rotate' )
			->with( '/src', '/dst', 90, $saveOptions )
			->willReturn( null );
		$this->setService( 'Thumbro.Rotator', $rotator );

		$this->assertFalse( ( new $handlerClass() )->rotate( $this->file( $metadata ), self::PARAMS ) );
	}

	public static function provideFormats(): iterable {
		yield 'JPEG' => [ ThumbroJpegHandler::class, [], [ 'Q' => '95', 'optimize_coding' => 'true' ] ];
		yield 'PNG' => [ ThumbroPNGHandler::class, [ 'colorType' => 'truecolour', 'bitDepth' => 8 ], [] ];
		yield 'palette PNG keeps its bit depth' => [
			ThumbroPNGHandler::class,
			[ 'colorType' => 'index-coloured', 'bitDepth' => 2 ],
			[ 'palette' => 'true', 'bitdepth' => '2' ],
		];
		yield 'palette PNG of an unknown bit depth' => [
			ThumbroPNGHandler::class,
			[ 'colorType' => 'index-coloured', 'bitDepth' => 0 ],
			[ 'palette' => 'true', 'bitdepth' => '8' ],
		];
		$lossless = [ 'lossless' => 'true' ];
		yield 'lossless WebP' => [ ThumbroWebPHandler::class, [ 'compression' => 'lossless' ], $lossless ];
		yield 'lossy WebP' => [
			ThumbroWebPHandler::class,
			[ 'compression' => 'lossy' ],
			[ 'Q' => '95', 'smart_subsample' => 'true' ],
		];
		yield 'WebP of unknown compression stays lossless' => [ ThumbroWebPHandler::class, [], $lossless ];
		yield 'GIF' => [ ThumbroGIFHandler::class, [ 'frameCount' => 1 ], [ 'reuse' => 'true' ] ];
	}

	public function testFailureBecomesATransformError(): void {
		$rotator = $this->createMock( Rotator::class );
		$rotator->method( 'rotate' )->willReturn( "boom\nError code: 1" );
		$this->setService( 'Thumbro.Rotator', $rotator );

		$error = ( new ThumbroPNGHandler() )->rotate( $this->file( [] ), self::PARAMS );

		$this->assertInstanceOf( MediaTransformError::class, $error );
		$this->assertSame( 'thumbnail_error', $error->getMsg()->getKey() );
		$this->assertStringContainsString( 'boom', $error->toText() );
	}
}
