<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Bench;

use MediaWiki\Extension\Thumbro\Bench\Contenders\ThumbroAvif;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Bench\Contenders\ThumbroAvif
 */
class ThumbroAvifTest extends MediaWikiUnitTestCase {

	/** Read from extension.json, so the benchmark measures what production would write. */
	public function testAppliesToTypesWithAnAvifEntry(): void {
		$contender = new ThumbroAvif();

		$this->assertTrue( $contender->applies( 'image/jpeg' ) );
		$this->assertTrue( $contender->applies( 'image/webp' ) );
		$this->assertFalse( $contender->applies( 'image/png' ) );
		$this->assertFalse( $contender->applies( 'image/gif' ) );
	}

	public function testAvifOptionsSkipsOtherEncoders(): void {
		$block = [ 'encode' => [
			[ 'encoder' => 'vips-webp', 'options' => [ 'Q' => '80' ] ],
			[ 'encoder' => 'vips-avif', 'options' => [ 'Q' => '60', 'effort' => '4' ] ],
		] ];

		$this->assertSame( [ 'Q' => '60', 'effort' => '4' ], ThumbroAvif::avifOptions( $block ) );
		$this->assertNull( ThumbroAvif::avifOptions( [ 'encode' => [ $block['encode'][0] ] ] ) );
	}
}
