<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend;

use MediaWiki\Extension\Thumbro\Image\ExifCommentWriter;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWiki\Extension\Thumbro\ThumbroThumbnailImage;
use MediaWiki\Media\MediaTransformOutput;

/**
 * Executes the {@see CommandPlan} produced by the {@see EncodePipeline} as one boxed command,
 * surfaces failures as a transform error, optionally writes an EXIF comment, and constructs
 * the resulting thumbnail. This is the single home for the execute-and-finalise tail.
 */
class CommandPlanRunner {

	public function __construct(
		private readonly BoxedShell $shell,
		private readonly ExifCommentWriter $exifWriter,
	) {
	}

	/**
	 * @param CommandPlan $plan Commands to run.
	 * @param BackendRequest $request The originating request (file, params, options).
	 * @param MediaTransformOutput|null &$mto Set to the thumbnail on success or an error on failure.
	 * @return bool True when there was nothing to do (let core continue); false when Thumbro
	 *   handled the transform (success or error), matching the BitmapHandlerTransform contract.
	 */
	public function run( CommandPlan $plan, BackendRequest $request, ?MediaTransformOutput &$mto ): bool {
		if ( $plan->isEmpty() ) {
			return true;
		}

		$error = $this->execute( $plan, $request );
		if ( $error !== null ) {
			wfDebug( "[Extension:Thumbro] thumbnail command failed!\n$error" );
			$mto = $request->getHandler()->getMediaTransformError( $request->getParams(), $error );
			return false;
		}

		$options = $request->getOptions();
		if ( $options->setComment() && $request->hasComment() ) {
			$this->exifWriter->write( $request->dstPath(), $request->comment() );
		}

		$mto = new ThumbroThumbnailImage(
			$request->getFile(),
			$request->dstUrl(),
			$request->dstPath(),
			[
				'width' => $request->clientWidth(),
				'height' => $request->clientHeight(),
			]
		);

		return false;
	}

	/** @return string|null What went wrong, or null if the thumbnail was written. */
	private function execute( CommandPlan $plan, BackendRequest $request ): ?string {
		$output = CommandPlan::outputFor( $request->outputFormat() );
		$command = $this->shell->createCommand( 'thumbro-transform' )
			->unsafeParams( $plan->toCommandLine() )
			->inputFileFromFile( CommandPlan::SOURCE, $request->srcPath() )
			->includeStderr();
		// A failed command may leave a partial thumbnail, which must not reach the destination.
		$command->outputFile(
			$output,
			$command->newOutputFileToFile( $request->dstPath() )->requireExitCode( 0 )
		);

		$result = $this->shell->execute( $command );
		if ( $result === null ) {
			// The cause is logged, not shown: it can name internal hosts.
			return 'The image tools could not be run.';
		}
		if ( $result->getExitCode() !== 0 ) {
			return $result->getStdout() . "\nError code: " . $result->getExitCode();
		}
		if ( !$result->wasReceived( $output ) ) {
			return $result->getStdout() . "\nNo thumbnail was produced.";
		}
		return null;
	}
}
