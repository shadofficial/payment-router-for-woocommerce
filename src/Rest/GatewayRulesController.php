<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use PRWC\Domain\ConditionAssignment;
use PRWC\Persistence\GatewayRuleStore;
use PRWC\Persistence\PersistenceException;
use PRWC\Platform\WordPress\Checkout\GatewayCatalogue;
use PRWC\Routing\Gateways\GatewayRule;

/**
 * REST endpoints for the payment method rules.
 *
 * @internal
 *
 * The list is read and saved whole: order matters, every matching rule
 * applies, and a whole-list write cannot leave half a reorder behind.
 */
final class GatewayRulesController {

	public function __construct(
		private readonly GatewayRuleStore $store,
		private readonly GatewayCatalogue $catalogue,
		private readonly GatewayRuleRequest $mapper
	) {}

	/**
	 * @param non-falsy-string $restNamespace REST namespace to register under.
	 */
	public function registerRoutes( string $restNamespace ): void {
		register_rest_route(
			$restNamespace,
			'/gateway-rules',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'index' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
				[
					'methods'             => 'PUT',
					'callback'            => [ $this, 'replace' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
			]
		);
	}

	public function index(): WP_REST_Response {
		return new WP_REST_Response( $this->payload( $this->store->all() ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function replace( WP_REST_Request $request ) {
		$body  = $request->get_json_params();
		$known = array_column( $this->catalogue->all(), 'id' );

		try {
			$rules = $this->mapper->toDomain( is_array( $body ) ? ( $body['rules'] ?? null ) : null, $known );
			$this->store->replace( $rules );
		} catch ( InvalidRequestException $error ) {
			return new WP_Error( $error->errorCode(), $error->getMessage(), [ 'status' => 400 ] );
		} catch ( PersistenceException $error ) {
			unset( $error );

			return new WP_Error(
				'prwc_storage_error',
				__( 'The change could not be saved.', 'payment-router-for-woocommerce' ),
				[ 'status' => 500 ]
			);
		}

		return new WP_REST_Response( $this->payload( $rules ), 200 );
	}

	/**
	 * @param list<GatewayRule> $rules The rules.
	 *
	 * @return array<string, mixed>
	 */
	private function payload( array $rules ): array {
		return [
			'rules'    => array_map( [ $this, 'present' ], $rules ),
			'gateways' => $this->catalogue->all(),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function present( GatewayRule $rule ): array {
		return [
			'uuid'        => $rule->uuid(),
			'label'       => $rule->label(),
			'enabled'     => $rule->isEnabled(),
			'match_type'  => $rule->matchType()->value,
			'action'      => $rule->action()->value,
			'gateway_ids' => $rule->gatewayIds(),
			'conditions'  => array_map(
				static fn ( ConditionAssignment $condition ): array => [
					'condition_id' => $condition->conditionId(),
					'value'        => $condition->value(),
				],
				$rule->conditions()
			),
		];
	}
}
