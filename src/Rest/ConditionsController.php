<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Contracts\ConditionInterface;
use PRWC\Contracts\ConditionRegistryInterface;
use WP_REST_Response;

/**
 * Describes every registered condition to the rule builder.
 *
 * @internal
 *
 * This is what makes the Phase 4 builder generic. The UI does not know what a
 * currency condition is; it reads the schemas from here and renders fields from
 * them, so an add-on's condition appears in the builder without the builder
 * shipping any code for it.
 *
 * Resolving the registry is what fires Hooks::REGISTER_CONDITIONS, so this
 * endpoint reports exactly what the engine would evaluate with -- not a
 * separately maintained list that could drift from it.
 */
final class ConditionsController {

	public function __construct(
		private readonly ConditionRegistryInterface $registry
	) {}

	/**
	 * @param non-falsy-string $restNamespace REST namespace to register under.
	 */
	public function registerRoutes( string $restNamespace ): void {
		register_rest_route(
			$restNamespace,
			'/conditions',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'index' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
			]
		);
	}

	public function index(): WP_REST_Response {
		$conditions = [];

		foreach ( $this->registry->all() as $id => $condition ) {
			$conditions[] = $this->present( $id, $condition );
		}

		return new WP_REST_Response( $conditions, 200 );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function present( string $id, ConditionInterface $condition ): array {
		return [
			'id'     => $id,
			// Translated here, at the edge. ConditionInterface::label() returns
			// English because the layer it lives in has no translation function
			// -- that is the cost of keeping the engine framework-free, and this
			// is where it is paid.
			'label'  => $condition->label(),
			'schema' => $condition->valueSchema(),
		];
	}
}
