<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Encoder;

/** libvips AVIF encoder (heifsave). Static only: libvips does not write animated AVIF. */
class VipsAvifEncoder extends VipsEncoder {

	public function __construct(
		string $command,
		private readonly VipsAvifSupport $support,
	) {
		parent::__construct( $command );
	}

	public function name(): string {
		return 'vips-avif';
	}

	public function outputFormat(): OutputFormat {
		return OutputFormat::Avif;
	}

	/** Unlike WebP, AVIF is an optional part of libvips, so having vipsthumbnail is not enough. */
	public function isAvailable(): bool {
		return $this->support->isSupported();
	}

	public function supportsAnimation(): bool {
		return false;
	}
}
