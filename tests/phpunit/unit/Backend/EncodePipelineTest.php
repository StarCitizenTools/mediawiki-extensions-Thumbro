<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Backend;

use MediaWiki\Extension\Thumbro\Backend\BackendRequest;
use MediaWiki\Extension\Thumbro\Backend\CommandPlan;
use MediaWiki\Extension\Thumbro\Backend\CommandPlanRunner;
use MediaWiki\Extension\Thumbro\Backend\EncodePipeline;
use MediaWiki\Extension\Thumbro\Backend\Encoder\EncodeInput;
use MediaWiki\Extension\Thumbro\Backend\Encoder\Encoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\EncoderRouter;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Backend\Resize\Resizer;
use MediaWiki\Extension\Thumbro\Image\AlphaDetector;
use MediaWiki\Extension\Thumbro\Options\TransformOptions;
use MediaWiki\Extension\Thumbro\Shell\ShellCommand;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\TransformationalImageHandler;
use MediaWikiUnitTestCase;

/**
 * Unit tests for the resize→encode coordinator, driven entirely by injected fakes (a fake
 * Resizer + fake Encoders, the real EncoderRouter, a recording AlphaDetector). plan() is tested
 * directly; the CommandPlanRunner is only a constructor dependency for dispatch().
 *
 * @covers \MediaWiki\Extension\Thumbro\Backend\EncodePipeline
 */
class EncodePipelineTest extends MediaWikiUnitTestCase {

	private const int MAX_AREA = 1000;

	/**
	 * @param array<string,Encoder> $encoders
	 * @param AlphaDetector|null $alpha
	 */
	private function pipeline( array $encoders, ?AlphaDetector $alpha = null ): EncodePipeline {
		return new EncodePipeline(
			$encoders,
			$this->fakeResizer(),
			new EncoderRouter(),
			$alpha ?? $this->alphaDetector( false ),
			self::MAX_AREA,
			$this->createMock( CommandPlanRunner::class )
		);
	}

	private function request(
		array $encodeList,
		bool $animated,
		int $area,
		array $resizeOptions = [],
		string $dstPath = '/dst.webp'
	): BackendRequest {
		$handler = $this->createMock( TransformationalImageHandler::class );
		$handler->method( 'isAnimatedImage' )->willReturn( $animated );
		$handler->method( 'getImageArea' )->willReturn( $area );
		$params = [
			'srcPath' => '/src.gif',
			'dstPath' => $dstPath,
			'dstUrl' => 'http://x/dst.webp',
			'clientWidth' => 84,
			'clientHeight' => 84,
			'physicalWidth' => 84,
			'physicalHeight' => 84,
			'comment' => '',
		];
		return new BackendRequest(
			$handler,
			$this->createMock( File::class ),
			$params,
			new TransformOptions( $resizeOptions, $encodeList, false )
		);
	}

	private function alphaDetector( bool $hasAlpha ): AlphaDetector {
		return new class( $hasAlpha ) implements AlphaDetector {
			public int $calls = 0;

			public function __construct( private readonly bool $hasAlpha ) {
			}

			public function hasAlpha( string $srcPath ): bool {
				$this->calls++;
				return $this->hasAlpha;
			}
		};
	}

	private function fakeResizer(): Resizer {
		return new class() implements Resizer {
			public function planResize(
				string $source, array $loadOptions, string $physicalSize, string $output
			): ShellCommand {
				return new ShellCommand( '/usr/bin/vipsthumbnail', [ 'size' => $physicalSize ], $source, $output );
			}
		};
	}

	/** A fake Encoder recording the EncodeInput it received. */
	private function encoder(
		string $name,
		bool $available,
		bool $supportsAnimation,
		bool $requiresResizedInput,
		OutputFormat $format = OutputFormat::Webp
	): Encoder {
		return new class(
			$name, $available, $supportsAnimation, $requiresResizedInput, $format
		) implements Encoder {
			public ?EncodeInput $received = null;

			public function __construct(
				private readonly string $encName,
				private readonly bool $available,
				private readonly bool $supportsAnim,
				private readonly bool $requiresResized,
				private readonly OutputFormat $format
			) {
			}

			public function name(): string {
				return $this->encName;
			}

			public function outputFormat(): OutputFormat {
				return $this->format;
			}

			public function isAvailable(): bool {
				return $this->available;
			}

			public function supportsAnimation(): bool {
				return $this->supportsAnim;
			}

			public function supportsAlpha(): bool {
				return true;
			}

			public function requiresResizedInput(): bool {
				return $this->requiresResized;
			}

			public function intermediateFormat(): ?string {
				return $this->requiresResized ? 'gif' : null;
			}

			public function planEncode( EncodeInput $input, string $output, array $options ): ShellCommand {
				$this->received = $input;
				return new ShellCommand( '/usr/bin/enc', [], $input->path, $output );
			}
		};
	}

	public function testFusedEncoderProducesOneCommand(): void {
		$enc = $this->encoder( 'vips-webp', true, true, false );
		$pipeline = $this->pipeline( [ 'vips-webp' => $enc ] );
		$plan = $pipeline->plan( $this->request( [ [ 'encoder' => 'vips-webp' ] ], false, 500 ) );

		$this->assertCount( 1, $plan->getCommands() );
		$this->assertNotNull( $enc->received );
		$this->assertSame( CommandPlan::SOURCE, $enc->received->path, 'fused encoder reads from source' );
	}

	public function testTwoStepEncoderProducesResizeThenEncode(): void {
		$enc = $this->encoder( 'gif2webp', true, true, true );
		$pipeline = $this->pipeline( [ 'gif2webp' => $enc ] );
		$plan = $pipeline->plan( $this->request(
			[ [ 'encoder' => 'gif2webp', 'when' => [ 'animated' => true, 'underThreshold' => true ] ] ],
			true, 500
		) );

		$commands = $plan->getCommands();
		$this->assertCount( 2, $commands, 'resize + encode' );
		$this->assertNotNull( $enc->received );
		$this->assertSame(
			[ '/usr/bin/vipsthumbnail', CommandPlan::SOURCE, '--size=84x84', '-o', 'resized.gif' ],
			$commands[0]->toArgv()
		);
		$this->assertSame(
			[ '/usr/bin/enc', 'resized.gif', '-o', 'thumbnail.webp' ],
			$commands[1]->toArgv(),
			'the encode step consumes the resize output'
		);
	}

	public function testAnimatedUnderThresholdAddsNMinusOneLoadOption(): void {
		$enc = $this->encoder( 'vips-webp', true, true, false );
		$pipeline = $this->pipeline( [ 'vips-webp' => $enc ] );
		$pipeline->plan( $this->request(
			[ [ 'encoder' => 'vips-webp', 'when' => [ 'animated' => true, 'underThreshold' => true ] ] ],
			true, 500
		) );

		$this->assertNotNull( $enc->received );
		$this->assertSame( '-1', $enc->received->loadOptions['n'] ?? null, 'n=-1 prepended for animated source' );
	}

	public function testStaticSourceHasNoNLoadOption(): void {
		$enc = $this->encoder( 'vips-webp', true, true, false );
		$pipeline = $this->pipeline( [ 'vips-webp' => $enc ] );
		$pipeline->plan( $this->request( [ [ 'encoder' => 'vips-webp' ] ], false, 500 ) );

		$this->assertNotNull( $enc->received );
		$this->assertArrayNotHasKey( 'n', $enc->received->loadOptions, 'no n key for a static source' );
	}

	public function testUnavailableFirstChoiceIsSkipped(): void {
		// gif2webp is unavailable, so its transparent-animation entry is dropped and routing
		// falls through to the vips-webp catch-all.
		$gif2webp = $this->encoder( 'gif2webp', false, true, true );
		$vips = $this->encoder( 'vips-webp', true, true, false );
		$pipeline = $this->pipeline( [ 'gif2webp' => $gif2webp, 'vips-webp' => $vips ] );
		$plan = $pipeline->plan( $this->request( [
			[ 'encoder' => 'gif2webp', 'when' => [ 'animated' => true, 'alpha' => true, 'underThreshold' => true ] ],
			[ 'encoder' => 'vips-webp' ],
		], true, 500, ) );

		$this->assertNull( $gif2webp->received, 'unavailable encoder is never invoked' );
		$this->assertNotNull( $vips->received, 'routing fell through to the available encoder' );
		$this->assertCount( 1, $plan->getCommands() );
	}

	/** @dataProvider provideDestinations */
	public function testOnlyEncodersOfTheDestinationFormatAreUsed( string $dstPath, string $expected ): void {
		$encoders = [
			'test-avif' => $this->encoder( 'test-avif', true, false, false, OutputFormat::Avif ),
			'test-webp' => $this->encoder( 'test-webp', true, true, false ),
		];
		$this->pipeline( $encoders )->plan( $this->request(
			[ [ 'encoder' => 'test-avif' ], [ 'encoder' => 'test-webp' ] ], false, 500, [], $dstPath
		) );

		foreach ( $encoders as $name => $encoder ) {
			$this->assertSame( $name === $expected, $encoder->received !== null, $name );
		}
	}

	public static function provideDestinations(): array {
		return [
			'webp skips the preceding avif entry' => [ '/dst.webp', 'test-webp' ],
			'avif' => [ '/dst.avif', 'test-avif' ],
			'a format Thumbro does not write gets WebP' => [ '/dst.jpg', 'test-webp' ],
		];
	}

	public function testNoEncoderOfTheDestinationFormatReturnsEmptyPlan(): void {
		$pipeline = $this->pipeline( [ 'vips-webp' => $this->encoder( 'vips-webp', true, true, false ) ] );
		$plan = $pipeline->plan( $this->request( [ [ 'encoder' => 'vips-webp' ] ], false, 500, [], '/dst.avif' ) );

		$this->assertTrue( $plan->isEmpty(), 'WebP is never written to a file named .avif' );
	}

	public function testAlphaProbeSkippedForStaticSource(): void {
		$alpha = $this->alphaDetector( false );
		$enc = $this->encoder( 'vips-webp', true, true, false );
		$pipeline = $this->pipeline( [ 'vips-webp' => $enc ], $alpha );
		$pipeline->plan( $this->request( [ [ 'encoder' => 'vips-webp' ] ], false, 500 ) );

		$this->assertSame( 0, $alpha->calls, 'alpha is not probed for a static source' );
	}

	public function testAlphaProbedForAnimatedUnderThresholdSource(): void {
		$alpha = $this->alphaDetector( true );
		$enc = $this->encoder( 'vips-webp', true, true, false );
		$pipeline = $this->pipeline( [ 'vips-webp' => $enc ], $alpha );
		$pipeline->plan( $this->request(
			[ [ 'encoder' => 'vips-webp', 'when' => [ 'animated' => true, 'underThreshold' => true ] ] ],
			true, 500
		) );

		$this->assertSame( 1, $alpha->calls, 'alpha is probed for an animated, under-threshold source' );
	}

	public function testOverThresholdAnimatedSkipsAlphaProbe(): void {
		$alpha = $this->alphaDetector( false );
		$enc = $this->encoder( 'vips-webp', true, true, false );
		$pipeline = $this->pipeline( [ 'vips-webp' => $enc ], $alpha );
		$pipeline->plan( $this->request( [ [ 'encoder' => 'vips-webp' ] ], true, self::MAX_AREA + 1 ) );

		$this->assertSame( 0, $alpha->calls, 'alpha is not probed when over the animated-area threshold' );
		$this->assertNotNull( $enc->received );
		$this->assertArrayNotHasKey( 'n', $enc->received->loadOptions, 'over-threshold animation loads no n' );
	}

	public function testNoAvailableEncoderReturnsEmptyPlan(): void {
		$enc = $this->encoder( 'vips-webp', false, true, false );
		$pipeline = $this->pipeline( [ 'vips-webp' => $enc ] );
		$plan = $pipeline->plan( $this->request( [ [ 'encoder' => 'vips-webp' ] ], false, 500 ) );

		$this->assertTrue( $plan->isEmpty(), 'an empty available list yields the let-core-continue plan' );
	}

	/** @dataProvider provideListsWithoutWebp */
	public function testWebpIsMadeWithoutAMatchingEntry( array $encodeList ): void {
		$enc = $this->encoder( 'vips-webp', true, true, false );
		$plan = $this->pipeline( [ 'vips-webp' => $enc ] )->plan( $this->request( $encodeList, false, 500 ) );

		$this->assertFalse( $plan->isEmpty() );
		$this->assertNotNull( $enc->received );
	}

	public static function provideListsWithoutWebp(): array {
		return [
			'no entry' => [ [] ],
			'only another format' => [ [ [ 'encoder' => 'vips-avif' ] ] ],
			'only a guard the file does not satisfy' => [
				[ [ 'encoder' => 'vips-webp', 'when' => [ 'animated' => true ] ] ]
			],
		];
	}
}
