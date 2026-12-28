<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Image;

use MediaWiki\Extension\Thumbro\Backend\CommandPlan;
use MediaWiki\Extension\Thumbro\Image\Rotator;
use MediaWiki\Extension\Thumbro\Shell\ShellCommand;
use MediaWiki\Extension\Thumbro\Tests\StubToolTestTrait;
use MediaWiki\Extension\Thumbro\Tests\VipsHeaderProbeTestTrait;
use MediaWiki\Shell\Shell;
use MediaWikiIntegrationTestCase;

/**
 * Running the plans and handling their failures is CommandPlanRunner's, and tested there.
 *
 * @covers \MediaWiki\Extension\Thumbro\Image\Rotator
 * @group Thumbro
 */
class RotatorTest extends MediaWikiIntegrationTestCase {
	use StubToolTestTrait;
	use VipsHeaderProbeTestTrait;

	/**
	 * Each image in it shows red, blue, lime and yellow quarters, left to right and top to bottom,
	 * once its EXIF orientation is applied.
	 */
	private const string DATA = __DIR__ . '/../../data/rotate/';

	/** The displayed corners: top left, top right, bottom left, bottom right. */
	private const array CORNERS = [
		90 => [ 'lime', 'red', 'yellow', 'blue' ],
		180 => [ 'yellow', 'lime', 'blue', 'red' ],
		270 => [ 'blue', 'yellow', 'red', 'lime' ],
	];

	/** A vips stand-in that writes "libvips" to the output of every command, less its options. */
	private function stubVips(): string {
		return $this->stubTool( 'out=$(printf %s "$3" | sed "s/\\[.*//"); echo libvips > "$out"' );
	}

	/** A jpegtran stand-in, called as: -copy all -optimize -perfect -rotate N -outfile OUT source */
	private function stubJpegtran(): string {
		return $this->stubTool( 'echo jpegtran > "$8"' );
	}

	private function rotator( string $vips, string $jpegtran = '' ): Rotator {
		return new Rotator(
			$vips, $jpegtran, $this->shell(), $this->getServiceContainer()->get( 'Thumbro.CommandPlanRunner' )
		);
	}

	/** @return string[][] */
	private static function argvs( CommandPlan $plan ): array {
		return array_map( static fn ( ShellCommand $command ): array => $command->toArgv(), $plan->getCommands() );
	}

	/** @dataProvider provideJpegtranAngles */
	public function testJpegtranTurnsMirroredOrientationsTheOtherWay(
		int $orientation, int $degrees, string $expected
	): void {
		$this->assertSame(
			[ [
				'sh', '-c', '"$@"; status=$?; [ $status -eq 0 ] || [ $status -eq 2 ]', 'jpegtran',
				'jpegtran', '-copy', 'all', '-optimize', '-perfect', '-rotate', $expected,
				'-outfile', 'out.jpg', 'source',
			] ],
			self::argvs( $this->rotator( 'vips', 'jpegtran' )->planJpegtran( $degrees, $orientation, 'out.jpg' ) )
		);
	}

	public static function provideJpegtranAngles(): iterable {
		yield 'upright' => [ 1, 90, '90' ];
		yield 'rotated' => [ 6, 90, '90' ];
		yield 'rotated by 180' => [ 3, 270, '270' ];
		yield 'mirrored' => [ 2, 90, '270' ];
		yield 'flipped' => [ 4, 180, '180' ];
		yield 'transposed' => [ 5, 90, '270' ];
		yield 'transversed' => [ 7, 270, '90' ];
	}

	/** @dataProvider provideLibvipsPlans */
	public function testLibvipsPlan( string $format, array $expected ): void {
		$this->assertSame(
			$expected,
			self::argvs( $this->rotator( 'vips' )->planLibvips( $format, 90, [ 'k' => 'v' ], "out.$format" ) )
		);
	}

	public static function provideLibvipsPlans(): iterable {
		yield 'JPEG applies the orientation as it loads' => [ 'jpg', [
			[ 'vips', 'rot', 'source[autorotate=true]', 'out.jpg[k=v]', 'd90' ],
		] ];
		yield 'GIF has no orientation' => [ 'gif', [
			[ 'vips', 'rot', 'source', 'out.gif[k=v]', 'd90' ],
		] ];
		yield 'PNG applies the orientation first' => [ 'png', [
			[ 'vips', 'autorot', 'source', 'upright.png[compression=1]' ],
			[ 'vips', 'rot', 'upright.png', 'out.png[k=v]', 'd90' ],
		] ];
		yield 'WebP applies the orientation first' => [ 'webp', [
			[ 'vips', 'autorot', 'source', 'upright.png[compression=1]' ],
			[ 'vips', 'rot', 'upright.png', 'out.webp[k=v]', 'd90' ],
		] ];
	}

	/** Runs for real, with stand-in tools from here on. */
	public function testJpegtranRotatesJpegs(): void {
		$dst = $this->getNewTempDirectory() . '/out.jpg';
		$error = $this->rotator( $this->stubVips(), $this->stubJpegtran() )->rotate( __FILE__, $dst, 90, [] );
		$this->assertNull( $error );
		$this->assertStringEqualsFile( $dst, "jpegtran\n" );
	}

	/** jpegtran exits with 2 when it only warned. */
	public function testJpegtranWarningsAreNotFailures(): void {
		$dst = $this->getNewTempDirectory() . '/out.jpg';
		$jpegtran = $this->stubTool( 'echo jpegtran > "$8"; echo "Corrupt JPEG data"; exit 2' );
		$this->assertNull( $this->rotator( $this->stubVips(), $jpegtran )->rotate( __FILE__, $dst, 90, [] ) );
		$this->assertStringEqualsFile( $dst, "jpegtran\n" );
	}

	public function testLibvipsRotatesWhatJpegtranCannot(): void {
		$dst = $this->getNewTempDirectory() . '/out.jpeg';
		$jpegtran = $this->stubTool( 'echo partial > "$8"; echo "transformation is not perfect"; exit 1' );
		$this->assertNull( $this->rotator( $this->stubVips(), $jpegtran )->rotate( __FILE__, $dst, 90, [] ) );
		$this->assertStringEqualsFile( $dst, "libvips\n" );
	}

	public function testJpegtranOnlyRotatesJpegs(): void {
		$dst = $this->getNewTempDirectory() . '/out.png';
		$rotator = $this->rotator( $this->stubVips(), $this->stubJpegtran() );
		$this->assertNull( $rotator->rotate( __FILE__, $dst, 90, [] ) );
		$this->assertStringEqualsFile( $dst, "libvips\n" );
	}

	public function testMissingVipsIsReported(): void {
		$dst = $this->getNewTempDirectory() . '/out.png';
		$this->assertSame(
			'The vips command of libvips is not available.',
			$this->rotator( '/nonexistent-thumbro-dir/vips' )->rotate( __FILE__, $dst, 90, [] )
		);
		$this->assertFileDoesNotExist( $dst );
	}

	/**
	 * Runs the real tools.
	 *
	 * @dataProvider provideRealRotations
	 */
	public function testRotatesTheDisplayedImage(
		string $fixture, int $degrees, bool $jpegtran, array $saveOptions
	): void {
		$dst = $this->getNewTempDirectory() . '/out.' . pathinfo( $fixture, PATHINFO_EXTENSION );
		$rotator = $this->rotator( $this->bin( 'vips' ), $jpegtran ? $this->bin( 'jpegtran' ) : '' );

		$this->assertNull( $rotator->rotate( self::DATA . $fixture, $dst, $degrees, $saveOptions ) );
		$this->assertSame( self::CORNERS[$degrees], $this->displayedCorners( $dst ) );
	}

	public static function provideRealRotations(): iterable {
		$jpeg = [ 'Q' => '95', 'optimize_coding' => 'true' ];
		foreach ( [ 90, 180, 270 ] as $degrees ) {
			yield "rotated JPEG by $degrees, jpegtran" => [ 'jpeg-o6.jpg', $degrees, true, $jpeg ];
			yield "mirrored JPEG by $degrees, jpegtran" => [ 'jpeg-o5.jpg', $degrees, true, $jpeg ];
		}
		// libvips gets the angle as it is, so one is enough.
		yield 'rotated JPEG, libvips' => [ 'jpeg-o6.jpg', 90, false, $jpeg ];
		yield 'mirrored JPEG, libvips' => [ 'jpeg-o5.jpg', 90, false, $jpeg ];
		yield 'JPEG that jpegtran cannot rotate perfectly' => [ 'jpeg-odd.jpg', 90, true, $jpeg ];
		yield 'rotated PNG' => [ 'png-o6.png', 90, false, [] ];
		yield 'palette PNG' => [ 'png-palette.png', 90, false, [ 'palette' => 'true', 'bitdepth' => '2' ] ];
		yield 'rotated lossless WebP' => [ 'webp-lossless-o6.webp', 90, false, [ 'lossless' => 'true' ] ];
		yield 'lossy WebP' => [ 'webp-lossy.webp', 90, false, [ 'Q' => '95', 'smart_subsample' => 'true' ] ];
		yield 'GIF' => [ 'static.gif', 90, false, [ 'reuse' => 'true' ] ];
	}

	/**
	 * jpegtran keeps the orientation tag. libvips applies the orientation, so the tag must go.
	 * Both keep the rest of the metadata.
	 *
	 * @dataProvider provideJpegMetadata
	 */
	public function testJpegMetadata( bool $jpegtran, bool $keepsOrientation ): void {
		$dst = $this->getNewTempDirectory() . '/out.jpg';
		$rotator = $this->rotator( $this->bin( 'vips' ), $jpegtran ? $this->bin( 'jpegtran' ) : '' );
		$vipsheader = $this->bin( 'vipsheader' );

		$this->assertNull( $rotator->rotate( self::DATA . 'jpeg-o6.jpg', $dst, 90, [] ) );
		$this->assertSame( $keepsOrientation, $this->header( $vipsheader, $dst, 'orientation' ) === '6' );
		$this->assertStringStartsWith( 'TestCam', $this->header( $vipsheader, $dst, 'exif-ifd0-Make' ) );
	}

	public static function provideJpegMetadata(): iterable {
		yield 'jpegtran' => [ true, true ];
		yield 'libvips' => [ false, false ];
	}

	/** Real jpegtran, warning about bytes between two markers. */
	public function testJpegtranRotatesAJpegItWarnsAbout(): void {
		$data = file_get_contents( self::DATA . 'jpeg-o6.jpg' );
		$src = $this->getNewTempFile();
		$marker = strpos( $data, "\xFF\xDB" );
		file_put_contents( $src, substr( $data, 0, $marker ) . "\x00\x00\x00" . substr( $data, $marker ) );
		$dst = $this->getNewTempDirectory() . '/out.jpg';
		$rotator = $this->rotator( $this->bin( 'vips' ), $this->bin( 'jpegtran' ) );

		$this->assertNull( $rotator->rotate( $src, $dst, 90, [] ) );
		// libvips would have dropped the tag
		$this->assertSame( '6', $this->header( $this->bin( 'vipsheader' ), $dst, 'orientation' ) );
		$this->assertSame( self::CORNERS[90], $this->displayedCorners( $dst ) );
	}

	public function testPalettePngStaysAPalettePng(): void {
		$dst = $this->getNewTempDirectory() . '/out.png';
		$rotator = $this->rotator( $this->bin( 'vips' ) );

		$this->assertNull( $rotator->rotate(
			self::DATA . 'png-palette.png', $dst, 90, [ 'palette' => 'true', 'bitdepth' => '2' ]
		) );
		// The IHDR chunk's bit depth and colour type: 2 bits, indexed colour
		$this->assertSame( [ 2, 3 ], array_map( 'ord', str_split( substr( file_get_contents( $dst ), 24, 2 ) ) ) );
	}

	public function testLosslessWebpStaysLossless(): void {
		$dst = $this->getNewTempDirectory() . '/out.webp';
		$rotator = $this->rotator( $this->bin( 'vips' ) );

		$this->assertNull(
			$rotator->rotate( self::DATA . 'webp-lossless-o6.webp', $dst, 90, [ 'lossless' => 'true' ] )
		);
		$this->assertStringContainsString( 'VP8L', file_get_contents( $dst ) );
	}

	/** A field of the image's header, as vipsheader shows it. */
	private function header( string $vipsheader, string $path, string $field ): string {
		return $this->exec( $vipsheader, '-f', $field, $path );
	}

	/** The colours of the corners of the image, once its EXIF orientation is applied. */
	private function displayedCorners( string $path ): array {
		$vips = $this->bin( 'vips' );
		$vipsheader = $this->bin( 'vipsheader' );
		$upright = $this->getNewTempDirectory() . '/upright.png';
		$this->exec( $vips, 'autorot', $path, $upright );
		$right = (string)( (int)$this->header( $vipsheader, $upright, 'width' ) - 5 );
		$bottom = (string)( (int)$this->header( $vipsheader, $upright, 'height' ) - 5 );
		return array_map(
			fn ( array $point ): string => self::colourName( $this->exec( $vips, 'getpoint', $upright, ...$point ) ),
			[ [ '4', '4' ], [ $right, '4' ], [ '4', $bottom ], [ $right, $bottom ] ]
		);
	}

	private static function colourName( string $point ): string {
		[ $red, $green, $blue ] = array_map( 'intval', preg_split( '/\s+/', $point ) ) + [ 0, 0, 0 ];
		return match ( true ) {
			$red > 128 && $green > 128 && $blue < 128 => 'yellow',
			$red > 128 && $green < 128 && $blue < 128 => 'red',
			$red < 128 && $green > 128 && $blue < 128 => 'lime',
			$red < 128 && $green < 128 && $blue > 128 => 'blue',
			default => $point,
		};
	}

	private function exec( string ...$argv ): string {
		// phpcs:ignore MediaWiki.Usage.ForbiddenFunctions.shell_exec
		return trim( (string)shell_exec( Shell::escape( ...$argv ) . ' 2>&1' ) );
	}
}
