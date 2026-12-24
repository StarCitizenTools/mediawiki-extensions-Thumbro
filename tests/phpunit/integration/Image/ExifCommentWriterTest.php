<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Image;

use MediaWiki\Extension\Thumbro\Image\ExifCommentWriter;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWikiIntegrationTestCase;
use Shellbox\Command\BoxedCommand;
use Shellbox\Command\BoxedExecutor;

/**
 * Drives the writer with stub tools, so that it needs no exiv2.
 *
 * @covers \MediaWiki\Extension\Thumbro\Image\ExifCommentWriter
 * @group Thumbro
 */
class ExifCommentWriterTest extends MediaWikiIntegrationTestCase {

	private function writeWithStub( string $body ): string {
		$stub = $this->getNewTempFile();
		file_put_contents( $stub, "#!/bin/sh\n$body" );
		chmod( $stub, 0755 );
		$thumbnail = $this->getNewTempFile();
		file_put_contents( $thumbnail, 'image;' );

		( new ExifCommentWriter( $stub, $this->getServiceContainer()->get( 'Thumbro.BoxedShell' ) ) )
			->write( $thumbnail, "it's a comment" );
		return file_get_contents( $thumbnail );
	}

	public function testEditsThumbnailInPlace(): void {
		$this->assertSame(
			"image;mo -c it's a comment",
			$this->writeWithStub( 'printf "%s %s %s" "$1" "$2" "$3" >> "$4"' )
		);
	}

	public function testFailureKeepsThumbnail(): void {
		$this->assertSame( 'image;', $this->writeWithStub( 'echo broken > "$4"; exit 1' ) );
	}

	public function testInterruptedCopyKeepsThumbnail(): void {
		$thumbnail = $this->getNewTempFile();
		file_put_contents( $thumbnail, 'image;' );
		$shell = $this->createMock( BoxedShell::class );
		$shell->method( 'createCommand' )
			->willReturn( new BoxedCommand( $this->createMock( BoxedExecutor::class ) ) );
		$shell->method( 'execute' )->willReturnCallback( static function () use ( $thumbnail ) {
			file_put_contents( "$thumbnail.edited", 'im' );
			return null;
		} );

		( new ExifCommentWriter( '/usr/bin/exiv2', $shell ) )->write( $thumbnail, 'comment' );

		$this->assertStringEqualsFile( $thumbnail, 'image;' );
		$this->assertFileDoesNotExist( "$thumbnail.edited" );
	}
}
