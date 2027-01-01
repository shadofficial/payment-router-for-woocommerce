<?php
declare( strict_types=1 );

namespace PRWC\Routing\Gateways;

/**
 * The payment methods left on offer, and how each rule got there.
 *
 * @internal
 */
final class GatewayFilterResult {

	/**
	 * @param list<string>      $visible Payment method ids still offered.
	 * @param list<GatewayStep> $steps   One entry per rule, in order.
	 */
	public function __construct(
		public readonly array $visible,
		public readonly array $steps
	) {}

	/**
	 * @return list<GatewayStep>
	 */
	public function skipped(): array {
		return array_values(
			array_filter(
				$this->steps,
				static fn ( GatewayStep $step ): bool => GatewayStep::SKIPPED === $step->outcome
			)
		);
	}
}
