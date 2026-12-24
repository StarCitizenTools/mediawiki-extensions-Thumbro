<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Options;

use MediaWiki\Config\HashConfig;
use MediaWiki\Extension\Thumbro\Backend\Encoder\Encoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifEncoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifSupport;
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
	 * @param array|null $options $wgThumbroOptions; by default JPEG has a WebP and an AVIF encoder
	 * @param bool $avifAvailable Whether the AVIF encoder's tool works
	 */
	private function resolver(
		array $formats,
		array $encodable = [ OutputFormat::Avif, OutputFormat::Webp ],
		?LoggerInterface $logger = null,
		?array $options = null,
		bool $avifAvailable = true
	): OutputFormatResolver {
		$encoders = [];
		foreach ( $encodable as $format ) {
			$encoder = $this->createMock( Encoder::class );
			$encoder->method( 'outputFormat' )->willReturn( $format );
			$encoder->method( 'isAvailable' )->willReturn( $format !== OutputFormat::Avif || $avifAvailable );
			$encoders["test-{$format->value}"] = $encoder;
		}
		return new OutputFormatResolver(
			new HashConfig( [
				'ThumbroFormats' => $formats,
				'ThumbroOptions' => $options ?? [
					'image/jpeg' => self::block( [ 'encoder' => 'test-webp' ], [ 'encoder' => 'test-avif' ] ),
				],
			] ),
			$encoders,
			$logger ?? new NullLogger()
		);
	}

	private static function block( array ...$encode ): array {
		return [ 'enabled' => true, 'encode' => $encode ];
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
		$logger->expects( $this->once() )->method( 'log' )->with( $level );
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

	public function testFormatTheServerCannotWriteIsSkippedWithAWarning(): void {
		$logger = $this->createMock( LoggerInterface::class );
		$logger->expects( $this->once() )->method( 'warning' );
		$resolver = $this->resolver(
			[ 'default' => [ 'avif' ] ], [ OutputFormat::Avif, OutputFormat::Webp ], $logger, null, false
		);
		$this->assertSame( [ OutputFormat::Webp ], $resolver->formatsFor( 'image/jpeg' ) );
	}

	/**
	 * @dataProvider provideOptionsLimitingAvif
	 * @param array $options The image/jpeg block
	 * @param bool $asPreferred Whether AVIF can still be a preferred format
	 */
	public function testFallbackMustSuitEveryFileOfTheType( array $options, bool $asPreferred ): void {
		$logger = $this->createMock( LoggerInterface::class );
		$logger->expects( $this->never() )->method( 'warning' );
		$logger->expects( $this->never() )->method( 'log' );
		$both = [ OutputFormat::Avif, OutputFormat::Webp ];

		$avifOnly = $this->resolver( [ 'default' => [ 'avif' ] ], $both, $logger, [ 'image/jpeg' => $options ] );
		$this->assertSame( OutputFormat::Webp, $avifOnly->fallbackFormat( 'image/jpeg' ) );

		$withWebp = $this->resolver(
			[ 'default' => [ 'avif', 'webp' ] ], $both, $logger, [ 'image/jpeg' => $options ]
		);
		$this->assertSame( $asPreferred ? $both : [ OutputFormat::Webp ], $withWebp->formatsFor( 'image/jpeg' ) );
	}

	public static function provideOptionsLimitingAvif(): array {
		$avif = [ 'encoder' => 'test-avif' ];
		return [
			'guarded entry' => [ self::block( $avif + [ 'when' => [ 'animated' => false ] ] ), true ],
			'area limit' => [ self::block( $avif ) + [ 'maxArea' => 100 ], true ],
			'no entry' => [ self::block( [ 'encoder' => 'test-webp' ] ), false ],
			'disabled' => [ [ 'enabled' => false ] + self::block( $avif ), false ],
			'no block' => [ [], false ],
		];
	}

	/** Pins which types the shipped encode lists let the plain URL be AVIF for. */
	public function testShippedOptions(): void {
		$options = json_decode(
			file_get_contents( __DIR__ . '/../../../../extension.json' ), true
		)['config']['ThumbroOptions']['value'];
		$support = $this->createMock( VipsAvifSupport::class );
		$support->method( 'isSupported' )->willReturn( true );
		$resolver = new OutputFormatResolver(
			new HashConfig( [
				'ThumbroFormats' => [ 'default' => [ 'avif' ], 'image/webp' => [ 'avif', 'webp' ] ],
				'ThumbroOptions' => $options,
			] ),
			[ 'vips-avif' => new VipsAvifEncoder( '/vipsthumbnail', $support ) ],
			new NullLogger()
		);

		$this->assertSame( OutputFormat::Avif, $resolver->fallbackFormat( 'image/jpeg' ) );
		$this->assertSame( OutputFormat::Webp, $resolver->fallbackFormat( 'image/gif' ) );
		$this->assertSame( OutputFormat::Avif, $resolver->fallbackFormat( 'image/png' ) );
		$this->assertSame(
			[ OutputFormat::Avif, OutputFormat::Webp ], $resolver->formatsFor( 'image/webp' )
		);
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
