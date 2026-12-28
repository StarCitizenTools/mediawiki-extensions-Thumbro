<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro;

use MediaWiki\Extension\Thumbro\Backend\CommandPlanRunner;
use MediaWiki\Extension\Thumbro\Backend\EncodePipeline;
use MediaWiki\Extension\Thumbro\Backend\Encoder\CwebpEncoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\EncoderRouter;
use MediaWiki\Extension\Thumbro\Backend\Encoder\Gif2webpEncoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifEncoder;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsAvifSupport;
use MediaWiki\Extension\Thumbro\Backend\Encoder\VipsWebpEncoder;
use MediaWiki\Extension\Thumbro\Backend\Resize\VipsResizer;
use MediaWiki\Extension\Thumbro\Image\ExifCommentWriter;
use MediaWiki\Extension\Thumbro\Image\Rotator;
use MediaWiki\Extension\Thumbro\Image\VipsHeaderAlphaDetector;
use MediaWiki\Extension\Thumbro\Linker\AlternateSources;
use MediaWiki\Extension\Thumbro\Options\AlternateFormats;
use MediaWiki\Extension\Thumbro\Options\OutputFormatResolver;
use MediaWiki\Extension\Thumbro\Options\TransformOptionsResolver;
use MediaWiki\Extension\Thumbro\Parsoid\ParsoidPictureWrapper;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWiki\Extension\Thumbro\Version\GdVersionProvider;
use MediaWiki\Extension\Thumbro\Version\ImageMagickVersionProvider;
use MediaWiki\Extension\Thumbro\Version\LibvipsVersionProvider;
use MediaWiki\Extension\Thumbro\Version\LibwebpVersionProvider;
use MediaWiki\Logger\LoggerFactory;
use MediaWiki\MainConfigNames;
use MediaWiki\MediaWikiServices;

/**
 * Service wiring for Thumbro. The thumbro Config (a GlobalVarConfig over the wg* globals)
 * supplies the binary paths and option blocks; everything downstream is constructor-injected
 * so the transform pipeline can be unit-tested without the service container.
 */
return [
	'Thumbro.BoxedShell' => static function ( MediaWikiServices $services ): BoxedShell {
		return new BoxedShell(
			$services->getShellCommandFactory(),
			$services->getShellboxClientFactory(),
			LoggerFactory::getInstance( 'Thumbro' ),
			// LocalSettings.php, which holds the database password. False if it does not exist.
			array_filter( [ realpath( MW_CONFIG_FILE ) ] )
		);
	},

	'Thumbro.AlphaDetector' => static function ( MediaWikiServices $services ): VipsHeaderAlphaDetector {
		$libraries = $services->getConfigFactory()->makeConfig( 'thumbro' )->get( 'ThumbroLibraries' );
		return new VipsHeaderAlphaDetector(
			$libraries['libvips']['vipsthumbnail'] ?? '',
			$services->get( 'Thumbro.BoxedShell' )
		);
	},

	'Thumbro.CommandPlanRunner' => static function ( MediaWikiServices $services ): CommandPlanRunner {
		return new CommandPlanRunner(
			$services->get( 'Thumbro.BoxedShell' ),
			$services->get( 'Thumbro.ExifCommentWriter' )
		);
	},

	'Thumbro.ExifCommentWriter' => static function ( MediaWikiServices $services ): ExifCommentWriter {
		return new ExifCommentWriter(
			$services->getConfigFactory()->makeConfig( 'thumbro' )->get( 'Exiv2Command' ),
			$services->get( 'Thumbro.BoxedShell' )
		);
	},

	/**
	 * The available encoders, keyed by the name used in a MIME's `encode` list. Each carries its
	 * own binary: vips-webp and vips-avif use libvips; gif2webp and cwebp are the two libwebp tools.
	 */
	'Thumbro.Encoders' => static function ( MediaWikiServices $services ): array {
		$libraries = $services->getConfigFactory()->makeConfig( 'thumbro' )->get( 'ThumbroLibraries' );
		$shell = $services->get( 'Thumbro.BoxedShell' );
		$vipsthumbnail = $libraries['libvips']['vipsthumbnail'] ?? '';
		return [
			'vips-webp' => new VipsWebpEncoder( $vipsthumbnail ),
			'gif2webp' => new Gif2webpEncoder( $libraries['libwebp']['gif2webp'] ?? '', $shell ),
			'cwebp' => new CwebpEncoder( $libraries['libwebp']['cwebp'] ?? '', $shell ),
			'vips-avif' => new VipsAvifEncoder( $vipsthumbnail, new VipsAvifSupport(
				$vipsthumbnail,
				$shell,
				$services->getObjectCacheFactory()->getInstance( CACHE_ANYTHING )
			) ),
		];
	},

	'Thumbro.Rotator' => static function ( MediaWikiServices $services ): Rotator {
		$libraries = $services->getConfigFactory()->makeConfig( 'thumbro' )->get( 'ThumbroLibraries' );
		$vipsthumbnail = $libraries['libvips']['vipsthumbnail'] ?? '';
		return new Rotator(
			// A libvips entry written before vips was added: look next to vipsthumbnail.
			$libraries['libvips']['vips'] ?? ( $vipsthumbnail === '' ? '' : dirname( $vipsthumbnail ) . '/vips' ),
			(string)$services->getMainConfig()->get( MainConfigNames::JpegTran ),
			$services->get( 'Thumbro.BoxedShell' ),
			$services->get( 'Thumbro.CommandPlanRunner' )
		);
	},

	'Thumbro.VipsResizer' => static function ( MediaWikiServices $services ): VipsResizer {
		$libraries = $services->getConfigFactory()->makeConfig( 'thumbro' )->get( 'ThumbroLibraries' );
		return new VipsResizer( $libraries['libvips']['vipsthumbnail'] ?? '' );
	},

	'Thumbro.EncoderRouter' => static function ( MediaWikiServices $services ): EncoderRouter {
		return new EncoderRouter();
	},

	'Thumbro.EncodePipeline' => static function ( MediaWikiServices $services ): EncodePipeline {
		$config = $services->getConfigFactory()->makeConfig( 'thumbro' );
		return new EncodePipeline(
			$services->get( 'Thumbro.Encoders' ),
			$services->get( 'Thumbro.VipsResizer' ),
			$services->get( 'Thumbro.EncoderRouter' ),
			$services->get( 'Thumbro.AlphaDetector' ),
			(int)$config->get( 'ThumbroMaxAnimatedArea' ),
			$services->get( 'Thumbro.CommandPlanRunner' )
		);
	},

	'Thumbro.OptionsResolver' => static function ( MediaWikiServices $services ): TransformOptionsResolver {
		return new TransformOptionsResolver( $services->getConfigFactory()->makeConfig( 'thumbro' ) );
	},

	'Thumbro.OutputFormatResolver' => static function ( MediaWikiServices $services ): OutputFormatResolver {
		return new OutputFormatResolver(
			$services->getConfigFactory()->makeConfig( 'thumbro' ),
			$services->get( 'Thumbro.Encoders' ),
			LoggerFactory::getInstance( 'Thumbro' )
		);
	},

	'Thumbro.AlternateFormats' => static function ( MediaWikiServices $services ): AlternateFormats {
		return new AlternateFormats(
			$services->get( 'Thumbro.OutputFormatResolver' ),
			$services->get( 'Thumbro.OptionsResolver' ),
			$services->get( 'Thumbro.Encoders' ),
			(int)$services->getConfigFactory()->makeConfig( 'thumbro' )->get( 'ThumbroMaxAnimatedArea' )
		);
	},

	'Thumbro.AlternateSources' => static function ( MediaWikiServices $services ): AlternateSources {
		return new AlternateSources( $services->get( 'Thumbro.AlternateFormats' ) );
	},

	'Thumbro.ParsoidPictureWrapper' => static function ( MediaWikiServices $services ): ParsoidPictureWrapper {
		return new ParsoidPictureWrapper(
			$services->getRepoGroup(),
			$services->getHookContainer(),
			$services->get( 'Thumbro.AlternateSources' )
		);
	},

	'Thumbro.VersionProviders' => static function ( MediaWikiServices $services ): array {
		$libraries = $services->getConfigFactory()->makeConfig( 'thumbro' )->get( 'ThumbroLibraries' );
		$shell = $services->get( 'Thumbro.BoxedShell' );
		return [
			new LibvipsVersionProvider( $shell ),
			new LibwebpVersionProvider( $libraries['libwebp']['gif2webp'] ?? '', $shell ),
			new ImageMagickVersionProvider(),
			new GdVersionProvider(),
		];
	},
];
