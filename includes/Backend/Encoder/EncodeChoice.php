<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Backend\Encoder;

/** The resolved encode-list entry the router selected for a file. */
readonly class EncodeChoice {
	/**
	 * @param string $encoder
	 * @param array<string,bool> $when
	 * @param array<string,string> $options
	 */
	public function __construct(
		public string $encoder,
		public array $when,
		public array $options,
	) {
	}
}
