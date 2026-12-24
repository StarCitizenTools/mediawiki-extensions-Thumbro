<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Parsoid;

use MediaWiki\Title\Title;

/**
 * Resolves the `resource` attribute Parsoid puts on every media element to the file's title.
 *
 * Parsoid emits `resource` as a relative title ("./File:Foo.jpg"), which is what a DOM
 * processor sees during the parse. The read-view output pipeline expands it to an absolute URL
 * only after ParserOutputPostCacheTransform, so that hook sees the relative form too.
 *
 * The file is resolved through its title rather than derived from the thumbnail path, which is
 * silently wrong for foreign repos and custom thumb scripts.
 */
class MediaResource {

	/**
	 * @param string $resource The media element's `resource` attribute
	 * @return Title|null The file's title, or null if $resource does not name a file
	 */
	public static function fileTitle( string $resource ): ?Title {
		if ( !str_starts_with( $resource, './' ) ) {
			// Not the form Parsoid produces; don't guess at it.
			return null;
		}

		$text = substr( $resource, 2 );
		if ( $text === '' ) {
			return null;
		}
		$title = Title::newFromText( rawurldecode( $text ) );
		if ( !$title || $title->getNamespace() !== NS_FILE ) {
			return null;
		}
		return $title;
	}
}
