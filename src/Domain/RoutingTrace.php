<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * The ordered record of how a decision was reached.
 *
 * PUBLIC API.
 *
 * Every rule the engine considered appears here, including the ones that did
 * not match. "Why did this order go to the wrong account?" is unanswerable
 * from a decision alone, and that question is the whole support burden of a
 * routing plugin.
 *
 * Immutable: appending returns a new trace, so a decision cannot be edited
 * after the fact by anything holding a reference to it.
 *
 * @api
 */
final class RoutingTrace {

	/**
	 * @param list<TraceEntry> $entries Evaluation record, in evaluation order.
	 */
	private function __construct(
		private readonly array $entries
	) {}

	public static function empty(): self {
		return new self( [] );
	}

	public function with( TraceEntry $entry ): self {
		return new self( [ ...$this->entries, $entry ] );
	}

	/**
	 * @return list<TraceEntry>
	 */
	public function entries(): array {
		return $this->entries;
	}

	public function count(): int {
		return count( $this->entries );
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function toArray(): array {
		return array_map(
			static fn ( TraceEntry $entry ): array => $entry->toArray(),
			$this->entries
		);
	}
}
