<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Version;

use MediaWiki\Extension\Thumbro\Shell\BoxedShell;

/**
 * Reports the libwebp version via the configured gif2webp binary.
 *
 * gif2webp ships as part of libwebp and has no independent version; `gif2webp -version`
 * reports the libwebp library version, so this is surfaced as "libwebp" on Special:Version.
 */
class LibwebpVersionProvider implements SoftwareVersionProvider {

	public function __construct(
		private readonly string $gif2webpCommand,
		private readonly BoxedShell $shell,
	) {
	}

	public function getLabel(): string {
		return '[https://developers.google.com/speed/webp libwebp]';
	}

	public function getVersion(): ?string {
		if ( !$this->shell->canRun( $this->gif2webpCommand ) ) {
			return null;
		}
		$result = $this->shell->execute(
			$this->shell->createCommand( 'thumbro-version' )->params( $this->gif2webpCommand, '-version' )
		);
		if ( $result === null || $result->getExitCode() !== 0 ) {
			return null;
		}
		// gif2webp -version prints e.g. "WebP Encoder version: 1.2.4" (the libwebp version) on line 1.
		$line = trim( strtok( $result->getStdout(), "\n" ) ?: '' );
		if ( preg_match( '/(\d+\.\d+\.\d+)/', $line, $matches ) ) {
			return $matches[1];
		}
		return null;
	}
}
