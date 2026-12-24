<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Options;

use MediaWiki\Config\Config;
use MediaWiki\Extension\Thumbro\Backend\Encoder\Encoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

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

		$fallback = $this->usableFormat( array_pop( $names ), $mimeType, true ) ?? OutputFormat::Webp;
		$formats = [];
		foreach ( $names as $name ) {
			$format = $this->usableFormat( $name, $mimeType, false );
			if ( $format !== null && $format !== $fallback ) {
				$formats[] = $format;
			}
		}
		$formats[] = $fallback;
		return $formats;
	}

	/**
	 * The format of that name if this wiki can make it for the type, else null (logged).
	 *
	 * Core names a thumbnail from the source's MIME type alone, so the fallback must suit every
	 * file of the type: it needs an `encode` entry without a `when` guard, in a block that has no
	 * area limits. A preferred format may suit only some of them.
	 */
	private function usableFormat( mixed $name, string $mimeType, bool $isFallback ): ?OutputFormat {
		$context = [ 'mime' => $mimeType, 'format' => $name ];
		$format = $this->parse( $name );
		if ( $format === null ) {
			$this->logger->log(
				$isFallback ? LogLevel::ERROR : LogLevel::WARNING,
				'Unknown or missing format in $wgThumbroFormats for {mime}: {format}',
				$context
			);
			return null;
		}
		// WebP is what everything falls back to, so there is nothing to check it against.
		if ( $format === OutputFormat::Webp ) {
			return $format;
		}

		$block = $this->config->get( 'ThumbroOptions' )[$mimeType] ?? [];
		$encodeList = ( $block['enabled'] ?? false ) === true ? $block['encode'] ?? [] : [];
		$hasAreaLimit = isset( $block['minArea'] ) || isset( $block['maxArea'] );
		$toolMissing = false;
		foreach ( $encodeList as $entry ) {
			$encoder = $this->encoders[$entry['encoder']] ?? null;
			if (
				$encoder?->outputFormat() !== $format ||
				( $isFallback && ( $hasAreaLimit || ( $entry['when'] ?? [] ) !== [] ) )
			) {
				continue;
			}
			if ( $encoder->isAvailable() ) {
				return $format;
			}
			$toolMissing = true;
		}

		if ( $toolMissing ) {
			$this->logger->warning( 'This server cannot write {format} thumbnails for {mime}', $context );
		} else {
			// Expected when `default` names a format that only suits some types.
			$this->logger->debug( '$wgThumbroOptions cannot provide {format} for {mime}', $context );
		}
		return null;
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
