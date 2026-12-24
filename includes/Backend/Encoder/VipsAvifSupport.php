<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Encoder;

use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use Wikimedia\ObjectCache\BagOStuff;

/**
 * Whether the installed libvips can write AVIF.
 *
 * libvips writes AVIF through libheif, whose AV1 encoder is a plugin that distributions package
 * separately, so the only reliable check is to encode something. The answer is needed whenever
 * a thumbnail is named, so it is cached; it is kept short enough that installing or losing the
 * encoder is noticed without a manual purge.
 */
class VipsAvifSupport {

	private const int TTL_SUPPORTED = BagOStuff::TTL_HOUR;
	private const int TTL_UNSUPPORTED = 5 * BagOStuff::TTL_MINUTE;

	/** 16x16 pixels. Must be a format that libvips reads with VIPS_BLOCK_UNTRUSTED set, unlike PPM. */
	private const string BLANK_PNG = 'iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAAEElEQVR42mNgGAWj'
		. 'YBTAAAADEAAB1y2EYwAAAABJRU5ErkJggg==';

	private ?bool $supported = null;

	public function __construct(
		private readonly string $command,
		private readonly BoxedShell $shell,
		private readonly BagOStuff $cache,
	) {
	}

	public function isSupported(): bool {
		$this->supported ??= $this->fetch();
		return $this->supported;
	}

	private function fetch(): bool {
		$key = $this->cache->makeKey( 'thumbro-avif-support', $this->command );
		$cached = $this->cache->get( $key );
		if ( $cached === false ) {
			// Stored as a string: a cached false would look like a miss.
			$cached = $this->probe() ? 'yes' : 'no';
			$this->cache->set( $key, $cached, $cached === 'yes' ? self::TTL_SUPPORTED : self::TTL_UNSUPPORTED );
		}
		return $cached === 'yes';
	}

	/** Encode a tiny blank image and check that the result is AVIF. */
	private function probe(): bool {
		if ( !$this->shell->canRun( $this->command ) ) {
			return false;
		}
		// Failing is a normal answer here, so keep stderr off the exec log's ERROR level.
		$result = $this->shell->execute(
			$this->shell->createCommand( 'thumbro-avif-support' )
				->params( $this->command, 'probe.png', '--size=16x16', '-o', 'probe.avif' )
				->inputFileFromString( 'probe.png', base64_decode( self::BLANK_PNG ) )
				->outputFileToString( 'probe.avif' )
				->logStderr( false )
		);
		if ( $result === null ) {
			return false;
		}
		if ( $result->getExitCode() !== 0 ) {
			wfDebug( '[Extension:Thumbro] libvips cannot write AVIF: ' . trim( $result->getStderr() ) );
			return false;
		}
		// An AVIF file starts with a 4-byte box size, then "ftyp" and its brand.
		return $result->wasReceived( 'probe.avif' )
			&& substr( (string)$result->getFileContents( 'probe.avif' ), 4, 8 ) === 'ftypavif';
	}
}
