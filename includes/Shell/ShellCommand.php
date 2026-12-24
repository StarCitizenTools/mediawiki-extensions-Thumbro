<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Shell;

/**
 * One command of a {@see \MediaWiki\Extension\Thumbro\Backend\CommandPlan}. Its input and output
 * are names of files in the working directory of the boxed command that the plan runs as,
 * optionally followed by a vips "[key=value]" option suffix.
 */
readonly class ShellCommand {

	/**
	 * @param string $command Binary to run.
	 * @param array<string,string> $args Flags for the command.
	 * @param string $input
	 * @param string $output
	 * @param string $style Argument flattening style: 'vips' or 'libwebp'.
	 */
	public function __construct(
		private string $command,
		private array $args,
		private string $input,
		private string $output,
		private string $style = 'vips',
	) {
	}

	/** @return string[] The command and its arguments, unescaped. */
	public function toArgv(): array {
		if ( $this->style === 'libwebp' ) {
			// libwebp style (gif2webp, cwebp): <command> <flags...> <input> -o <output>
			return [ $this->command, ...$this->makeArguments(), $this->input, '-o', $this->output ];
		}
		// vips: <command> <input> <--flags...> -o <output>
		return [ $this->command, $this->input, ...$this->makeArguments(), '-o', $this->output ];
	}

	/**
	 * Flatten arguments according to the command's argument style.
	 *
	 * @return string[]
	 */
	private function makeArguments(): array {
		$cmdArgs = [];
		if ( $this->style === 'libwebp' ) {
			// Single-dash flags; valued flags render as two tokens "-flag value".
			foreach ( $this->args as $key => $value ) {
				$cmdArgs[] = "-$key";
				if ( $value !== '' && $value !== null && $value !== true ) {
					$cmdArgs[] = (string)$value;
				}
			}
			return $cmdArgs;
		}
		// vips style: "--key" or "--key=value".
		foreach ( $this->args as $key => $value ) {
			$cmdArg = "--$key";
			if ( $value ) {
				$cmdArg .= "=$value";
			}
			$cmdArgs[] = $cmdArg;
		}
		return $cmdArgs;
	}
}
