<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Backend\Encoder;

use MediaWiki\Extension\Thumbro\Backend\Encoder\EncodeInput;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsWebpEncoder;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Backend\Encoder\VipsWebpEncoder
 * @covers \MediaWiki\Extension\Thumbro\Backend\Encoder\EncodeInput
 */
class VipsWebpEncoderTest extends MediaWikiUnitTestCase {

	public function testPlanEncodeWithLoadAndEncodeOptions(): void {
		$enc = new VipsWebpEncoder( '/usr/bin/vipsthumbnail' );
		$input = EncodeInput::fromSource( 'source', '250x166', [ 'n' => '-1' ] );
		$cmd = $enc->planEncode( $input, 'thumbnail.webp', [ 'Q' => '80' ] );

		$this->assertSame(
			[ '/usr/bin/vipsthumbnail', 'source[n=-1]', '--size=250x166', '-o', 'thumbnail.webp[Q=80]' ],
			$cmd->toArgv()
		);
	}

	public function testPlanEncodeWithNoOptions(): void {
		$enc = new VipsWebpEncoder( '/usr/bin/vipsthumbnail' );
		$input = EncodeInput::fromSource( 'source', '250x166', [] );
		$cmd = $enc->planEncode( $input, 'thumbnail.webp', [] );

		$this->assertSame(
			[ '/usr/bin/vipsthumbnail', 'source', '--size=250x166', '-o', 'thumbnail.webp' ],
			$cmd->toArgv()
		);
	}

	public function testCapabilities(): void {
		$enc = new VipsWebpEncoder( '/usr/bin/vipsthumbnail' );

		$this->assertSame( 'vips-webp', $enc->name() );
		$this->assertSame( OutputFormat::Webp, $enc->outputFormat() );
		$this->assertFalse( $enc->requiresResizedInput() );
		$this->assertNull( $enc->intermediateFormat() );
		$this->assertTrue( $enc->supportsAnimation() );
		$this->assertTrue( $enc->supportsAlpha() );
	}

	public function testIsAlwaysAvailable(): void {
		// vips is Thumbro's core scaler; it is never gated, even for a bogus binary path.
		$this->assertTrue( ( new VipsWebpEncoder( '/usr/bin/vipsthumbnail' ) )->isAvailable() );
		$this->assertTrue( ( new VipsWebpEncoder( '/no/such/vipsthumbnail' ) )->isAvailable() );
	}
}
