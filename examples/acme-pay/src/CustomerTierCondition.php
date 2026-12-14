<?php
declare( strict_types=1 );

namespace Acme\Pay;

use PRWC\Contracts\ConditionInterface;
use PRWC\Domain\RoutingContext;

/**
 * Route on a fact the router itself knows nothing about.
 *
 * The point of this example: a condition can be written against data this
 * plugin has never heard of. "Customer tier" comes from some CRM or
 * membership plugin, which puts it on the routing context through the
 * prwc_routing_context filter. The router stores the rule, shows it in the
 * builder and evaluates it, without a line of code about tiers.
 *
 * It also demonstrates the three-state return, which is the part most easily
 * got wrong.
 */
final class CustomerTierCondition implements ConditionInterface {

	private const TIERS = [ 'bronze', 'silver', 'gold' ];

	public function id(): string {
		// Namespaced, because this shares a registry with every other add-on
		// and with the router's own conditions. A bare "tier" is a collision
		// waiting for the second plugin that thinks of it.
		return 'acme_customer_tier';
	}

	public function label(): string {
		return 'Customer tier';
	}

	/**
	 * What a valid stored value looks like.
	 *
	 * The rule builder renders from this. Nothing in the admin bundle knows
	 * this condition exists; it draws a multi-select because the schema says
	 * the field is an array with an enum, and that is the whole mechanism.
	 *
	 * @return array<string, mixed>
	 */
	public function valueSchema(): array {
		return [
			'type'   => 'object',
			'fields' => [
				'tiers' => [
					'type'     => 'array',
					'label'    => 'Tiers',
					'required' => true,
					'items'    => [
						'type' => 'string',
						'enum' => self::TIERS,
					],
					'help'     => 'Match carts belonging to any of these tiers.',
				],
			],
		];
	}

	/**
	 * True, false, or null -- and the difference matters.
	 *
	 * A guest checkout has no tier at all. That is not "the customer is not
	 * gold"; it is "there is no answer to this question for this cart", and
	 * the engine records the two differently. Returning false here would tell
	 * a merchant their rule did not match, when the truth is that it could
	 * not be evaluated -- which calls for a different fix.
	 *
	 * Note what this does not do: trust its stored value. Rules outlive the
	 * code that wrote them, so the value is checked rather than assumed.
	 *
	 * @param mixed $value Stored configuration, shape per valueSchema().
	 */
	public function evaluate( mixed $value, RoutingContext $context ): ?bool {
		$tier = $context->extraValue( 'customer_tier' );

		if ( ! is_string( $tier ) || '' === $tier ) {
			// Nobody put a tier on this context: a guest, or the CRM plugin
			// is inactive. Unanswerable, not false.
			return null;
		}

		if ( ! is_array( $value ) ) {
			return false;
		}

		$wanted = $value['tiers'] ?? null;

		if ( ! is_array( $wanted ) || [] === $wanted ) {
			// Configured but empty. A definite "no": the merchant selected
			// nothing, so nothing matches.
			return false;
		}

		return in_array( $tier, array_map( 'strval', $wanted ), true );
	}
}
