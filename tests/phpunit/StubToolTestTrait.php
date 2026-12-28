<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests;

/**
 * Stand-ins for the image tools, for tests that run commands for real without them.
 */
trait StubToolTestTrait {

	/** An executable that stands in for an image tool by running the shell script $body. */
	private function stubTool( string $body ): string {
		$path = $this->getNewTempFile();
		file_put_contents( $path, "#!/bin/sh\n$body" );
		chmod( $path, 0755 );
		return $path;
	}
}
