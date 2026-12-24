<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend;

use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Options\TransformOptions;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\TransformationalImageHandler;

/**
 * Immutable bundle describing a single transform request: the core handler, the file,
 * MediaWiki's normalised $params array, and the resolved {@see TransformOptions}.
 *
 * $params stays a core-owned array (MediaWiki owns its shape and passes it by reference
 * through the transform pipeline); the typed accessors below read the fields the backends
 * and runner actually consume so the rest of the code never indexes the array directly.
 */
readonly class BackendRequest {

	/**
	 * @param TransformationalImageHandler $handler
	 * @param File $file
	 * @param array<string,mixed> $params MediaWiki's normalised transform params.
	 * @param TransformOptions $options
	 */
	public function __construct(
		private TransformationalImageHandler $handler,
		private File $file,
		private array $params,
		private TransformOptions $options,
	) {
	}

	public function getHandler(): TransformationalImageHandler {
		return $this->handler;
	}

	public function getFile(): File {
		return $this->file;
	}

	/** @return array<string,mixed> */
	public function getParams(): array {
		return $this->params;
	}

	public function getOptions(): TransformOptions {
		return $this->options;
	}

	public function srcPath(): string {
		return $this->params['srcPath'];
	}

	public function dstPath(): string {
		return $this->params['dstPath'];
	}

	/**
	 * The format to encode, read from the destination's extension: core named the thumbnail from
	 * the handler's getThumbType(), so this is the format its URL promises. WebP when a handler that
	 * is not Thumbro's named it for a format Thumbro does not write (e.g. core's TIFF handler, for JPEG).
	 */
	public function outputFormat(): OutputFormat {
		return OutputFormat::fromPath( $this->dstPath() ) ?? OutputFormat::Webp;
	}

	public function dstUrl(): string {
		return $this->params['dstUrl'];
	}

	public function clientWidth(): mixed {
		return $this->params['clientWidth'] ?? null;
	}

	public function clientHeight(): mixed {
		return $this->params['clientHeight'] ?? null;
	}

	public function physicalSize(): string {
		return $this->params['physicalWidth'] . 'x' . $this->params['physicalHeight'];
	}

	public function comment(): string {
		return $this->params['comment'] ?? '';
	}

	/** Whether a non-empty comment is present (matches the legacy !empty($params['comment']) guard). */
	public function hasComment(): bool {
		return !empty( $this->params['comment'] );
	}
}
