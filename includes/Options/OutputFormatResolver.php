<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Options;

use MediaWiki\Config\Config;
use MediaWiki\Extension\Thumbro\Backend\Encoder\Encoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use Psr\Log\LoggerInterface;

/**
 * Resolves which formats a file's thumbnails are made in, from $wgThumbroFormats.
 *
 * The config maps an input MIME type to an ordered list of format names, most preferred first;
 * the `default` key covers every type without its own list. The last format is the fallback: the
 * one every client must be able to show, and so the one the plain thumbnail URL has.
 *
 * Thumbnails are named while pages render, so a mistake in this config must not throw: that would
 * take down every page with an image. It is logged instead, and never changes the plain URL to
 * anything but WebP: an unusable preferred format is skipped, an unusable fallback becomes WebP.
 */
class OutputFormatResolver {

	private const string DEFAULT_KEY = 'default';

	/** @var array<string,OutputFormat[]> Resolved lists by MIME type, so a mistake is logged once */
	private array $resolved = [];

	/**
	 * @param Config $config
	 * @param array<string,Encoder> $encoders Encoder name => encoder.
	 * @param LoggerInterface $logger
	 */
	public function __construct(
		private readonly Config $config,
		private readonly array $encoders,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * @param string $mimeType Input MIME type
	 * @return OutputFormat[] Most preferred first; never empty
	 */
	public function formatsFor( string $mimeType ): array {
		$this->resolved[$mimeType] ??= $this->resolve( $mimeType );
		return $this->resolved[$mimeType];
	}

	/** The format of the plain thumbnail URL: the last, most widely supported one listed. */
	public function fallbackFormat( string $mimeType ): OutputFormat {
		$formats = $this->formatsFor( $mimeType );
		return $formats[count( $formats ) - 1];
	}

	/** @return OutputFormat[] */
	private function resolve( string $mimeType ): array {
		$config = $this->config->get( 'ThumbroFormats' );
		$names = array_values( (array)(
			$config[$mimeType] ?? $config[self::DEFAULT_KEY] ?? OutputFormat::Webp->value
		) );

		$fallbackName = array_pop( $names );
		$fallback = $this->parse( $fallbackName );
		if ( $fallback === null ) {
			$this->logger->error(
				'The last format in $wgThumbroFormats for {mime} is missing or unusable; using WebP',
				[ 'mime' => $mimeType, 'format' => $fallbackName ]
			);
			$fallback = OutputFormat::Webp;
		}

		$formats = [];
		foreach ( $names as $name ) {
			$format = $this->parse( $name );
			if ( $format === null ) {
				$this->logger->warning(
					'Skipping an unusable format in $wgThumbroFormats for {mime}: {format}',
					[ 'mime' => $mimeType, 'format' => $name ]
				);
			} elseif ( $format !== $fallback ) {
				$formats[] = $format;
			}
		}
		$formats[] = $fallback;
		return $formats;
	}

	/** The format of that name, or null when no registered encoder writes it. */
	private function parse( mixed $name ): ?OutputFormat {
		foreach ( $this->encoders as $encoder ) {
			$format = $encoder->outputFormat();
			if ( $format->value === $name ) {
				return $format;
			}
		}
		return null;
	}
}
