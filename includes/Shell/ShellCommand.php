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
	 * @param array<string|int,string> $args Flags for the command, or its arguments for 'argv'.
	 * @param string $input
	 * @param string $output
	 * @param string $style Argument flattening style: 'vips', 'libwebp' or 'argv'.
	 */
	public function __construct(
		private string $command,
		private array $args,
		private string $input,
		private string $output,
		private string $style = 'vips',
	) {
	}

	/**
	 * A command whose arguments fit neither style, such as `vips rot <input> <output> d90`. They
	 * are passed as they are, and name its input and output themselves.
	 */
	public static function argv( string $command, string ...$args ): self {
		return new self( $command, $args, '', '', 'argv' );
	}

	/** @return string[] The command and its arguments, unescaped. */
	public function toArgv(): array {
		if ( $this->style === 'argv' ) {
			return [ $this->command, ...$this->args ];
		}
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
