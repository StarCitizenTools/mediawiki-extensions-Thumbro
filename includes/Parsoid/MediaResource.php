<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Parsoid;

use MediaWiki\Title\Title;

/**
 * Resolves the `resource` attribute Parsoid puts on every media element to the file's title.
 *
 * Parsoid emits `resource` as a relative title ("./File:Foo.jpg"), which is what a DOM
 * processor sees during the parse. On MediaWiki 1.43–1.45 the read-view output pipeline expands
 * it to an absolute URL ("//example.org/wiki/File:Foo.jpg") in ExtractBody, a stage that runs
 * before ParserOutputPostCacheTransform; from 1.46 the expansion happens after that hook. File
 * names cannot contain "/" (it is in $wgIllegalFileChars), so in the expanded form the title is
 * the URL's final segment.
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
		if ( str_starts_with( $resource, './' ) ) {
			$text = substr( $resource, 2 );
		} elseif ( preg_match( '#^(?:[a-z][a-z0-9+.-]*:)?//#i', $resource ) ) {
			$path = strtok( $resource, '?#' );
			$slash = strrpos( (string)$path, '/' );
			$text = substr( (string)$path, $slash === false ? 0 : $slash + 1 );
		} else {
			// Not a form Parsoid or core produces; don't guess at it.
			return null;
		}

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
