<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Bench;

use MediaWiki\Extension\Thumbro\Bench\Contenders\ThumbroAvif;
use MediaWiki\Extension\Thumbro\Bench\ToolLocator;
use MediaWikiUnitTestCase;
use ReflectionProperty;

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

	public function testMissingToolIsReportedNotThrown(): void {
		$cache = new ReflectionProperty( ToolLocator::class, 'cache' );
		$original = $cache->getValue();
		$cache->setValue( null, [ 'vipsthumbnail' => null ] );
		try {
			$result = ( new ThumbroAvif() )->run( '/photo.jpg', 'image/jpeg', 100, '/tmp' );
		} finally {
			$cache->setValue( null, $original );
		}

		$this->assertFalse( $result->available );
		$this->assertSame( 'vipsthumbnail not found', $result->error );
	}
}
