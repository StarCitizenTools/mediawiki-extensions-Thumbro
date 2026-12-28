<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Image;

use MediaWiki\Extension\Thumbro\Backend\CommandPlan;
use MediaWiki\Extension\Thumbro\Backend\CommandPlanRunner;
use MediaWiki\Extension\Thumbro\Backend\VipsOptionSuffix;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWiki\Extension\Thumbro\Shell\ShellCommand;
use Wikimedia\AtEase\AtEase;

/**
 * Rotates an image for action=imagerotate, which uploads the result as the file's new version.
 * Unlike a thumbnail, the result replaces the original, so it must lose as little as possible.
 *
 * JPEGs are rotated with jpegtran ($wgJpegTran) where it is available: it is lossless and keeps
 * the file's metadata. It cannot rotate the partial blocks at the edges of an image whose size is
 * not a multiple of the JPEG block size, so libvips rotates those, and every other format.
 *
 * Both give the image as it is displayed, turned clockwise, but treat EXIF orientation differently:
 *  - jpegtran turns the stored pixels and keeps the orientation tag. Turning the pixels of a
 *    mirrored orientation turns the displayed image the other way, so those are turned back.
 *  - libvips applies the orientation first, as it does for thumbnails, turns the result and
 *    drops the tag. The result is the image that the file's thumbnails showed, turned.
 */
class Rotator {

	/**
	 * The source with its orientation applied. PNG is lossless and keeps the metadata, and its
	 * loader is one that libvips trusts (unlike that of its own .v format).
	 */
	private const string UPRIGHT = 'upright.png';

	/** EXIF orientations that mirror the image. */
	private const array MIRRORED_ORIENTATIONS = [ 2, 4, 5, 7 ];

	public function __construct(
		private readonly string $vips,
		private readonly string $jpegtran,
		private readonly BoxedShell $shell,
		private readonly CommandPlanRunner $runner,
	) {
	}

	/**
	 * @param string $srcPath
	 * @param string $dstPath Where to write the rotated image. Its extension names the format.
	 * @param int $degrees Clockwise: 90, 180 or 270.
	 * @param array<string,string> $saveOptions libvips save options for the format.
	 * @return string|null What went wrong, or null if the rotated image was written.
	 */
	public function rotate( string $srcPath, string $dstPath, int $degrees, array $saveOptions ): ?string {
		$format = strtolower( pathinfo( $dstPath, PATHINFO_EXTENSION ) );
		if ( $format === 'jpeg' ) {
			$format = 'jpg';
		}
		$output = "rotated.$format";

		if ( $format === 'jpg' && $this->shell->canRun( $this->jpegtran ) ) {
			$plan = $this->planJpegtran( $degrees, self::exifOrientation( $srcPath ), $output );
			$error = $this->runner->execute( $plan, 'thumbro-rotate-jpegtran', $srcPath, $output, $dstPath );
			if ( $error === null ) {
				return null;
			}
			wfDebug( "[Extension:Thumbro] jpegtran could not rotate $srcPath losslessly, so libvips will: $error" );
		}

		if ( !$this->shell->canRun( $this->vips ) ) {
			wfDebug( "[Extension:Thumbro] Cannot rotate $srcPath: vips not found at \"{$this->vips}\"." );
			return 'The vips command of libvips is not available.';
		}
		$plan = $this->planLibvips( $format, $degrees, $saveOptions, $output );
		return $this->runner->execute( $plan, 'thumbro-rotate', $srcPath, $output, $dstPath );
	}

	/**
	 * The orientation in the file itself, which jpegtran keeps and browsers apply. MediaWiki's copy
	 * of the metadata can lack it, as it does with $wgShowEXIF = false.
	 */
	private static function exifOrientation( string $path ): int {
		$exif = AtEase::quietCall( 'exif_read_data', $path );
		return is_array( $exif ) ? (int)( $exif['Orientation'] ?? 1 ) : 1;
	}

	/**
	 * The jpegtran command. -perfect makes it fail rather than leave the partial blocks at an edge
	 * unrotated, and -copy all keeps every marker, including the orientation tag. jpegtran exits
	 * with 2 when it only warned, such as about extraneous bytes in the source, and still wrote
	 * the file, so that counts as success.
	 */
	public function planJpegtran( int $degrees, int $orientation, string $output ): CommandPlan {
		$angle = in_array( $orientation, self::MIRRORED_ORIENTATIONS, true ) ? 360 - $degrees : $degrees;
		return CommandPlan::of( ShellCommand::argv(
			'sh', '-c', '"$@"; status=$?; [ $status -eq 0 ] || [ $status -eq 2 ]', 'jpegtran',
			$this->jpegtran, '-copy', 'all', '-optimize', '-perfect', '-rotate', (string)$angle,
			'-outfile', $output, CommandPlan::SOURCE
		) );
	}

	/**
	 * The libvips commands.
	 *
	 * @param string $format Extension of the format to write: jpg, not jpeg.
	 * @param int $degrees
	 * @param array<string,string> $saveOptions
	 * @param string $output
	 */
	public function planLibvips( string $format, int $degrees, array $saveOptions, string $output ): CommandPlan {
		$rotate = fn ( string $input ): ShellCommand => ShellCommand::argv(
			$this->vips, 'rot', $input, $output . VipsOptionSuffix::make( $saveOptions ), "d$degrees"
		);
		return match ( $format ) {
			// The JPEG loader can apply the orientation itself.
			'jpg' => CommandPlan::of( $rotate( CommandPlan::SOURCE . '[autorotate=true]' ) ),
			// GIF has no orientation, and its palette can only be reused if read from the source.
			'gif' => CommandPlan::of( $rotate( CommandPlan::SOURCE ) ),
			default => CommandPlan::of(
				ShellCommand::argv( $this->vips, 'autorot', CommandPlan::SOURCE, self::UPRIGHT . '[compression=1]' ),
				$rotate( self::UPRIGHT )
			),
		};
	}
}
