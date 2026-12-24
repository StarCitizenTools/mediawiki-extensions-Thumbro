<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Backend;

use MediaWiki\Extension\Thumbro\Backend\CommandPlan;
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

	/** @dataProvider provideDestinations */
	public function testOutputHasTheExtensionOfTheDestination( string $dstPath, string $expected ): void {
		$this->assertSame( $expected, CommandPlan::outputFor( $dstPath ) );
	}

	public static function provideDestinations(): array {
		return [
			'webp' => [ '/tmp/transform_1.webp', 'thumbnail.webp' ],
			'avif' => [ '/tmp/transform_1.avif', 'thumbnail.avif' ],
			'other' => [ '/tmp/transform_1.JPG', 'thumbnail.jpg' ],
			'none' => [ '/tmp/transform_1', 'thumbnail.webp' ],
		];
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
