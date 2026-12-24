<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Encoder;

use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWiki\Extension\Thumbro\Shell\ShellCommand;

/**
 * gif2webp (libwebp) encoder. Two-step: consumes the output of a prior vips resize (a GIF
 * intermediate) and encodes WebP — used for animation by the routing (`when: animated`), though
 * the tool itself handles static GIFs too. Mirrors the former LibwebpBackend::planLibwebpEncode
 * encode half byte-for-byte.
 */
class Gif2webpEncoder implements Encoder {

	public function __construct(
		private readonly string $command,
		private readonly BoxedShell $shell,
	) {
	}

	public function name(): string {
		return 'gif2webp';
	}

	public function outputFormat(): OutputFormat {
		return OutputFormat::Webp;
	}

	/** Available only when the gif2webp binary is configured and usable (old libwebpAvailable). */
	public function isAvailable(): bool {
		return $this->shell->canRun( $this->command );
	}

	public function supportsAnimation(): bool {
		return true;
	}

	public function supportsAlpha(): bool {
		return true;
	}

	public function requiresResizedInput(): bool {
		return true;
	}

	public function intermediateFormat(): ?string {
		return 'gif';
	}

	public function planEncode( EncodeInput $input, string $output, array $options ): ShellCommand {
		return new ShellCommand( $this->command, $options, $input->path, $output, 'libwebp' );
	}
}
