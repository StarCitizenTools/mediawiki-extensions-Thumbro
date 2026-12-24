<?php
declare( strict_types=1 );

/**
 * AVIF parameter sweep (research tool, NOT the acceptance gate).
 *
 * Encodes the JPEG and static WebP fixtures to AVIF across a grid of heifsave options and scores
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
];
$qualities = [ 50, 55, 60, 65, 70 ];
$efforts = [ 4, 6 ];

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
		printf( "\n## %s @%dpx\n  %-14s %8s %7s %7s %8s %6s\n",
			$file, $w, 'config', 'bytes', 'vs WebP', 'SSIM2', 'time', 'RSS' );

		$webp = ( new ThumbroVips() )->run( $src, $mime, $w, $dir );
		if ( !$webp->available ) {
			fwrite( STDERR, "  WebP failed: {$webp->error}\n" );
			continue;
		}
		$results = [ 'webp' => [ $webp->bytes, $score( $src, $webp->thumbPath, $dir ),
			$webp->wallMs, $webp->peakRssKb ] ];
		foreach ( $efforts as $effort ) {
			foreach ( $qualities as $q ) {
				$dst = "$dir/q{$q}_e$effort.avif";
				$suffix = ThumbroVips::makeOptions( [ 'strip' => 'true', 'Q' => $q, 'effort' => $effort ] );
				$proc = Subprocess::run( [ $vips, $src, '--size', $w . 'x100000', '-o', $dst . $suffix ] );
				if ( !$proc->ok() || !is_file( $dst ) ) {
					fwrite( STDERR, "  Q=$q effort=$effort failed: {$proc->stderr}\n" );
					continue;
				}
				$results["Q=$q effort=$effort"] = [
					filesize( $dst ), $score( $src, $dst, $dir ), $proc->wallMs, $proc->peakRssKb
				];
			}
		}
		foreach ( $results as $config => [ $bytes, $quality, $ms, $rss ] ) {
			printf( "  %-14s %8d %+6d%% %7.1f %5.0f ms %3d MB\n", $config, $bytes,
				(int)round( ( $bytes / $webp->bytes - 1 ) * 100 ), $quality, $ms, (int)round( $rss / 1024 ) );
			$rows[] = [ 'fixture' => $file, 'width' => $w, 'config' => $config, 'bytes' => $bytes,
				'ssimulacra2' => $quality, 'wall_ms' => round( $ms, 1 ), 'peak_rss_kb' => $rss ];
		}
	}
}
file_put_contents( "$outDir/sweep-results.json", json_encode( $rows, JSON_PRETTY_PRINT ) . "\n" );
print "\nWrote $outDir/sweep-results.json\n";
