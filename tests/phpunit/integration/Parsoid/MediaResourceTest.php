<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Parsoid;

use MediaWiki\Extension\Thumbro\Parsoid\MediaResource;
use MediaWikiIntegrationTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Parsoid\MediaResource
 * @group Thumbro
 */
class MediaResourceTest extends MediaWikiIntegrationTestCase {

	public static function provideFileResources(): array {
		return [
			'relative, as Parsoid emits it' => [ './File:Foo_bar.png', 'Foo_bar.png' ],
			'percent-encoded' => [ './File:Caf%C3%A9_%3F.jpg', 'Café_?.jpg' ],
			// MW 1.43–1.45 expand `resource` in ExtractBody before ParserOutputPostCacheTransform.
			'protocol-relative, expanded by ExtractBody' => [ '//example.org/wiki/File:Foo.png', 'Foo.png' ],
			'absolute' => [ 'https://example.org/File:Foo.png', 'Foo.png' ],
			'comma in the name' => [ './File:A,_B.png', 'A,_B.png' ],
		];
	}

	/**
	 * @dataProvider provideFileResources
	 */
	public function testResolvesFileTitle( string $resource, string $dbKey ): void {
		$title = MediaResource::fileTitle( $resource );

		$this->assertNotNull( $title );
		$this->assertSame( NS_FILE, $title->getNamespace() );
		$this->assertSame( $dbKey, $title->getDBkey() );
	}

	public static function provideNonFileResources(): array {
		return [
			'not in the File namespace' => [ './Main_Page' ],
			'empty' => [ '' ],
			'bare title, not a form Parsoid emits' => [ 'File:Foo.png' ],
			'trailing slash' => [ '//example.org/wiki/' ],
			'invalid title' => [ './File:' ],
		];
	}

	/**
	 * @dataProvider provideNonFileResources
	 */
	public function testRejectsNonFileResources( string $resource ): void {
		$this->assertNull( MediaResource::fileTitle( $resource ) );
	}
}
