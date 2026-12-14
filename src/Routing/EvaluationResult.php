<?php
declare( strict_types=1 );

namespace PRWC\Routing;

use PRWC\Domain\TraceOutcome;

/**
 * Outcome of evaluating one rule, with enough detail to explain itself.
 *
 * @internal
 */
final class EvaluationResult {

	private function __construct(
		private readonly TraceOutcome $outcome,
		private readonly string $detail
	) {}

	public static function matched( string $detail = 'all conditions held' ): self {
		return new self( TraceOutcome::Matched, $detail );
	}

	public static function notMatched( string $detail ): self {
		return new self( TraceOutcome::NotMatched, $detail );
	}

	public static function disabled(): self {
		return new self( TraceOutcome::Disabled, 'rule is switched off' );
	}

	public static function unevaluatable( string $detail ): self {
		return new self( TraceOutcome::Unevaluatable, $detail );
	}

	public function isMatch(): bool {
		return TraceOutcome::Matched === $this->outcome;
	}

	public function outcome(): TraceOutcome {
		return $this->outcome;
	}

	public function detail(): string {
		return $this->detail;
	}
}
