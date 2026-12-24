<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Backend\Resize;

use MediaWiki\Extension\Thumbro\Backend\Resize\VipsResizer;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Backend\Resize\VipsResizer
 * @covers \MediaWiki\Extension\Thumbro\Backend\VipsOptionSuffix
 */
class VipsResizerTest extends MediaWikiUnitTestCase {

	public function testPlanResizeWithLoadOptions(): void {
		$resizer = new VipsResizer( '/usr/bin/vipsthumbnail' );
		$cmd = $resizer->planResize( 'source', [ 'n' => '-1' ], '250x250', 'resized.gif' );

		$this->assertSame(
			[ '/usr/bin/vipsthumbnail', 'source[n=-1]', '--size=250x250', '-o', 'resized.gif' ],
			$cmd->toArgv()
		);
	}

	public function testPlanResizeWithEmptyLoadOptions(): void {
		$resizer = new VipsResizer( '/usr/bin/vipsthumbnail' );
		$cmd = $resizer->planResize( 'source', [], '250x250', 'resized.gif' );

		$this->assertSame( 'source', $cmd->toArgv()[1], 'no suffix appended when loadOptions is empty' );
	}
}
