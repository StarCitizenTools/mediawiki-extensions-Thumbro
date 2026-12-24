<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Backend\Encoder;

use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifSupport;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWiki\Extension\Thumbro\Tests\VipsHeaderProbeTestTrait;
use MediaWikiIntegrationTestCase;
use Shellbox\Command\BoxedCommand;
use Shellbox\Command\BoxedExecutor;
use Wikimedia\ObjectCache\HashBagOStuff;

/**
 * Runs the probe against stand-in vipsthumbnail scripts, so it does not depend on what the
 * installed libvips supports.
 *
 * @covers \MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifSupport
 * @group Thumbro
 */
class VipsAvifSupportTest extends MediaWikiIntegrationTestCase {
	use VipsHeaderProbeTestTrait;

	/** A script that logs each run and then runs $body, where $out is the output path. */
	private function command( string $body ): string {
		$path = $this->getNewTempFile();
		file_put_contents( $path, "#!/bin/sh\necho run >> '$path.log'\nfor out; do :; done\n$body\n" );
		chmod( $path, 0755 );
		return $path;
	}

	private function support( string $command, HashBagOStuff $cache ): VipsAvifSupport {
		return new VipsAvifSupport( $command, $this->shell(), $cache );
	}

	/** @dataProvider provideCommands */
	public function testIsSupported( string $body, bool $expected ): void {
		$command = $this->command( $body );
		$cache = new HashBagOStuff();

		$this->assertSame( $expected, $this->support( $command, $cache )->isSupported() );
		$this->assertSame( $expected, $this->support( $command, $cache )->isSupported(), 'from the cache' );
		$this->assertSame( "run\n", file_get_contents( "$command.log" ), 'probed once' );
		unlink( "$command.log" );
	}

	public static function provideCommands(): array {
		return [
			'writes AVIF' => [ 'printf "\\000\\000\\000\\034ftypavif" > "$out"', true ],
			'fails, as libvips does without an AV1 encoder' => [ 'exit 255', false ],
			'succeeds but writes another codec' => [ 'printf "\\000\\000\\000\\034ftypheic" > "$out"', false ],
			'succeeds but writes nothing' => [ ':', false ],
		];
	}

	/** The probe image must be one that libvips still reads under Thumbro's restrictions. */
	public function testLibvipsCanReadTheProbeImage(): void {
		$vipsthumbnail = $this->bin( 'vipsthumbnail' );
		$command = $this->command( "'$vipsthumbnail' probe.png --size=16x16 -o read.png && "
			. 'printf "\\000\\000\\000\\034ftypavif" > "$out"' );

		$this->assertTrue( $this->support( $command, new HashBagOStuff() )->isSupported() );
		unlink( "$command.log" );
	}

	public function testUnreachableShellIsUnsupportedButNotRemembered(): void {
		$shell = $this->createMock( BoxedShell::class );
		$shell->method( 'canRun' )->willReturn( true );
		$shell->method( 'createCommand' )
			->willReturn( new BoxedCommand( $this->createMock( BoxedExecutor::class ) ) );
		$shell->expects( $this->exactly( 2 ) )->method( 'execute' )->willReturn( null );

		$cache = new HashBagOStuff();
		$this->assertFalse( ( new VipsAvifSupport( '/vips', $shell, $cache ) )->isSupported() );
		$this->assertFalse( ( new VipsAvifSupport( '/vips', $shell, $cache ) )->isSupported(), 'asked again' );
	}

	public function testMissingBinaryIsUnsupported(): void {
		$this->assertFalse( $this->support( '/no/such/vipsthumbnail', new HashBagOStuff() )->isSupported() );
		$this->assertFalse( $this->support( '', new HashBagOStuff() )->isSupported() );
	}
}
