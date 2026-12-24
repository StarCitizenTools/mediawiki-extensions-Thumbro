<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Bench\Contenders;

use MediaWiki\Extension\Thumbro\Bench\Contender;
use MediaWiki\Extension\Thumbro\Bench\Result;
use MediaWiki\Extension\Thumbro\Bench\Subprocess;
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
		return self::avifOptions( ThumbroVips::thumbroOptions()[$mime] ?? [] ) !== null;
	}

	public function isAvailable(): bool {
		return ToolLocator::path( 'vipsthumbnail' ) !== null;
	}

	public function run( string $srcPath, string $mime, int $targetWidth, string $destDir ): Result {
		if ( ThumbroVips::isAnimated( $srcPath ) ) {
			return Result::unavailable( $this->name(), $srcPath, $targetWidth, 'animations stay WebP' );
		}
		$config = ThumbroVips::thumbroOptions();
		$dst = $destDir . '/thumbro_' . $targetWidth . '.avif';
		[ $inSuffix, ] = ThumbroVips::optionsFor( $mime, $config );
		$outSuffix = ThumbroVips::makeOptions( self::avifOptions( $config[$mime] ) ?? [] );
		$proc = Subprocess::run( [
			ToolLocator::require( 'vipsthumbnail', 'libvips-tools' ),
			$srcPath . $inSuffix, '--size', $targetWidth . 'x100000', '-o', $dst . $outSuffix
		] );
		if ( !$proc->ok() || !is_file( $dst ) ) {
			return Result::unavailable(
				$this->name(), $srcPath, $targetWidth,
				'vips failed (is libheif-plugin-aomenc installed?): ' . $proc->stderr
			);
		}
		return new Result(
			$this->name(), $srcPath, $targetWidth, $dst,
			filesize( $dst ), $proc->wallMs, $proc->peakRssKb, true
		);
	}

	/**
	 * The options of a MIME block's `vips-avif` entry, or null if it has none.
	 *
	 * @param array<string,mixed> $block a single ThumbroOptions MIME block
	 * @return array<string,string>|null
	 */
	public static function avifOptions( array $block ): ?array {
		foreach ( $block['encode'] ?? [] as $entry ) {
			if ( ( $entry['encoder'] ?? '' ) === 'vips-avif' ) {
				return $entry['options'] ?? [];
			}
		}
		return null;
	}
}
