<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests;

use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifEncoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifSupport;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsWebpEncoder;

/**
 * Turns on AVIF for a test without needing a libvips that can write it.
 *
 * @require-extends \MediaWikiIntegrationTestCase
 */
trait AvifSupportTestTrait {

	private function enableAvif( array $formats = [ 'default' => [ 'avif', 'webp' ] ] ): void {
		$this->overrideConfigValue( 'ThumbroFormats', $formats );
		$support = $this->createMock( VipsAvifSupport::class );
		$support->method( 'isSupported' )->willReturn( true );
		$this->setService( 'Thumbro.Encoders', static fn () => [
			'vips-webp' => new VipsWebpEncoder( '/usr/bin/vipsthumbnail' ),
			'vips-avif' => new VipsAvifEncoder( '/usr/bin/vipsthumbnail', $support ),
		] );
	}
}
