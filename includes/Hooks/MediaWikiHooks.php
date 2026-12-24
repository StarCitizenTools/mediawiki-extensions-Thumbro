<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Hooks;

use MediaWiki\Config\Config;
use MediaWiki\Config\ConfigFactory;
use MediaWiki\Extension\Thumbro\Backend\BackendRequest;
use MediaWiki\Extension\Thumbro\Backend\EncodePipeline;
use MediaWiki\Extension\Thumbro\Linker\CrawlerAnchorStripper;
use MediaWiki\Extension\Thumbro\MediaHandlers;
use MediaWiki\Extension\Thumbro\Options\TransformOptionsResolver;
use MediaWiki\Extension\Thumbro\Parsoid\ParsoidPictureWrapper;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWiki\Extension\Thumbro\Version\SoftwareVersionProvider;
use MediaWiki\FileRepo\File\File;
use MediaWiki\Linker\Hook\LinkerMakeExternalLinkHook;
use MediaWiki\MainConfigNames;
use MediaWiki\Media\Hook\BitmapHandlerCheckImageAreaHook;
use MediaWiki\Media\Hook\BitmapHandlerTransformHook;
use MediaWiki\Media\MediaTransformOutput;
use MediaWiki\Media\TransformationalImageHandler;
use MediaWiki\OutputTransform\Hook\OutputTransformFirstStageHook;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\ParserOutput;
use MediaWiki\Specials\Hook\SoftwareInfoHook;

class MediaWikiHooks implements
	BitmapHandlerTransformHook,
	BitmapHandlerCheckImageAreaHook,
	LinkerMakeExternalLinkHook,
	OutputTransformFirstStageHook,
	SoftwareInfoHook
{
	private readonly Config $config;

	/**
	 * @param ConfigFactory $configFactory
	 * @param TransformOptionsResolver $optionsResolver
	 * @param EncodePipeline $encodePipeline
	 * @param SoftwareVersionProvider[] $versionProviders
	 * @param ParsoidPictureWrapper $pictureWrapper
	 * @param BoxedShell $shell
	 */
	public function __construct(
		ConfigFactory $configFactory,
		private readonly TransformOptionsResolver $optionsResolver,
		private readonly EncodePipeline $encodePipeline,
		private readonly array $versionProviders,
		private readonly ParsoidPictureWrapper $pictureWrapper,
		private readonly BoxedShell $shell,
	) {
		$this->config = $configFactory->makeConfig( 'thumbro' );
	}

	public static function initThumbro(): void {
		global $wgThumbroEnabled, $wgMediaHandlers;
		// Thumbro is not enabled, do not add any MediaHandlers
		if ( $wgThumbroEnabled !== true ) {
			return;
		}

		// Attach WebP handlers
		foreach ( MediaHandlers::HANDLERS as $mimeType => $class ) {
			$wgMediaHandlers[$mimeType] = $class;
		}
	}

	/**
	 * Hook to BitmapHandlerTransform. Transforms using the conditions
	 * Set in $wgThumbroOptions
	 *
	 * @param TransformationalImageHandler $handler
	 * @param File $file
	 * @param array &$params
	 * @param MediaTransformOutput|null &$mto
	 * @return bool
	 */
	public function onBitmapHandlerTransform( $handler, $file, &$params, &$mto ) {
		if ( !$this->shell->isAvailable() ) {
			return true;
		}

		// Abort all transformations when Thumbro is not enabled
		if ( $this->config->get( 'ThumbroEnabled' ) !== true ) {
			return true;
		}

		$options = $this->optionsResolver->resolve( $handler, $file );
		if ( $options === null ) {
			return true;
		}

		return $this->encodePipeline->dispatch(
			new BackendRequest( $handler, $file, $params, $options ),
			$mto
		);
	}

	/**
	 * Hook to BitmapHandlerCheckImageArea. Will set $result to true if the
	 * file will by handled by Thumbro.
	 *
	 * @param File $file
	 * @param array &$params
	 * @param mixed &$result
	 * @return bool
	 */
	public function onBitmapHandlerCheckImageArea( $file, &$params, &$result ) {
		$maxImageArea = $this->config->get( MainConfigNames::MaxImageArea );

		/** @phan-suppress-next-line PhanTypeMismatchArgumentSuperType ImageHandler vs. MediaHandler */
		if ( $this->optionsResolver->resolve( $file->getHandler(), $file ) !== null ) {
			wfDebug( "[Extension:Thumbro] Overriding wgMaxImageArea: $maxImageArea" );
			$result = true;
			return false;
		}
		return true;
	}

	/**
	 * Strip Thumbro's hidden crawler anchor when a thumbnail is wrapped in an external
	 * link. A nested <a> inside the external link's <a> is invalid HTML and breaks the
	 * wrap (trailing text falls outside the link). The crawler anchor is preserved
	 * everywhere else by ThumbroThumbnailImage::toHtml(); it is removed only here, where
	 * it cannot legally live. By parser ordering (handleInternalLinks before
	 * handleExternalLinks, both before Remex tidy) the image HTML is already materialized
	 * in $text at this point, so the wrap comes out well-formed.
	 *
	 * @param string &$url
	 * @param string &$text Link inner HTML; may contain a wrapped thumbnail
	 * @param string &$link
	 * @param array &$attribs
	 * @param string $linktype
	 * @return bool
	 */
	public function onLinkerMakeExternalLink( &$url, &$text, &$link, &$attribs, $linktype ) {
		if ( is_string( $text ) ) {
			$text = CrawlerAnchorStripper::strip( $text );
		}
		return true;
	}

	/**
	 * Add Thumbro's <picture> wrapper to media in Parsoid read views.
	 *
	 * This hook runs in the output pipeline that shapes read views and action=parse output, but
	 * not the canonical Parsoid HTML; see ParsoidPictureWrapper for why that matters.
	 *
	 * It has to be the first stage, not the last: a later stage expands the relative `resource`
	 * URLs that identify the files (see MediaResource).
	 *
	 * @param ParserOutput &$parserOutput The pipeline's own copy, unless its caller turned
	 *   allowClone off; those callers put the canonical HTML back themselves
	 * @param ParserOptions $parserOptions
	 */
	public function onOutputTransformFirstStage(
		ParserOutput &$parserOutput, ParserOptions $parserOptions
	): void {
		if ( $this->config->get( 'ThumbroEnabled' ) !== true ) {
			return;
		}
		// Legacy output already has the wrapper, from toHtml().
		$content = $parserOutput->getContentHolder();
		if ( $content->isParsoidContent() ) {
			$this->pictureWrapper->wrap( $content );
		}
	}

	/**
	 * Hook called to include image tool version info on Special:Version.
	 *
	 * @param array &$software Array of wikitext and version numbers
	 */
	public function onSoftwareInfo( &$software ) {
		if ( !$this->shell->isAvailable() ) {
			return;
		}

		foreach ( $this->versionProviders as $provider ) {
			$version = $provider->getVersion();
			if ( $version !== null ) {
				$software[ $provider->getLabel() ] = $version;
			}
		}
	}
}
