<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Bench;

use MediaWiki\Extension\Thumbro\Bench\GateResult;
use MediaWiki\Extension\Thumbro\Bench\Quality;
use MediaWiki\Extension\Thumbro\Bench\Reporter;
use MediaWiki\Extension\Thumbro\Bench\Result;
use MediaWiki\Extension\Thumbro\Bench\Verdict;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Bench\Reporter
 */
class ReporterTest extends MediaWikiUnitTestCase {

	public function testSummaryCountsEachCandidateSeparately(): void {
		$result = static fn ( string $name ) => new Result( $name, 'a.jpg', 250, 'a', 100, 1.0, 1024, true );
		$candidate = static fn ( string $name, Verdict $verdict ) => [
			'result' => $result( $name ), 'quality' => new Quality( 80.0, 80.0, 1 ),
			'verdicts' => [ 'im' => new GateResult( $verdict, [], [] ) ],
			'floorVerdicts' => [], 'capsVerdict' => null,
		];

		ob_start();
		( new Reporter() )->printTable( [ [
			'source' => 'a.jpg', 'mime' => 'image/jpeg', 'width' => 250, 'animated' => false, 'frames' => 1,
			'baselines' => [ 'im' => $result( 'im' ) ], 'baselineQualities' => [ 'im' => null ],
			'baselineRoles' => [ 'im' => 'binding' ],
			'candidates' => [
				'webp' => $candidate( 'webp', Verdict::PASS ),
				'avif' => $candidate( 'avif', Verdict::INCOMPARABLE ),
			],
		] ] );
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Summary webp vs IM: 1 win · 0 trade-off · 0 loss', $output );
		$this->assertStringContainsString( 'Summary avif vs IM: 0 win · 1 trade-off · 0 loss', $output );
	}
}
