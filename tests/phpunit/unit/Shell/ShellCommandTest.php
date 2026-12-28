<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Shell;

use MediaWiki\Extension\Thumbro\Shell\ShellCommand;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Shell\ShellCommand
 */
class ShellCommandTest extends MediaWikiUnitTestCase {

	public function testVipsStyle(): void {
		$cmd = new ShellCommand( '/usr/bin/vipsthumbnail', [ 'size' => '84x120' ], 'source[n=-1]', 'out.webp' );
		$this->assertSame(
			[ '/usr/bin/vipsthumbnail', 'source[n=-1]', '--size=84x120', '-o', 'out.webp' ],
			$cmd->toArgv()
		);
	}

	public function testLibwebpStyleFlagsAndPositionalInput(): void {
		$cmd = new ShellCommand(
			'/usr/bin/gif2webp', [ 'mixed' => '', 'q' => '80', 'm' => '4' ], 'resized.gif', 'out.webp', 'libwebp'
		);
		$this->assertSame(
			[ '/usr/bin/gif2webp', '-mixed', '-q', '80', '-m', '4', 'resized.gif', '-o', 'out.webp' ],
			$cmd->toArgv()
		);
	}

	public function testArgvIsPassedAsItIs(): void {
		$this->assertSame(
			[ '/usr/bin/vips', 'rot', 'source', 'out.png[k=v]', 'd90' ],
			ShellCommand::argv( '/usr/bin/vips', 'rot', 'source', 'out.png[k=v]', 'd90' )->toArgv()
		);
	}
}
