<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend;

use MediaWiki\Extension\Thumbro\Shell\ShellCommand;
use Shellbox\Shellbox;

/**
 * An ordered list of shell commands planned for one transform. They run together, in one boxed
 * command: the first reads SOURCE, the last writes outputFor(), and any file passed between them
 * stays in the box.
 *
 * The {@see EncodePipeline} is a pure planner: it builds a CommandPlan but never executes it.
 * {@see CommandPlanRunner} executes any plan uniformly. An empty plan is the
 * "nothing to do — let core continue" signal (e.g. no available encoder).
 */
readonly class CommandPlan {

	/** Boxed name of the source image. Has no extension, as libvips detects the format itself. */
	public const string SOURCE = 'source';

	/**
	 * @param ShellCommand[] $commands
	 */
	private function __construct(
		private array $commands,
	) {
	}

	/**
	 * Boxed name of the finished thumbnail. libvips picks the output format by the extension, so it
	 * has the destination's, or the file's bytes would not match its name.
	 */
	public static function outputFor( string $dstPath ): string {
		$extension = strtolower( pathinfo( $dstPath, PATHINFO_EXTENSION ) );
		return 'thumbnail.' . ( $extension === '' ? 'webp' : $extension );
	}

	public static function empty(): self {
		return new self( [] );
	}

	public static function of( ShellCommand ...$commands ): self {
		return new self( array_values( $commands ) );
	}

	public function isEmpty(): bool {
		return $this->commands === [];
	}

	/** @return ShellCommand[] */
	public function getCommands(): array {
		return $this->commands;
	}

	/** The escaped shell command line that runs the commands in order, stopping at a failure. */
	public function toCommandLine(): string {
		$lines = array_map(
			static fn ( ShellCommand $command ): string => Shellbox::escape( $command->toArgv() ),
			$this->commands
		);
		// Grouped so that a redirection added to the end applies to every command.
		return count( $lines ) > 1 ? '( ' . implode( ' && ', $lines ) . ' )' : implode( '', $lines );
	}
}
