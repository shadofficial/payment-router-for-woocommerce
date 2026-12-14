<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

use PRWC\Domain\RoutingContext;

/**
 * One thing a rule can test about a cart.
 *
 * PUBLIC API, frozen at 1.0. Add-ons implement this and register through
 * Hooks::REGISTER_CONDITIONS. Per the rules in this namespace's README, it can
 * never gain a method: a new capability becomes a separate interface.
 *
 * Stateless by design: the registry holds one instance per condition id, and
 * the rule's stored value arrives as an argument. A condition that held
 * per-rule state would have to be cloned per rule, and two rules sharing a
 * mutated instance is the kind of bug that only appears under concurrency.
 *
 * @api
 */
interface ConditionInterface {

	/**
	 * Stable identifier, stored with every rule that uses this condition.
	 *
	 * Changing it orphans existing rules, which then silently stop matching.
	 * Vendor-prefix anything an add-on registers.
	 */
	public function id(): string;

	/**
	 * Short merchant-facing name, in English.
	 *
	 * Untranslated on purpose: this layer is framework-free and has no
	 * translation function available. The admin layer localises it.
	 */
	public function label(): string;

	/**
	 * Declarative description of what a valid stored value looks like.
	 *
	 * Drives the rule builder, so a condition appears in the UI without the UI
	 * knowing anything about it.
	 *
	 * @return array<string, mixed>
	 */
	public function valueSchema(): array;

	/**
	 * Decide whether this condition holds.
	 *
	 * Three answers, not two:
	 *
	 *   true   The condition holds for this cart.
	 *   false  It does not hold. A definite answer.
	 *   null   It cannot be answered for this cart -- the fact this condition
	 *          depends on is absent, not merely different. A condition about
	 *          the customer's account, evaluated for a guest, is null rather
	 *          than false.
	 *
	 * The distinction is not cosmetic. Under `match_type: any`, a rule whose
	 * conditions all returned false did not match, while one where some could
	 * not be evaluated is reported as unevaluatable -- and those call for
	 * different fixes when a merchant asks why a rule never fires. Returning
	 * false for "I cannot tell" throws that information away.
	 *
	 * Must not throw, and must not assume the value is well-formed: stored
	 * values outlive the code that wrote them. A throw is contained -- the
	 * engine catches it and records the condition as unevaluatable rather
	 * than letting an add-on take checkout down -- but that is damage
	 * limitation, not an interface. Return null to say so deliberately.
	 *
	 * @param mixed $value Stored configuration, shape per valueSchema().
	 *
	 * @return bool|null True, false, or null when it cannot be answered.
	 */
	public function evaluate( mixed $value, RoutingContext $context ): ?bool;
}
