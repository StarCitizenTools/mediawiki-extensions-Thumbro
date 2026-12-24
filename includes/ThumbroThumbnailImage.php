<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro;

use InvalidArgumentException;
use MediaWiki\Extension\Thumbro\Hooks\HookRunner as ThumbroHookRunner;
use MediaWiki\Extension\Thumbro\Linker\AlternateSources;
use MediaWiki\Extension\Thumbro\Linker\CrawlerAnchor;
use MediaWiki\Extension\Thumbro\Linker\PictureSource;
use MediaWiki\HookContainer\HookRunner;
use MediaWiki\Html\Html;
use MediaWiki\Media\ThumbnailImage;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;

/**
 * Override MW core ThumbnailImage class
 *
 * @see https://doc.wikimedia.org/mediawiki-core/master/php/ThumbnailImage_8php.html
 */
class ThumbroThumbnailImage extends ThumbnailImage {
	/**
	 * @inheritDoc
	 */
	public function toHtml( $options = [] ) {
		if ( func_num_args() === 2 ) {
			throw new InvalidArgumentException( __METHOD__ . ' called in the old style' );
		}

		$query = $options['desc-query'] ?? '';

		$attribs = $this->getAttribs( $options );

		if ( !empty( $options['custom-url-link'] ) ) {
			$linkAttribs = [ 'href' => $options['custom-url-link'] ];
			if ( !empty( $options['title'] ) ) {
				$linkAttribs['title'] = $options['title'];
			}
			if ( !empty( $options['custom-target-link'] ) ) {
				$linkAttribs['target'] = $options['custom-target-link'];
			} elseif ( !empty( $options['parser-extlink-target'] ) ) {
				$linkAttribs['target'] = $options['parser-extlink-target'];
			}
			if ( !empty( $options['parser-extlink-rel'] ) ) {
				$linkAttribs['rel'] = $options['parser-extlink-rel'];
			}
		} elseif ( !empty( $options['custom-title-link'] ) ) {
			/** @var Title $title */
			$title = $options['custom-title-link'];
			$linkAttribs = [
				'href' => $title->getLinkURL( $options['custom-title-link-query'] ?? null ),
				'title' => empty( $options['title'] ) ? $title->getPrefixedText() : $options['title']
			];
		} elseif ( !empty( $options['desc-link'] ) ) {
			$linkAttribs = $this->getDescLinkAttribs(
				empty( $options['title'] ) ? null : $options['title'],
				$query
			);
		} elseif ( !empty( $options['file-link'] ) ) {
			$linkAttribs = [ 'href' => $this->file->getUrl() ];
		} else {
			$linkAttribs = false;
			if ( !empty( $options['title'] ) ) {
				$linkAttribs = [ 'title' => $options['title'] ];
			}
		}

		// MODIFIED
		$services = MediaWikiServices::getInstance();
		$hookContainer = $services->getHookContainer();

		( new HookRunner( $hookContainer ) )
			->onThumbnailBeforeProduceHTML( $this, $attribs, $linkAttribs );

		// Offer the preferred formats first, then move srcset from img to source element
		/** @var AlternateSources $alternateSources */
		$alternateSources = $services->getService( 'Thumbro.AlternateSources' );
		$sources = [
			...$alternateSources->forThumbnail( $this ),
			...PictureSource::initialSources( $this->url, $attribs['srcset'] ?? null ),
		];
		unset( $attribs['srcset'] );
		( new ThumbroHookRunner( $hookContainer ) )->onThumbroBeforeProduceHtml( $this, $sources );

		$p = Html::openElement( 'picture' );

		foreach ( $sources as $source ) {
			$sourceAttribs = PictureSource::attributes(
				$source, $attribs['width'] ?? null, $attribs['height'] ?? null
			);
			if ( $sourceAttribs !== null ) {
				$p .= Html::element( 'source', $sourceAttribs );
			}
		}

		// Original image
		$p .= Html::element( 'img', $attribs );

		$p .= Html::closeElement( 'picture' );

		// Hidden crawler-discoverable link to the original-resolution file (T54647); the <img>
		// only ever carries a thumbnail, so this is the sole place the source URL appears.
		// Parsoid never calls toHtml(), so its output gets the same anchor from
		// CrawlerAnchorProcessor, and the <picture> above from ParsoidPictureWrapper.
		$sourceLink = CrawlerAnchor::build( $this->file->getUrl() );

		return $this->linkWrap( $linkAttribs, $p ) . $sourceLink;
	}
}
