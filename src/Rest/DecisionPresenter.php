<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Domain\RoutingDecision;
use PRWC\Domain\TraceEntry;

/**
 * Shapes a RoutingDecision for the simulator.
 *
 * @internal
 *
 * The trace is the product here. A simulator that answered only "this cart
 * routes to Account B" would be useless for the question merchants actually
 * ask, which is "why did it not route to Account A?".
 */
final class DecisionPresenter {

	/**
	 * @return array<string, mixed>
	 */
	public function present( RoutingDecision $decision ): array {
		return [
			'routed'          => $decision->isRouted(),
			'connection_uuid' => $decision->connectionUuid(),
			'rule_uuid'       => $decision->ruleUuid(),
			'reason'          => $decision->reason()->value,
			'context_hash'    => $decision->contextHash(),
			'trace'           => array_map(
				static fn ( TraceEntry $entry ): array => [
					'rule_uuid'  => $entry->ruleUuid(),
					'rule_label' => $entry->ruleLabel(),
					'outcome'    => $entry->outcome()->value,
					'detail'     => $entry->detail(),
				],
				$decision->trace()->entries()
			),
		];
	}
}
