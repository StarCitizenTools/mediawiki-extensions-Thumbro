<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Backend;

use MediaWiki\Extension\Thumbro\Backend\CommandPlan;
use MediaWiki\Extension\Thumbro\Backend\Encoder\OutputFormat;
use MediaWiki\Extension\Thumbro\Shell\ShellCommand;
use MediaWikiUnitTestCase;

/**
 * @covers \MediaWiki\Extension\Thumbro\Backend\CommandPlan
 */
class CommandPlanTest extends MediaWikiUnitTestCase {

	public function testEmptyPlanIsEmpty(): void {
		$plan = CommandPlan::empty();
		$this->assertTrue( $plan->isEmpty() );
		$this->assertSame( [], $plan->getCommands() );
	}

	public function testOutputHasTheExtensionOfItsFormat(): void {
		$this->assertSame( 'thumbnail.webp', CommandPlan::outputFor( OutputFormat::Webp ) );
		$this->assertSame( 'thumbnail.avif', CommandPlan::outputFor( OutputFormat::Avif ) );
	}

	public function testOfKeepsCommandsInOrder(): void {
		$a = new ShellCommand( '/bin/a', [], 'source', 'mid.png' );
		$b = new ShellCommand( '/bin/b', [], 'mid.png', 'out.webp', 'libwebp' );
		$plan = CommandPlan::of( $a, $b );

		$this->assertFalse( $plan->isEmpty() );
		$this->assertSame( [ $a, $b ], $plan->getCommands() );
	}

	public function testSingleCommandLineIsEscaped(): void {
		$plan = CommandPlan::of( new ShellCommand( '/bin/a b', [], 'source[n=-1]', 'out.webp' ) );
		$this->assertSame( "'/bin/a b' 'source[n=-1]' '-o' 'out.webp'", $plan->toCommandLine() );
	}

	public function testCommandLineStopsAtFirstFailure(): void {
		$plan = CommandPlan::of(
			new ShellCommand( '/bin/a', [], 'source', 'mid.png' ),
			new ShellCommand( '/bin/b', [], 'mid.png', 'out.webp', 'libwebp' )
		);
		$this->assertSame(
			"( '/bin/a' 'source' '-o' 'mid.png' && '/bin/b' 'mid.png' '-o' 'out.webp' )",
			$plan->toCommandLine()
		);
	}
}
