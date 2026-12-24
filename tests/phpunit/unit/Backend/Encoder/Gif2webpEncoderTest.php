<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Backend\Encoder;

use MediaWiki\Extension\Thumbro\Backend\Encoder\EncodeInput;
use MediaWiki\Extension\Thumbro\Backend\Encoder\Gif2webpEncoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Backend\Encoder\Gif2webpEncoder
 * @covers \MediaWiki\Extension\Thumbro\Backend\Encoder\EncodeInput
 */
class Gif2webpEncoderTest extends MediaWikiUnitTestCase {

	private function shell( bool $canRun = true ): BoxedShell {
		$shell = $this->createMock( BoxedShell::class );
		$shell->method( 'canRun' )->willReturn( $canRun );
		return $shell;
	}

	public function testPlanEncodeProducesCorrectArgv(): void {
		$enc = new Gif2webpEncoder( '/usr/bin/gif2webp', $this->shell() );
		$cmd = $enc->planEncode(
			EncodeInput::fromResized( 'resized.gif' ),
			'thumbnail.webp',
			[ 'mixed' => '', 'q' => '80', 'm' => '4' ]
		);

		$this->assertSame(
			[ '/usr/bin/gif2webp', '-mixed', '-q', '80', '-m', '4', 'resized.gif', '-o', 'thumbnail.webp' ],
			$cmd->toArgv()
		);
	}

	public function testCapabilities(): void {
		$enc = new Gif2webpEncoder( '/usr/bin/gif2webp', $this->shell() );

		$this->assertSame( 'gif2webp', $enc->name() );
		$this->assertSame( OutputFormat::Webp, $enc->outputFormat() );
		$this->assertTrue( $enc->requiresResizedInput() );
		$this->assertSame( 'gif', $enc->intermediateFormat() );
		$this->assertTrue( $enc->supportsAnimation() );
		$this->assertTrue( $enc->supportsAlpha() );
	}

	public function testIsAvailableWhenBinaryCanRun(): void {
		$this->assertTrue( ( new Gif2webpEncoder( '/usr/bin/gif2webp', $this->shell( true ) ) )->isAvailable() );
		$this->assertFalse( ( new Gif2webpEncoder( '/usr/bin/gif2webp', $this->shell( false ) ) )->isAvailable() );
	}
}
