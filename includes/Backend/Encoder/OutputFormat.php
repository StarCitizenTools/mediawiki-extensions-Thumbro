<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Encoder;

/**
 * A thumbnail format Thumbro can name. The backing value is both the name used in
 * $wgThumbroFormats and the thumbnail's file extension.
 *
 * A case here does not make a format usable: {@see \MediaWiki\Extension\Thumbro\Options\OutputFormatResolver}
 * accepts only formats that a registered {@see Encoder} writes.
 */
enum OutputFormat: string {
	case Avif = 'avif';
	case Webp = 'webp';

	public function mimeType(): string {
		return match ( $this ) {
			self::Avif => 'image/avif',
			self::Webp => 'image/webp',
		};
	}

	/** The format a destination path names by its extension, or null when it is not one of these. */
	public static function fromPath( string $path ): ?self {
		return self::tryFrom( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) );
	}
}
