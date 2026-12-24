<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Backend\Encoder;

use MediaWiki\Extension\Thumbro\Backend\Encoder\CwebpEncoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\EncodeInput;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Backend\Encoder\CwebpEncoder
 */
class CwebpEncoderTest extends MediaWikiUnitTestCase {

	private function shell( bool $canRun = true ): BoxedShell {
		$shell = $this->createMock( BoxedShell::class );
		$shell->method( 'canRun' )->willReturn( $canRun );
		return $shell;
	}

	public function testCapabilities(): void {
		$enc = new CwebpEncoder( '/usr/bin/cwebp', $this->shell() );
		$this->assertSame( 'cwebp', $enc->name() );
		$this->assertSame( OutputFormat::Webp, $enc->outputFormat() );
		$this->assertTrue( $enc->requiresResizedInput() );
		$this->assertSame( 'png', $enc->intermediateFormat() );
		$this->assertFalse( $enc->supportsAnimation() );
		$this->assertTrue( $enc->supportsAlpha() );
	}

	public function testIsAvailable(): void {
		$this->assertTrue( ( new CwebpEncoder( '/usr/bin/cwebp', $this->shell( true ) ) )->isAvailable() );
		$this->assertFalse( ( new CwebpEncoder( '/usr/bin/cwebp', $this->shell( false ) ) )->isAvailable() );
	}

	public function testPlanEncodeBuildsCwebpArgv(): void {
		$enc = new CwebpEncoder( '/usr/bin/cwebp', $this->shell() );
		$cmd = $enc->planEncode(
			EncodeInput::fromResized( 'resized.png' ), 'thumbnail.webp', [ 'q' => '80', 'm' => '6' ]
		);
		$this->assertSame(
			[ '/usr/bin/cwebp', '-q', '80', '-m', '6', 'resized.png', '-o', 'thumbnail.webp' ],
			$cmd->toArgv()
		);
	}
}
