<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Bench\Contenders;

use MediaWiki\Extension\Thumbro\Bench\Contender;
use MediaWiki\Extension\Thumbro\Bench\Result;
use MediaWiki\Extension\Thumbro\Bench\ToolLocator;

/**
 * Reproduces Thumbro's opt-in AVIF path (the `vips-avif` encoder), with the options read from
 * extension.json like {@see ThumbroVips}. It runs next to the default WebP contender, so one run
 * shows both against the same baselines.
 */
class ThumbroAvif implements Contender {

	public function name(): string {
		return 'thumbro-avif';
	}

	public function applies( string $mime ): bool {
		return self::options( $mime ) !== null;
	}

	public function isAvailable(): bool {
		return ToolLocator::path( 'vipsthumbnail' ) !== null;
	}

	public function run( string $srcPath, string $mime, int $targetWidth, string $destDir ): Result {
		if ( !$this->isAvailable() ) {
			return Result::unavailable( $this->name(), $srcPath, $targetWidth, 'vipsthumbnail not found' );
		}
		if ( ThumbroVips::isAnimated( $srcPath ) ) {
			return Result::unavailable( $this->name(), $srcPath, $targetWidth, 'animations stay WebP' );
		}
		[ $inSuffix, ] = ThumbroVips::optionsFor( $mime, ThumbroVips::thumbroOptions() );
		return ThumbroVips::runFused(
			$this->name(), $srcPath, $targetWidth, $destDir . '/thumbro_' . $targetWidth . '.avif',
			$inSuffix, ThumbroVips::makeOptions( self::options( $mime ) ?? [] )
		);
	}

	/** @return array<string,mixed>|null Null if the type has no `vips-avif` entry */
	private static function options( string $mime ): ?array {
		return ThumbroVips::encoderOptions( ThumbroVips::thumbroOptions()[$mime] ?? [], 'vips-avif' );
	}
}
