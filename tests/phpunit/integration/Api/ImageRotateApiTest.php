<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Api;

use MediaWiki\Extension\Thumbro\Tests\VipsHeaderProbeTestTrait;
use MediaWiki\MainConfigNames;
use MediaWiki\Tests\Api\ApiTestCase;

/**
 * action=imagerotate on files that Thumbro handles, with the real image tools.
 *
 * @see https://github.com/StarCitizenTools/mediawiki-extensions-Thumbro/issues/141
 * @covers \MediaWiki\Extension\Thumbro\MediaHandlers\ThumbroHandlerTrait
 * @group Database
 * @group medium
 * @group Thumbro
 */
class ImageRotateApiTest extends ApiTestCase {
	use VipsHeaderProbeTestTrait;

	private const string DATA = __DIR__ . '/../../data/rotate/';

	/**
	 * @dataProvider provideFiles
	 */
	public function testRotatesTheFile( string $fixture, bool $jpegtran ): void {
		$this->overrideConfigValues( [
			'ThumbroLibraries' => [
				'libvips' => [ 'vips' => $this->bin( 'vips' ), 'vipsthumbnail' => $this->bin( 'vipsthumbnail' ) ],
			],
			MainConfigNames::JpegTran => $jpegtran ? $this->bin( 'jpegtran' ) : '',
			MainConfigNames::EnableUploads => true,
		] );
		// The file backend outlives the test's database, so each run needs names of its own.
		$name = 'Thumbro_rotate_' . wfRandomString( 8 ) . '_' . $fixture;
		$repo = $this->getServiceContainer()->getRepoGroup()->getLocalRepo();
		$copy = $this->getNewTempFile();
		copy( self::DATA . $fixture, $copy );
		$status = $repo->newFile( $name )->upload(
			$copy, 'test', 'test', 0, false, false, $this->getTestSysop()->getAuthority()
		);
		$this->assertStatusGood( $status );

		[ $result ] = $this->doApiRequestWithToken( [
			'action' => 'imagerotate',
			'titles' => "File:$name",
			'rotation' => '90',
		] );

		$this->assertSame( 'Success', $result['imagerotate'][0]['result'], json_encode( $result ) );
		$file = $repo->findFile( $name, [ 'latest' => true ] );
		// Shown 48x32 before
		$this->assertSame( [ 32, 48 ], [ $file->getWidth(), $file->getHeight() ] );
		$this->assertCount( 1, $file->getHistory(), 'The rotated file is a new version' );
	}

	public static function provideFiles(): iterable {
		yield 'JPEG, jpegtran' => [ 'jpeg-o6.jpg', true ];
		yield 'JPEG, libvips' => [ 'jpeg-o6.jpg', false ];
		yield 'PNG' => [ 'png-palette.png', false ];
		yield 'WebP' => [ 'webp-lossy.webp', false ];
		yield 'GIF' => [ 'static.gif', false ];
	}
}
