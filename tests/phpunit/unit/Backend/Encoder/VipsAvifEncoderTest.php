<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Backend\Encoder;

use MediaWiki\Extension\Thumbro\Backend\Encoder\EncodeInput;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifEncoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifSupport;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifEncoder
 * @covers \MediaWiki\Extension\Thumbro\Backend\Encoder\VipsEncoder
 */
class VipsAvifEncoderTest extends MediaWikiUnitTestCase {

	private function encoder( bool $supported = true ): VipsAvifEncoder {
		$support = $this->createMock( VipsAvifSupport::class );
		$support->method( 'isSupported' )->willReturn( $supported );
		return new VipsAvifEncoder( '/usr/bin/vipsthumbnail', $support );
	}

	public function testPlanEncode(): void {
		$cmd = $this->encoder()->planEncode(
			EncodeInput::fromSource( 'source', '250x166', [] ),
			'thumbnail.avif',
			[ 'Q' => '60', 'effort' => '4' ]
		);

		$this->assertSame(
			[ '/usr/bin/vipsthumbnail', 'source', '--size=250x166', '-o', 'thumbnail.avif[Q=60,effort=4]' ],
			$cmd->toArgv()
		);
	}

	public function testCapabilities(): void {
		$enc = $this->encoder();

		$this->assertSame( 'vips-avif', $enc->name() );
		$this->assertSame( OutputFormat::Avif, $enc->outputFormat() );
		$this->assertFalse( $enc->requiresResizedInput() );
		$this->assertNull( $enc->intermediateFormat() );
		$this->assertFalse( $enc->supportsAnimation() );
		$this->assertTrue( $enc->supportsAlpha() );
	}

	public function testIsAvailableOnlyWhenLibvipsCanWriteAvif(): void {
		$this->assertTrue( $this->encoder( true )->isAvailable() );
		$this->assertFalse( $this->encoder( false )->isAvailable() );
	}
}
