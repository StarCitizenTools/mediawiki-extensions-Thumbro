<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Unit\Shell;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use MediaWiki\Extension\Thumbro\Shell\BoxedShell;
use MediaWiki\Http\HttpRequestFactory;
use MediaWiki\Shell\CommandFactory;
use MediaWiki\Shell\ShellboxClientFactory;
use MediaWikiUnitTestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Shellbox\Command\BoxedCommand;
use Shellbox\Command\BoxedExecutor;
use Shellbox\Command\BoxedResult;
use Shellbox\ShellboxError;
use Throwable;

/**
 * @covers \MediaWiki\Extension\Thumbro\Shell\BoxedShell
 */
class BoxedShellTest extends MediaWikiUnitTestCase {

	private function shell(
		array $urls = [], ?BoxedExecutor $executor = null, ?LoggerInterface $logger = null
	): BoxedShell {
		$commandFactory = $this->createMock( CommandFactory::class );
		$commandFactory->method( 'createBoxed' )->with( 'thumbro' )
			->willReturn( new BoxedCommand( $executor ?? $this->createMock( BoxedExecutor::class ) ) );
		return new BoxedShell(
			$commandFactory,
			new ShellboxClientFactory( $this->createMock( HttpRequestFactory::class ), $urls, 'key' ),
			$logger ?? new NullLogger(),
			[ '/w/LocalSettings.php' ]
		);
	}

	public function testCreateCommandAppliesHardening(): void {
		$command = $this->shell()->createCommand( 'thumbro-test' );

		$this->assertSame( 'thumbro-test', $command->getRouteName() );
		$this->assertTrue( $command->getDisableNetwork() );
		$this->assertTrue( $command->getFirejailDefaultSeccomp() );
		$this->assertTrue( $command->getNoNewPrivs() );
		$this->assertTrue( $command->getPrivateUserNamespace() );
		$this->assertTrue( $command->getPrivateDev() );
		$this->assertSame( '1', $command->getEnvironment()['VIPS_BLOCK_UNTRUSTED'] ?? null );
	}

	public function testCommandCannotReadSecretsOfThisServer(): void {
		$this->assertSame(
			[ '/w/LocalSettings.php' ],
			$this->shell()->createCommand( 'thumbro-test' )->getDisallowedPaths()
		);
	}

	public function testRemoteCommandIsNotSentLocalPaths(): void {
		$shell = $this->shell( [ 'thumbro' => 'http://shellbox.internal/shellbox' ] );
		$this->assertSame( [], $shell->createCommand( 'thumbro-test' )->getDisallowedPaths() );
	}

	/** @dataProvider provideCanRun */
	public function testCanRun( array $urls, string $binary, bool $expected ): void {
		$this->assertSame( $expected, $this->shell( $urls )->canRun( $binary ) );
	}

	public static function provideCanRun(): iterable {
		$url = 'http://shellbox.internal/shellbox';
		yield 'local, present' => [ [], '/bin/sh', true ];
		yield 'local, missing' => [ [], '/no/such/binary', false ];
		yield 'local, not configured' => [ [], '', false ];
		yield 'remote, cannot be checked from here' => [ [ 'thumbro' => $url ], '/no/such/binary', true ];
		yield 'remote through the default server' => [ [ 'default' => $url ], '/no/such/binary', true ];
		yield 'remote, not configured' => [ [ 'thumbro' => $url ], '', false ];
		yield 'opted out of the default server' =>
			[ [ 'default' => $url, 'thumbro' => false ], '/no/such/binary', false ];
	}

	public function testExecuteReturnsResultOfFailedCommand(): void {
		$result = ( new BoxedResult() )->exitCode( 1 );
		$executor = $this->createMock( BoxedExecutor::class );
		$executor->method( 'executeValid' )->willReturn( $result );
		$shell = $this->shell( [], $executor );

		$this->assertSame( $result, $shell->execute( $shell->createCommand( 'thumbro-test' ) ) );
	}

	/** @dataProvider provideExceptions */
	public function testExecuteLogsAndReturnsNullWhenCommandCannotRun( Throwable $exception ): void {
		$executor = $this->createMock( BoxedExecutor::class );
		$executor->method( 'executeValid' )->willThrowException( $exception );
		$logger = $this->createMock( LoggerInterface::class );
		$logger->expects( $this->once() )->method( 'error' );
		$shell = $this->shell( [], $executor, $logger );

		$this->assertNull( $shell->execute( $shell->createCommand( 'thumbro-test' ) ) );
	}

	public static function provideExceptions(): iterable {
		yield 'server error' => [ new ShellboxError( 'Shellbox server returned status code 500' ) ];
		yield 'server unreachable' =>
			[ new ConnectException( 'refused', new Request( 'POST', 'http://shellbox.internal' ) ) ];
	}
}
