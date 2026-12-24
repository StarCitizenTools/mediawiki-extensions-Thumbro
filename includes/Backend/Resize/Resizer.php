<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Resize;

use MediaWiki\Extension\Thumbro\Shell\ShellCommand;

/**
 * Resizes a source image to an intermediate file at the target physical size, for two-step
 * encoders (gif2webp, cwebp) that cannot resize themselves. One implementation today
 * ({@see VipsResizer}); this seam lets a second resize engine slot in later without touching
 * the encoders.
 */
interface Resizer {
	/**
	 * @param string $source name of the source image in the boxed command's working directory
	 * @param array<string,string> $loadOptions load/resize options for the resize engine
	 * @param string $physicalSize "WxH"
	 * @param string $output name of the file to write there; its extension sets the format
	 */
	public function planResize(
		string $source,
		array $loadOptions,
		string $physicalSize,
		string $output
	): ShellCommand;
}
