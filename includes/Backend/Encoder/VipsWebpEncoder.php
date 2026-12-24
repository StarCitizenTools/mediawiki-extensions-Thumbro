<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Encoder;

/** libvips WebP encoder (webpsave). */
class VipsWebpEncoder extends VipsEncoder {

	public function name(): string {
		return 'vips-webp';
	}

	public function outputFormat(): OutputFormat {
		return OutputFormat::Webp;
	}

	/**
	 * Always available: libvips is Thumbro's core scaler. It was never gated under the old
	 * routing (only gif2webp was), so a transform that needs vips fails the same way it did
	 * before rather than silently routing elsewhere.
	 */
	public function isAvailable(): bool {
		return true;
	}

	public function supportsAnimation(): bool {
		return true;
	}
}
