<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Encoder;

/**
 * Input to an {@see Encoder}. A fused encoder (vips) encodes from the source at a target size with
 * load options; a two-step encoder (gif2webp, cwebp) encodes from the already resized
 * intermediate. Paths are relative to the boxed command's working directory.
 */
readonly class EncodeInput {
	/**
	 * @param string $path
	 * @param string|null $physicalSize Null when the input is already resized.
	 * @param array<string,string> $loadOptions
	 */
	private function __construct(
		public string $path,
		public ?string $physicalSize,
		public array $loadOptions,
	) {
	}

	/**
	 * @param string $path
	 * @param string $physicalSize
	 * @param array<string,string> $loadOptions
	 */
	public static function fromSource( string $path, string $physicalSize, array $loadOptions ): self {
		return new self( $path, $physicalSize, $loadOptions );
	}

	public static function fromResized( string $path ): self {
		return new self( $path, null, [] );
	}
}
