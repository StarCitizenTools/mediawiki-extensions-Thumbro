<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Backend;

use MediaWiki\Extension\Thumbro\Backend\BackendRequest;
use MediaWiki\Extension\Thumbro\Backend\CommandPlan;
use MediaWiki\Extension\Thumbro\Backend\CommandPlanRunner;
use MediaWiki\Extension\Thumbro\Image\ExifCommentWriter;
use MediaWiki\Extension\Thumbro\Options\TransformOptions;
use MediaWiki\Extension\Thumbro\Shell\ShellCommand;
use MediaWiki\Extension\Thumbro\Shell\ShellCommandFactory;
use MediaWiki\Extension\Thumbro\ThumbroThumbnailImage;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\MediaTransformError;
use MediaWiki\Media\TransformationalImageHandler;
use MediaWikiIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Backend\CommandPlanRunner
 * @covers \MediaWiki\Extension\Thumbro\Shell\ShellCommand
 * @group Thumbro
 */
class CommandPlanRunnerTest extends MediaWikiIntegrationTestCase {

	private function request(
		TransformationalImageHandler $handler,
		bool $setComment = false,
		string $comment = ''
	): BackendRequest {
		return new BackendRequest(
			$handler,
			$this->createMock( File::class ),
			[
				'srcPath' => '/src.gif',
				'dstPath' => '/out.webp',
				'dstUrl' => '/w/thumb/out.webp',
				'clientWidth' => 84,
				'clientHeight' => 120,
				'physicalWidth' => 84,
				'physicalHeight' => 120,
				'comment' => $comment,
			],
			new TransformOptions( [], [ [ 'encoder' => 'vips-webp' ] ], $setComment )
		);
	}

	private function command( int $exit, string $err = '' ): ShellCommand {
		$command = $this->createMock( ShellCommand::class );
		$command->method( 'execute' )->willReturn( $exit );
		$command->method( 'getErrorString' )->willReturn( $err );
		return $command;
	}

	public function testEmptyPlanReturnsTrueAndLeavesMtoUntouched(): void {
		$runner = new CommandPlanRunner( $this->createMock( ExifCommentWriter::class ) );
		$mto = null;
		$result = $runner->run( CommandPlan::empty(), $this->request( $this->createMock(
			TransformationalImageHandler::class
		) ), $mto );

		$this->assertTrue( $result );
		$this->assertNull( $mto );
	}

	public function testFailingCommandSetsErrorAndReturnsFalse(): void {
		$errorMto = $this->createMock( MediaTransformError::class );
		$handler = $this->createMock( TransformationalImageHandler::class );
		$handler->method( 'getMediaTransformError' )->willReturn( $errorMto );

		$runner = new CommandPlanRunner( $this->createMock( ExifCommentWriter::class ) );
		$mto = null;
		$result = $runner->run(
			CommandPlan::of( $this->command( 1, 'boom' ) ),
			$this->request( $handler ),
			$mto
		);

		$this->assertFalse( $result );
		$this->assertSame( $errorMto, $mto );
	}

	public function testSuccessBuildsThumbnailAndReturnsFalse(): void {
		$exif = $this->createMock( ExifCommentWriter::class );
		$exif->expects( $this->never() )->method( 'write' );

		$runner = new CommandPlanRunner( $exif );
		$mto = null;
		$result = $runner->run(
			CommandPlan::of( $this->command( 0 ) ),
			$this->request( $this->createMock( TransformationalImageHandler::class ) ),
			$mto
		);

		$this->assertFalse( $result );
		$this->assertInstanceOf( ThumbroThumbnailImage::class, $mto );
	}

	public function testSuccessWithCommentWritesExif(): void {
		$exif = $this->createMock( ExifCommentWriter::class );
		$exif->expects( $this->once() )->method( 'write' )->with( '/out.webp', 'a caption' );

		$runner = new CommandPlanRunner( $exif );
		$mto = null;
		$runner->run(
			CommandPlan::of( $this->command( 0 ) ),
			$this->request( $this->createMock( TransformationalImageHandler::class ), true, 'a caption' ),
			$mto
		);
	}

	public function testSetCommentWithoutCommentDoesNotWriteExif(): void {
		$exif = $this->createMock( ExifCommentWriter::class );
		$exif->expects( $this->never() )->method( 'write' );

		$runner = new CommandPlanRunner( $exif );
		$mto = null;
		$runner->run(
			CommandPlan::of( $this->command( 0 ) ),
			$this->request( $this->createMock( TransformationalImageHandler::class ), true, '' ),
			$mto
		);
	}

	/**
	 * The intermediate file must outlive the first command, then be deleted exactly once: a second
	 * attempt raises an unlink() warning, which error handlers see even when it is suppressed.
	 *
	 * @dataProvider provideTwoStepPlans
	 */
	public function testIntermediateFileIsDeletedOnce(
		string $resizeScript, string $encodeScript, ?string $expectedOutput
	): void {
		$dir = $this->getNewTempDirectory();
		$srcPath = "$dir/src.gif";
		$dstPath = "$dir/out.webp";
		file_put_contents( $srcPath, 'image' );

		$handler = $this->createMock( TransformationalImageHandler::class );
		$handler->method( 'getMediaTransformError' )
			->willReturn( $this->createMock( MediaTransformError::class ) );
		$runner = new CommandPlanRunner( $this->createMock( ExifCommentWriter::class ) );
		$factory = new ShellCommandFactory( $this->getServiceContainer()->getTempFSFileFactory() );
		$intermediatePath = '';

		// Like EncodePipeline, hand the runner the only reference to the commands.
		$plan = function () use (
			$factory, $dir, $srcPath, $dstPath, $resizeScript, $encodeScript, &$intermediatePath
		): CommandPlan {
			$resize = $factory->create( 'resize', $this->writeScript( "$dir/resize", $resizeScript ), [] );
			$resize->setIO( $srcPath, 'gif', ShellCommand::TEMP_OUTPUT );
			$intermediatePath = $resize->getOutput();
			$encode = $factory->create( 'encode', $this->writeScript( "$dir/encode", $encodeScript ), [] );
			$encode->setIO( $resize, $dstPath );
			return CommandPlan::of( $resize, $encode );
		};

		$errors = [];
		set_error_handler( static function ( int $level, string $message ) use ( &$errors ): bool {
			$errors[] = $message;
			return true;
		} );
		try {
			$mto = null;
			$runner->run( $plan(), $this->request( $handler ), $mto );
		} finally {
			restore_error_handler();
		}

		$this->assertSame( [], $errors );
		$this->assertInstanceOf(
			$expectedOutput === null ? MediaTransformError::class : ThumbroThumbnailImage::class,
			$mto
		);
		$this->assertFileDoesNotExist( $intermediatePath );
		if ( $expectedOutput === null ) {
			$this->assertFileDoesNotExist( $dstPath );
		} else {
			$this->assertStringEqualsFile( $dstPath, $expectedOutput );
		}
	}

	public static function provideTwoStepPlans(): iterable {
		// Called as: <script> <input> -o <output>
		$copy = 'cp "$1" "$3"';
		$fail = 'echo partial > "$3"; exit 1';
		yield 'both commands succeed' => [ $copy, $copy, 'image' ];
		yield 'first command fails' => [ $fail, $copy, null ];
		yield 'second command fails' => [ $copy, $fail, null ];
	}

	private function writeScript( string $path, string $body ): string {
		file_put_contents( $path, "#!/bin/sh\n$body\n" );
		chmod( $path, 0755 );
		return $path;
	}
}
