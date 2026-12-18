<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Linker;

use MediaWiki\Extension\Thumbro\Linker\PictureSource;
use MediaWikiUnitTestCase;

/**
 * Both <picture> paths (ThumbroThumbnailImage::toHtml() for the legacy parser and
 * ParsoidPictureWrapper for Parsoid read views) build their <source> elements here, so this
 * pins the shape both parsers emit.
 *
 * @covers \MediaWiki\Extension\Thumbro\Linker\PictureSource
 */
class PictureSourceTest extends MediaWikiUnitTestCase {

	public function testInitialSourceCarriesTheSrcAsItsOneXCandidate(): void {
		$this->assertSame(
			[ [ 'srcset' => '/t/200px-A.png.webp, /t/400px-A.png.webp 2x' ] ],
			PictureSource::initialSources( '/t/200px-A.png.webp', '/t/400px-A.png.webp 2x' )
		);
	}

	public function testNoSrcsetMeansNoInitialSource(): void {
		$this->assertSame( [], PictureSource::initialSources( '/t/A.png', null ) );
	}

	public function testSourceWithoutSrcsetIsDropped(): void {
		$this->assertNull( PictureSource::attributes( [ 'srcset' => '' ], 200, 100 ) );
		$this->assertNull( PictureSource::attributes( [ 'type' => 'image/avif' ], 200, 100 ) );
	}

	public function testAttributeOrderAndOptionalAttributes(): void {
		$this->assertSame(
			[
				'srcset' => '/a.avif',
				'type' => 'image/avif',
				'sizes' => '50vw',
				'media' => '(min-width: 600px)',
			],
			PictureSource::attributes( [
				'media' => '(min-width: 600px)',
				'sizes' => '50vw',
				'type' => 'image/avif',
				'srcset' => '/a.avif',
			], 200, 100 )
		);
	}

	/**
	 * width/height on a <source> only make sense when they differ from the img's; matching
	 * values are left off, as toHtml() always has.
	 */
	public function testDimensionsOnlyWhenTheyDifferFromTheImg(): void {
		$this->assertSame(
			[ 'srcset' => '/a.webp' ],
			PictureSource::attributes( [ 'srcset' => '/a.webp', 'width' => 200, 'height' => 100 ], 200, 100 )
		);
		$this->assertSame(
			[ 'srcset' => '/a.webp', 'width' => 300, 'height' => 150 ],
			PictureSource::attributes( [ 'srcset' => '/a.webp', 'width' => 300, 'height' => 150 ], 200, 100 )
		);
	}

	public function testDimensionsAreDroppedWhenTheImgHasNone(): void {
		$this->assertSame(
			[ 'srcset' => '/a.webp' ],
			PictureSource::attributes( [ 'srcset' => '/a.webp', 'width' => 300, 'height' => 150 ], null, null )
		);
	}
}
