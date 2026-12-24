<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Image;

use MediaWiki\Extension\Thumbro\Shell\BoxedShell;

/**
 * Alpha detection via libvips's vipsheader (which properly parses GIF transparency).
 *
 * Replaces the static Transparency helper; the vipsthumbnail binary is injected so the
 * sibling vipsheader can be located next to it.
 */
class VipsHeaderAlphaDetector implements AlphaDetector {

	public function __construct(
		private readonly string $vipsthumbnailCommand,
		private readonly BoxedShell $shell,
	) {
	}

	/**
	 * @param string $srcPath Source file path.
	 * @return bool True if the image reports an alpha band (>= 4 bands). On any failure
	 *   (vipsheader missing / error) returns false — the safe default that keeps the file
	 *   on libvips.
	 */
	public function hasAlpha( string $srcPath ): bool {
		if ( !is_file( $srcPath ) ) {
			return false;
		}
		// vipsheader ships alongside vipsthumbnail, so look for it in the same directory.
		// This handles a renamed or wrapped vipsthumbnail (where substituting the binary
		// name in the path would not), as long as vipsheader is its sibling.
		$vipsheader = dirname( $this->vipsthumbnailCommand ) . '/vipsheader';
		if ( !$this->shell->canRun( $vipsheader ) ) {
			wfDebug( "[Extension:Thumbro] vipsheader not found next to {$this->vipsthumbnailCommand}; "
				. 'treating the image as opaque.' );
			return false;
		}
		// Every image reports a band count, so unlike the orientation probe this should not
		// fail in practice — but when it does, it is handled here rather than by MediaWiki's
		// global stderr logging, which would raise it to an ERROR on the exec channel (#104).
		$result = $this->shell->execute(
			$this->shell->createCommand( 'thumbro-vipsheader' )
				->params( $vipsheader, '-f', 'bands', 'source' )
				->inputFileFromFile( 'source', $srcPath )
				->logStderr( false )
		);
		if ( $result === null ) {
			return false;
		}
		// Logged whenever stderr is non-empty rather than only on a non-zero exit, matching the
		// condition the suppressed ERROR was keyed on. {@see VipsHeaderOrientationDetector}.
		$stderr = trim( $result->getStderr() );
		if ( $stderr !== '' ) {
			wfDebug( "[Extension:Thumbro] vipsheader -f bands exited {$result->getExitCode()}"
				. " for $srcPath: $stderr" );
		}
		if ( $result->getExitCode() !== 0 ) {
			return false;
		}
		return (int)trim( $result->getStdout() ) >= 4;
	}
}
