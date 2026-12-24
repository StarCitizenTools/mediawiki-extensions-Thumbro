<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Options;

use MediaWiki\Config\Config;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Media\TransformationalImageHandler;

/**
 * Resolves whether Thumbro should transform a file and, if so, with which options.
 *
 * The config is keyed by INPUT MIME type: each block declares its own `enabled`/`minArea`/
 * `maxArea` gate, a `resize` stage, and an ordered `encode` list. The output
 * format is not its concern ({@see OutputFormatResolver}): it just reads the input-MIME block and
 * hands the encode list on verbatim for the pipeline to filter by format and route.
 */
class TransformOptionsResolver {

	public function __construct(
		private readonly Config $config,
	) {
	}

	public function resolve( TransformationalImageHandler $handler, File $file ): ?TransformOptions {
		$options = $this->config->get( 'ThumbroOptions' );
		$block = $options[$file->getMimeType()] ?? null;
		if ( $block === null ) {
			return null;
		}

		if ( ( $block['enabled'] ?? false ) !== true ) {
			return null;
		}

		// Multi-page files are not supported.
		if ( $file->isMultipage() ) {
			return null;
		}

		$area = $handler->getImageArea( $file );
		if ( isset( $block['minArea'] ) && $area < $block['minArea'] ) {
			return null;
		}
		if ( isset( $block['maxArea'] ) && $area >= $block['maxArea'] ) {
			return null;
		}

		$encodeList = $block['encode'] ?? [];
		if ( $encodeList === [] ) {
			return null;
		}

		return new TransformOptions(
			$block['resize']['options'] ?? [],
			$encodeList,
			!empty( $block['setcomment'] )
		);
	}
}
