<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress;

/**
 * Outcome of an environment check.
 *
 * @internal
 */
final class RequirementsResult {

	/**
	 * @param string $message Translated, customer-safe explanation. Empty when satisfied.
	 */
	private function __construct(
		private readonly bool $satisfied,
		private readonly string $message
	) {}

	public static function satisfied(): self {
		return new self( true, '' );
	}

	public static function failed( string $message ): self {
		return new self( false, $message );
	}

	public function isSatisfied(): bool {
		return $this->satisfied;
	}

	public function message(): string {
		return $this->message;
	}
}
