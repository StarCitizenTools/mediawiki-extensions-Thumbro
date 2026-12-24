<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Options;

use MediaWiki\Config\HashConfig;
use MediaWiki\Extension\Thumbro\Backend\Encoder\Encoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Options\OutputFormatResolver;
use MediaWikiUnitTestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * @covers \MediaWiki\Extension\Thumbro\Options\OutputFormatResolver
 * @covers \MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat
 */
class OutputFormatResolverTest extends MediaWikiUnitTestCase {

	/**
	 * @param array<string,string[]> $formats $wgThumbroFormats
	 * @param OutputFormat[] $encodable The formats that have an encoder
	 * @param LoggerInterface|null $logger
	 */
	private function resolver(
		array $formats,
		array $encodable = [ OutputFormat::Avif, OutputFormat::Webp ],
		?LoggerInterface $logger = null
	): OutputFormatResolver {
		$encoders = [];
		foreach ( $encodable as $format ) {
			$encoder = $this->createMock( Encoder::class );
			$encoder->method( 'outputFormat' )->willReturn( $format );
			$encoders["test-{$format->value}"] = $encoder;
		}
		return new OutputFormatResolver(
			new HashConfig( [ 'ThumbroFormats' => $formats ] ), $encoders, $logger ?? new NullLogger()
		);
	}

	public function testMimeWithoutItsOwnListUsesDefault(): void {
		$resolver = $this->resolver( [ 'default' => [ 'webp' ], 'image/jpeg' => [ 'avif' ] ] );
		$this->assertSame( [ OutputFormat::Webp ], $resolver->formatsFor( 'image/png' ) );
		$this->assertSame( [ OutputFormat::Avif ], $resolver->formatsFor( 'image/jpeg' ) );
	}

	public function testOrderIsKeptAndTheLastFormatIsTheFallback(): void {
		$resolver = $this->resolver( [ 'default' => [ 'avif', 'webp' ] ] );
		$this->assertSame( [ OutputFormat::Avif, OutputFormat::Webp ], $resolver->formatsFor( 'image/jpeg' ) );
		$this->assertSame( OutputFormat::Webp, $resolver->fallbackFormat( 'image/jpeg' ) );
	}

	public function testMissingDefaultMeansWebp(): void {
		$this->assertSame( OutputFormat::Webp, $this->resolver( [] )->fallbackFormat( 'image/jpeg' ) );
	}

	/**
	 * @dataProvider provideMistakes
	 * @param mixed $names The configured list
	 * @param OutputFormat[] $encodable
	 * @param OutputFormat[] $expected
	 * @param string $level The log level the mistake is reported at
	 */
	public function testMistakesAreLoggedOnceAndNeverThrow(
		mixed $names, array $encodable, array $expected, string $level
	): void {
		$logger = $this->createMock( LoggerInterface::class );
		$logger->expects( $this->once() )->method( $level );
		$resolver = $this->resolver( [ 'default' => $names ], $encodable, $logger );

		$this->assertSame( $expected, $resolver->formatsFor( 'image/jpeg' ) );
		$this->assertSame( end( $expected ), $resolver->fallbackFormat( 'image/jpeg' ) );
	}

	public static function provideMistakes(): array {
		$webp = [ OutputFormat::Webp ];
		$both = [ OutputFormat::Avif, OutputFormat::Webp ];
		return [
			'preferred format without an encoder' => [ [ 'avif', 'webp' ], $webp, $webp, 'warning' ],
			'preferred format misspelled' => [ [ 'avfi', 'webp' ], $both, $webp, 'warning' ],
			'preferred format not a string' => [ [ 1, 'webp' ], $both, $webp, 'warning' ],
			'fallback misspelled: AVIF must not become the fallback' => [ [ 'avif', 'wepb' ], $both, $both, 'error' ],
			'fallback without an encoder' => [ [ 'avif' ], $webp, $webp, 'error' ],
			'empty list' => [ [], $both, $webp, 'error' ],
		];
	}

	public function testRepeatedFormatIsListedOnce(): void {
		$resolver = $this->resolver( [ 'default' => [ 'webp', 'webp' ] ] );
		$this->assertSame( [ OutputFormat::Webp ], $resolver->formatsFor( 'image/jpeg' ) );
	}

	public function testSingleNameIsAcceptedInPlaceOfAList(): void {
		$resolver = $this->resolver( [ 'default' => 'avif' ] );
		$this->assertSame( [ OutputFormat::Avif ], $resolver->formatsFor( 'image/jpeg' ) );
	}

	/** @dataProvider providePaths */
	public function testFromPath( string $path, ?OutputFormat $expected ): void {
		$this->assertSame( $expected, OutputFormat::fromPath( $path ) );
	}

	public static function providePaths(): array {
		return [
			[ '/tmp/transform_1.webp', OutputFormat::Webp ],
			[ '/tmp/250px-Foo.jpg.avif', OutputFormat::Avif ],
			[ '/tmp/transform_1.jpg', null ],
			[ '/tmp/transform_1', null ],
		];
	}
}
