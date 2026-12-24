<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Resize;

use MediaWiki\Extension\Thumbro\Backend\VipsOptionSuffix;
use MediaWiki\Extension\Thumbro\Shell\ShellCommand;

/**
 * libvips resizer (vipsthumbnail). Produces an intermediate at the target size, mirroring the
 * resize half of the former LibwebpBackend::planLibwebpEncode byte-for-byte.
 */
class VipsResizer implements Resizer {

	public function __construct(
		private readonly string $command,
	) {
	}

	public function planResize(
		string $source,
		array $loadOptions,
		string $physicalSize,
		string $output
	): ShellCommand {
		return new ShellCommand(
			$this->command,
			[ 'size' => $physicalSize ],
			$source . VipsOptionSuffix::make( $loadOptions ),
			$output
		);
	}
}
