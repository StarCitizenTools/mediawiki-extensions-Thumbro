<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Encoder;

use MediaWiki\Extension\Thumbro\Backend\VipsOptionSuffix;
use MediaWiki\Extension\Thumbro\Shell\ShellCommand;

/**
 * Base of the libvips encoders (vipsthumbnail). Fused: vips resizes and encodes in a single
 * command, so no separate resize step is needed. vips picks the format from the output name's
 * extension; `options` are that format's save options.
 */
abstract class VipsEncoder implements Encoder {

	public function __construct(
		private readonly string $command,
	) {
	}

	public function supportsAlpha(): bool {
		return true;
	}

	public function requiresResizedInput(): bool {
		return false;
	}

	public function intermediateFormat(): ?string {
		return null;
	}

	public function planEncode( EncodeInput $input, string $output, array $options ): ShellCommand {
		return new ShellCommand(
			$this->command,
			[ 'size' => (string)$input->physicalSize ],
			$input->path . VipsOptionSuffix::make( $input->loadOptions ),
			$output . VipsOptionSuffix::make( $options )
		);
	}
}
