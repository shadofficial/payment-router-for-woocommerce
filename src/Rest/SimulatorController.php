<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\RuleRepository;
use PRWC\Routing\RoutingEngine;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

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
		private readonly DecisionPresenter $presenter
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
			],
			200
		);
	}
}
