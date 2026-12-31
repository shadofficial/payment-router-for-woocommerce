<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\RuleRepository;
use PRWC\Routing\RoutingEngine;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use PRWC\Domain\RoutingContext;
use PRWC\Persistence\GatewayRuleStore;
use PRWC\Platform\WordPress\Checkout\GatewayCatalogue;
use PRWC\Routing\Gateways\GatewayFilter;
use PRWC\Routing\Gateways\GatewayStep;

/**
 * Answers "where would this cart route, and why?".
 *
 * @internal
 *
 * Runs the real engine over the real stored rules and connections. It does not
 * reimplement the decision, and it must never be allowed to: a simulator that
 * approximates checkout is a simulator that will eventually disagree with it,
 * at which point it stops being evidence and becomes another thing to debug.
 *
 * Side-effect free. Nothing is written, no order exists, and the decision is
 * marked as cart-origin, so it cannot be mistaken for authorisation to charge.
 */
final class SimulatorController {

	public function __construct(
		private readonly RoutingEngine $engine,
		private readonly RuleRepository $rules,
		private readonly ConnectionRepository $connections,
		private readonly SimulationRequest $mapper,
		private readonly DecisionPresenter $presenter,
		private readonly GatewayRuleStore $gatewayRules,
		private readonly GatewayFilter $gatewayFilter,
		private readonly GatewayCatalogue $catalogue
	) {}

	/**
	 * @param non-falsy-string $restNamespace REST namespace to register under.
	 */
	public function registerRoutes( string $restNamespace ): void {
		register_rest_route(
			$restNamespace,
			'/simulate',
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'simulate' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
			]
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function simulate( WP_REST_Request $request ) {
		$params = $request->get_json_params();

		try {
			$context = $this->mapper->toContext( is_array( $params ) ? $params : [] );
		} catch ( InvalidRequestException $error ) {
			return new WP_Error( $error->errorCode(), $error->getMessage(), [ 'status' => 400 ] );
		}

		$decision = $this->engine->decide( $context, $this->rules->all(), $this->connections->all() );

		return new WP_REST_Response(
			[
				'decision' => $this->presenter->present( $decision ),
				// Echoed back so a merchant comparing a simulation with a real
				// order can see exactly which facts produced the decision,
				// including the ones they did not set.
				'context'  => $context->toArray(),
				'gateways' => $this->gateways( $context ),
			],
			200
		);
	}

	/**
	 * Which payment methods this cart would be offered.
	 *
	 * Starts from the methods switched on in WooCommerce. A method can still
	 * hide itself at checkout for reasons of its own -- a currency it does not
	 * take, say -- which no simulation can know.
	 *
	 * @return array<string, mixed>
	 */
	private function gateways( RoutingContext $context ): array {
		$enabled = $this->catalogue->enabledIds();
		$result  = $this->gatewayFilter->apply( $this->gatewayRules->all(), $context, $enabled );

		return [
			'enabled' => $enabled,
			'visible' => $result->visible,
			'steps'   => array_map( static fn ( GatewayStep $step ): array => $step->toArray(), $result->steps ),
		];
	}
}
