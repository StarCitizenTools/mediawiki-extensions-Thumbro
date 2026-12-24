<?php
declare( strict_types=1 );

/**
 * AVIF parameter sweep (research tool, NOT the acceptance gate).
 *
 * Encodes the JPEG, PNG and static WebP fixtures to AVIF across a grid of heifsave options and scores
 * each with the gate's own plumbing, next to the WebP thumbnail Thumbro makes by default. AVIF is
 * only worth offering where it beats that WebP. It gives no verdict: record the choice in
 * docs/encoding/, write it into extension.json and prove it with benchmark.php.
 *
 * Usage: php tests/bench/bin/sweep-avif.php [--out=DIR]
 */

// Standalone autoloader, identical to benchmark.php (no MediaWiki bootstrap).
spl_autoload_register( static function ( string $class ): void {
	$prefix = 'MediaWiki\\Extension\\Thumbro\\Bench\\';
	if ( !str_starts_with( $class, $prefix ) ) {
		return;
	}
	$file = __DIR__ . '/../src/' . strtr( substr( $class, strlen( $prefix ) ), '\\', '/' ) . '.php';
	if ( is_file( $file ) ) {
		require $file;
	}
} );

use MediaWiki\Extension\Thumbro\Bench\Contenders\ThumbroVips;
use MediaWiki\Extension\Thumbro\Bench\ImageDims;
use MediaWiki\Extension\Thumbro\Bench\Reference;
use MediaWiki\Extension\Thumbro\Bench\Ssimulacra2;
use MediaWiki\Extension\Thumbro\Bench\Subprocess;
use MediaWiki\Extension\Thumbro\Bench\ToolLocator;

$opts = getopt( '', [ 'out::', 'help' ] );
if ( isset( $opts['help'] ) ) {
	fwrite( STDOUT, "Usage: php tests/bench/bin/sweep-avif.php [--out=DIR]\n" );
	exit( 0 );
}
$outDir = is_string( $opts['out'] ?? null ) ? $opts['out'] : ( getcwd() . '/sweep-out' );

$fixtures = [
	[ 'photo.jpg', 'image/jpeg', [ 180, 250, 400 ] ],
	[ 'portrait.jpg', 'image/jpeg', [ 180, 250, 400 ] ],
	[ 'concept-art.jpg', 'image/jpeg', [ 180, 250, 400 ] ],
	[ 'photo.webp', 'image/webp', [ 180, 250, 400 ] ],
	// Stress: only its time and memory matter.
	[ 'huge.jpg', 'image/jpeg', [ 1280 ] ],
	[ 'logo-transparent.png', 'image/png', [ 180, 250, 400 ] ],
	[ 'flat-graphic.png', 'image/png', [ 180, 250, 400 ] ],
	[ 'screenshot-ui.png', 'image/png', [ 180, 250, 400 ] ],
	[ 'screenshot-gaming.png', 'image/png', [ 180, 250, 400 ] ],
];

$photoGrid = [];
foreach ( [ 4, 6 ] as $effort ) {
	foreach ( [ 50, 55, 60, 65, 70 ] as $q ) {
		$photoGrid[] = [ 'Q' => $q, 'effort' => $effort ];
	}
}
// Graphics have sharp coloured edges, which chroma subsampling blurs. libvips subsamples below Q90.
$graphicsGrid = [ [ 'Q' => 60, 'effort' => 4 ], [ 'Q' => 80, 'effort' => 4 ] ];
foreach ( [ 60, 70, 80, 85, 90, 92, 94, 96 ] as $q ) {
	$graphicsGrid[] = [ 'Q' => $q, 'effort' => 4, 'subsample_mode' => 'off' ];
}
foreach ( [ 85, 90, 92, 94 ] as $q ) {
	$graphicsGrid[] = [ 'Q' => $q, 'effort' => 4, 'subsample_mode' => 'off', 'bitdepth' => 10 ];
}
$graphicsGrid[] = [ 'Q' => 90, 'effort' => 6, 'subsample_mode' => 'off' ];
$graphicsGrid[] = [ 'lossless' => 'true', 'effort' => 4 ];

$vips = ToolLocator::require( 'vipsthumbnail', 'libvips-tools' );
ToolLocator::require( Ssimulacra2::$bin, 'tests/bench/bin/install-ssimulacra2.sh' );

/** Score a thumbnail as the gate does. */
$score = static function ( string $src, string $thumb, string $dir ): float {
	[ $w, $h ] = ImageDims::of( $thumb );
	return Ssimulacra2::score(
		[ Reference::forStatic( $src, $w, $h, $dir ) ], Ssimulacra2::extractFrames( $thumb, 1, $dir )
	)->mean;
};

$rows = [];
foreach ( $fixtures as [ $file, $mime, $widths ] ) {
	$src = __DIR__ . '/../corpus/' . $file;
	foreach ( $widths as $w ) {
		$dir = "$outDir/" . strtr( $file, '.', '_' ) . "_$w";
		if ( !is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
		}
		printf( "\n## %s @%dpx\n  %-34s %8s %7s %7s %8s %6s\n",
			$file, $w, 'config', 'bytes', 'vs WebP', 'SSIM2', 'time', 'RSS' );

		$webp = ( new ThumbroVips() )->run( $src, $mime, $w, $dir );
		if ( !$webp->available ) {
			fwrite( STDERR, "  WebP failed: {$webp->error}\n" );
			continue;
		}
		$results = [ 'webp' => [ $webp->bytes, $score( $src, $webp->thumbPath, $dir ),
			$webp->wallMs, $webp->peakRssKb ] ];
		foreach ( $mime === 'image/png' ? $graphicsGrid : $photoGrid as $options ) {
			$config = trim( ThumbroVips::makeOptions( $options ), '[]' );
			$dst = "$dir/" . strtr( $config, '=,', '-_' ) . '.avif';
			$suffix = ThumbroVips::makeOptions( [ 'strip' => 'true' ] + $options );
			$proc = Subprocess::run( [ $vips, $src, '--size', $w . 'x100000', '-o', $dst . $suffix ] );
			if ( !$proc->ok() || !is_file( $dst ) ) {
				fwrite( STDERR, "  $config failed: {$proc->stderr}\n" );
				continue;
			}
			$results[$config] = [
				filesize( $dst ), $score( $src, $dst, $dir ), $proc->wallMs, $proc->peakRssKb
			];
		}
		foreach ( $results as $config => [ $bytes, $quality, $ms, $rss ] ) {
			printf( "  %-34s %8d %+6d%% %7.1f %5.0f ms %3d MB\n", $config, $bytes,
				(int)round( ( $bytes / $webp->bytes - 1 ) * 100 ), $quality, $ms, (int)round( $rss / 1024 ) );
			$rows[] = [ 'fixture' => $file, 'width' => $w, 'config' => $config, 'bytes' => $bytes,
				'ssimulacra2' => $quality, 'wall_ms' => round( $ms, 1 ), 'peak_rss_kb' => $rss ];
		}
	}
}
file_put_contents( "$outDir/sweep-results.json", json_encode( $rows, JSON_PRETTY_PRINT ) . "\n" );
print "\nWrote $outDir/sweep-results.json\n";
