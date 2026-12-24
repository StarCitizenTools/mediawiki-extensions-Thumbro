<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Image;

use MediaWiki\Extension\Thumbro\Shell\BoxedShell;

/**
 * Writes an EXIF/IPTC comment onto a generated thumbnail using exiv2.
 *
 * Replaces Utils::setEXIFComment — the exiv2 binary is injected instead of read from the
 * $wgExiv2Command global.
 *
 * @todo handle errors such as the exiv2 binary not being available.
 */
class ExifCommentWriter {

	public function __construct(
		private readonly string $exiv2Command,
		private readonly BoxedShell $shell,
	) {
	}

	public function write( string $fileName, string $comment ): void {
		// exiv2 edits the file in place, so the same boxed file is both input and output.
		$command = $this->shell->createCommand( 'thumbro-exiv2' )
			->params( $this->exiv2Command, 'mo', '-c', $comment, 'thumbnail' )
			->inputFileFromFile( 'thumbnail', $fileName );
		// Replace the thumbnail only once the edited copy is complete, so that a failure of
		// exiv2, or of copying its result, leaves the thumbnail as it was.
		$edited = "$fileName.edited";
		$command->outputFile( 'thumbnail', $command->newOutputFileToFile( $edited )->requireExitCode( 0 ) );
		$result = $this->shell->execute( $command );
		if ( $result?->wasReceived( 'thumbnail' ) ) {
			rename( $edited, $fileName );
		} elseif ( is_file( $edited ) ) {
			unlink( $edited );
		}
	}
}
