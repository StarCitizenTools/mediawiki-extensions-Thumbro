<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Backend;

use MediaWiki\Extension\Thumbro\Backend\BackendRequest;
use MediaWiki\Extension\Thumbro\Backend\CommandPlan;
use MediaWiki\Extension\Thumbro\Backend\CommandPlanRunner;
use MediaWiki\Extension\Thumbro\Image\ExifCommentWriter;
use MediaWiki\Extension\Thumbro\Options\TransformOptions;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWiki\Extension\Thumbro\Shell\ShellCommand;
use MediaWiki\Extension\Thumbro\ThumbroThumbnailImage;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\MediaTransformError;
use MediaWiki\Media\TransformationalImageHandler;
use MediaWikiIntegrationTestCase;
use Shellbox\Command\BoxedCommand;
use Shellbox\Command\BoxedExecutor;
use Shellbox\Command\BoxedResult;
use Shellbox\Command\OutputFileToFile;

/**
 * @covers \MediaWiki\Extension\Thumbro\Backend\CommandPlanRunner
 * @group Thumbro
 */
class CommandPlanRunnerTest extends MediaWikiIntegrationTestCase {

	private function request(
		TransformationalImageHandler $handler,
		bool $setComment = false,
		string $comment = '',
		string $srcPath = '/src.gif',
		string $dstPath = '/out.webp'
	): BackendRequest {
		return new BackendRequest(
			$handler,
			$this->createMock( File::class ),
			[
				'srcPath' => $srcPath,
				'dstPath' => $dstPath,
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

	private function plan( string $command = '/bin/x' ): CommandPlan {
		return CommandPlan::of( new ShellCommand( $command, [], CommandPlan::SOURCE, 'thumbnail.webp' ) );
	}

	/** A shell whose commands all end with $result, without running anything. */
	private function shell( ?BoxedResult $result ): BoxedShell {
		$shell = $this->createMock( BoxedShell::class );
		$shell->method( 'createCommand' )
			->willReturn( new BoxedCommand( $this->createMock( BoxedExecutor::class ) ) );
		$shell->method( 'execute' )->willReturn( $result );
		return $shell;
	}

	private function result( int $exitCode, string $output = '', bool $thumbnail = false ): BoxedResult {
		$result = ( new BoxedResult() )->exitCode( $exitCode )->stdout( $output );
		if ( $thumbnail ) {
			$result->addOutputFile( 'thumbnail.webp', new OutputFileToFile( '/out.webp' ) );
		}
		return $result;
	}

	/** An executable that stands in for an image tool. */
	private function stubTool( string $body ): string {
		$path = $this->getNewTempFile();
		file_put_contents( $path, "#!/bin/sh\n$body" );
		chmod( $path, 0755 );
		return $path;
	}

	public function testEmptyPlanReturnsTrueAndLeavesMtoUntouched(): void {
		$runner = new CommandPlanRunner(
			$this->createMock( BoxedShell::class ),
			$this->createMock( ExifCommentWriter::class )
		);
		$mto = null;
		$result = $runner->run( CommandPlan::empty(), $this->request( $this->createMock(
			TransformationalImageHandler::class
		) ), $mto );

		$this->assertTrue( $result );
		$this->assertNull( $mto );
	}

	/** @dataProvider provideFailures */
	public function testFailureSetsErrorAndReturnsFalse( ?array $result, string $expectedError ): void {
		$errorMto = $this->createMock( MediaTransformError::class );
		$handler = $this->createMock( TransformationalImageHandler::class );
		$handler->expects( $this->once() )->method( 'getMediaTransformError' )
			->with( $this->anything(), $this->stringContains( $expectedError ) )
			->willReturn( $errorMto );

		$runner = new CommandPlanRunner(
			$this->shell( $result === null ? null : $this->result( ...$result ) ),
			$this->createMock( ExifCommentWriter::class )
		);
		$mto = null;

		$this->assertFalse( $runner->run( $this->plan(), $this->request( $handler ), $mto ) );
		$this->assertSame( $errorMto, $mto );
	}

	public static function provideFailures(): iterable {
		yield 'command fails' => [ [ 1, 'boom' ], "boom\nError code: 1" ];
		yield 'command succeeds without a thumbnail' => [ [ 0 ], 'No thumbnail was produced' ];
		yield 'command cannot be run' => [ null, 'could not be run' ];
	}

	/** Runs for real: a failing tool's partial output must not reach the destination. */
	public function testPartialThumbnailOfFailedCommandIsDiscarded(): void {
		$handler = $this->createMock( TransformationalImageHandler::class );
		$handler->method( 'getMediaTransformError' )
			->willReturn( $this->createMock( MediaTransformError::class ) );
		$src = $this->getNewTempFile();
		$dst = $this->getNewTempFile();
		file_put_contents( $dst, 'untouched' );

		$runner = $this->getServiceContainer()->get( 'Thumbro.CommandPlanRunner' );
		$mto = null;
		$runner->run(
			$this->plan( $this->stubTool( 'echo partial > "$3"; exit 3' ) ),
			$this->request( $handler, false, '', $src, $dst ),
			$mto
		);

		$this->assertInstanceOf( MediaTransformError::class, $mto );
		$this->assertStringEqualsFile( $dst, 'untouched' );
	}

	/** Runs for real: both tools share one box, and errors of the first are reported. */
	public function testTwoCommandsRunInOneBox(): void {
		$copy = $this->stubTool( 'cat "$1" > "$3"' );
		$src = $this->getNewTempFile();
		$dst = $this->getNewTempFile();
		file_put_contents( $src, 'pixels' );
		$last = new ShellCommand( $copy, [], 'middle', 'thumbnail.webp' );
		$runner = $this->getServiceContainer()->get( 'Thumbro.CommandPlanRunner' );

		$mto = null;
		$runner->run(
			CommandPlan::of( new ShellCommand( $copy, [], CommandPlan::SOURCE, 'middle' ), $last ),
			$this->request( $this->createMock( TransformationalImageHandler::class ), false, '', $src, $dst ),
			$mto
		);
		$this->assertInstanceOf( ThumbroThumbnailImage::class, $mto );
		$this->assertStringEqualsFile( $dst, 'pixels' );

		$handler = $this->createMock( TransformationalImageHandler::class );
		$handler->expects( $this->once() )->method( 'getMediaTransformError' )
			->with( $this->anything(), "bad resize\n\nError code: 4" )
			->willReturn( $this->createMock( MediaTransformError::class ) );
		$fail = $this->stubTool( 'echo bad resize >&2; exit 4' );
		$runner->run(
			CommandPlan::of( new ShellCommand( $fail, [], CommandPlan::SOURCE, 'middle' ), $last ),
			$this->request( $handler, false, '', $src, $dst ),
			$mto
		);
	}

	/** Runs for real: a thumbnail in another format is collected under that format's name. */
	public function testOutputIsNamedAfterTheDestinationFormat(): void {
		$src = $this->getNewTempFile();
		$dst = $this->getNewTempDirectory() . '/out.avif';
		file_put_contents( $src, 'pixels' );

		$mto = null;
		$this->getServiceContainer()->get( 'Thumbro.CommandPlanRunner' )->run(
			CommandPlan::of( new ShellCommand(
				$this->stubTool( 'cat "$1" > "$3"' ), [], CommandPlan::SOURCE, 'thumbnail.avif'
			) ),
			$this->request( $this->createMock( TransformationalImageHandler::class ), false, '', $src, $dst ),
			$mto
		);

		$this->assertInstanceOf( ThumbroThumbnailImage::class, $mto );
		$this->assertStringEqualsFile( $dst, 'pixels' );
	}

	public function testSuccessBuildsThumbnailAndReturnsFalse(): void {
		$exif = $this->createMock( ExifCommentWriter::class );
		$exif->expects( $this->never() )->method( 'write' );

		$runner = new CommandPlanRunner( $this->shell( $this->result( 0, '', true ) ), $exif );
		$mto = null;
		$result = $runner->run(
			$this->plan(),
			$this->request( $this->createMock( TransformationalImageHandler::class ) ),
			$mto
		);

		$this->assertFalse( $result );
		$this->assertInstanceOf( ThumbroThumbnailImage::class, $mto );
	}

	public function testSuccessWithCommentWritesExif(): void {
		$exif = $this->createMock( ExifCommentWriter::class );
		$exif->expects( $this->once() )->method( 'write' )->with( '/out.webp', 'a caption' );

		$runner = new CommandPlanRunner( $this->shell( $this->result( 0, '', true ) ), $exif );
		$mto = null;
		$runner->run(
			$this->plan(),
			$this->request( $this->createMock( TransformationalImageHandler::class ), true, 'a caption' ),
			$mto
		);
	}

	public function testSetCommentWithoutCommentDoesNotWriteExif(): void {
		$exif = $this->createMock( ExifCommentWriter::class );
		$exif->expects( $this->never() )->method( 'write' );

		$runner = new CommandPlanRunner( $this->shell( $this->result( 0, '', true ) ), $exif );
		$mto = null;
		$runner->run(
			$this->plan(),
			$this->request( $this->createMock( TransformationalImageHandler::class ), true, '' ),
			$mto
		);
	}

	/**
	 * Runs for real: a two-step plan must raise no PHP warnings, which error handlers see even
	 * when they are suppressed, and must leave only a complete thumbnail behind.
	 *
	 * @dataProvider provideTwoStepPlans
	 */
	public function testTwoStepPlanCleansUp(
		string $resizeScript, string $encodeScript, ?string $expectedOutput
	): void {
		$dir = $this->getNewTempDirectory();
		$srcPath = "$dir/src.gif";
		$dstPath = "$dir/out.webp";
		file_put_contents( $srcPath, 'image' );

		$handler = $this->createMock( TransformationalImageHandler::class );
		$handler->method( 'getMediaTransformError' )
			->willReturn( $this->createMock( MediaTransformError::class ) );
		$runner = $this->getServiceContainer()->get( 'Thumbro.CommandPlanRunner' );
		$plan = CommandPlan::of(
			new ShellCommand( $this->stubTool( $resizeScript ), [], CommandPlan::SOURCE, 'resized.gif' ),
			new ShellCommand( $this->stubTool( $encodeScript ), [], 'resized.gif', 'thumbnail.webp' )
		);

		$errors = [];
		set_error_handler( static function ( int $level, string $message ) use ( &$errors ): bool {
			$errors[] = $message;
			return true;
		} );
		try {
			$mto = null;
			$runner->run( $plan, $this->request( $handler, false, '', $srcPath, $dstPath ), $mto );
		} finally {
			restore_error_handler();
		}

		$this->assertSame( [], $errors );
		$this->assertInstanceOf(
			$expectedOutput === null ? MediaTransformError::class : ThumbroThumbnailImage::class,
			$mto
		);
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
}
