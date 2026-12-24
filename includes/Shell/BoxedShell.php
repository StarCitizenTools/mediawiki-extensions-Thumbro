<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Shell;

use MediaWiki\Shell\CommandFactory;
use MediaWiki\Shell\Shell;
use MediaWiki\Shell\ShellboxClientFactory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use Shellbox\Command\BoxedCommand;
use Shellbox\Command\BoxedResult;
use Shellbox\ShellboxError;

/**
 * Runs every external tool Thumbro uses, as a Shellbox BoxedCommand.
 *
 * A boxed command sees only an otherwise empty working directory holding its declared input
 * files. It runs on this server by default, or on a remote Shellbox server when the wiki
 * configures one for the "thumbro" service (or a default one) in $wgShellboxUrls.
 */
class BoxedShell {

	/** Key of Thumbro's Shellbox server in $wgShellboxUrls. */
	public const string SERVICE = 'thumbro';

	/**
	 * VIPS_BLOCK_UNTRUSTED makes libvips (8.13+) refuse the loaders and savers it does not
	 * consider safe for untrusted data. Those for the formats Thumbro handles are unaffected,
	 * unless libvips was built without cgif and so can only write GIF through ImageMagick.
	 */
	private const array ENVIRONMENT = [
		'IM_CONCURRENCY' => '1',
		'VIPS_BLOCK_UNTRUSTED' => '1',
	];

	/**
	 * @param CommandFactory $commandFactory
	 * @param ShellboxClientFactory $clientFactory
	 * @param LoggerInterface $logger
	 * @param string[] $secretPaths Real paths of files on this server that no tool may read.
	 */
	public function __construct(
		private readonly CommandFactory $commandFactory,
		private readonly ShellboxClientFactory $clientFactory,
		private readonly LoggerInterface $logger,
		private readonly array $secretPaths,
	) {
	}

	/** Whether commands can be run at all: remotely, or on this server if PHP allows it. */
	public function isAvailable(): bool {
		return $this->isRemote() || !Shell::isDisabled();
	}

	/**
	 * Whether a configured binary can be used. A remote server's files cannot be checked from
	 * here, so there any configured path counts as present.
	 */
	public function canRun( string $binary ): bool {
		return $binary !== '' && ( $this->isRemote() || is_executable( $binary ) );
	}

	/**
	 * Create a command with Thumbro's restrictions applied. The restrictions only take effect
	 * where the server running the command has a sandbox that supports them, such as firejail.
	 *
	 * @param string $routeName Identifies the command to administrators of a Shellbox server.
	 */
	public function createCommand( string $routeName ): BoxedCommand {
		$command = $this->commandFactory->createBoxed( self::SERVICE )
			->routeName( $routeName )
			->disableNetwork()
			->firejailDefaultSeccomp()
			->noNewPrivs()
			->privateUserNamespace()
			->privateDev()
			->environment( self::ENVIRONMENT );
		if ( !$this->isRemote() ) {
			// The paths are this server's, so they mean nothing to a remote one.
			$command->disallowedPaths( $this->secretPaths );
		}
		return $command;
	}

	/**
	 * @return BoxedResult|null Null if the command could not be run at all, e.g. because the
	 *   Shellbox server is unreachable. A command that ran and failed returns its result.
	 */
	public function execute( BoxedCommand $command ): ?BoxedResult {
		// createBoxed() does not check this, unlike Shell::command()
		if ( !$this->isAvailable() ) {
			return null;
		}
		try {
			return $command->execute();
		} catch ( ShellboxError | ClientExceptionInterface $e ) {
			$this->logger->error( 'Could not run {route}: {exception}', [
				'route' => $command->getRouteName(),
				'exception' => $e,
			] );
			return null;
		}
	}

	private function isRemote(): bool {
		return $this->clientFactory->isEnabled( self::SERVICE );
	}
}
