<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Domain\Rule;
use PRWC\Persistence\PersistenceException;
use PRWC\Persistence\RuleRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Rules, including the reorder route the drag-and-drop builder will use.
 *
 * @internal
 */
final class RulesController {

	public function __construct(
		private readonly RuleRepository $rules,
		private readonly RulePresenter $presenter,
		private readonly RuleRequest $mapper
	) {}

	/**
	 * @param non-falsy-string $restNamespace REST namespace to register under.
	 */
	public function registerRoutes( string $restNamespace ): void {
		register_rest_route(
			$restNamespace,
			'/rules',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'index' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'create' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
			]
		);

		register_rest_route(
			$restNamespace,
			'/rules/reorder',
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'reorder' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
			]
		);

		register_rest_route(
			$restNamespace,
			'/rules/(?P<uuid>[a-zA-Z0-9\-]{1,36})',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'show' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
				[
					'methods'             => 'PUT, PATCH',
					'callback'            => [ $this, 'update' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
				[
					'methods'             => 'DELETE',
					'callback'            => [ $this, 'destroy' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
			]
		);
	}

	public function index(): WP_REST_Response {
		return new WP_REST_Response( $this->presenter->presentMany( $this->rules->all() ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function show( WP_REST_Request $request ) {
		$rule = $this->rules->findByUuid( (string) $request->get_param( 'uuid' ) );

		if ( null === $rule ) {
			return $this->notFound();
		}

		return new WP_REST_Response( $this->presenter->present( $rule ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		try {
			$rule = $this->mapper->toDomain( $this->body( $request ), wp_generate_uuid4() );
			$this->rules->save( $rule );
		} catch ( InvalidRequestException $error ) {
			return $this->badRequest( $error );
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		return new WP_REST_Response( $this->presenter->present( $rule ), 201 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function update( WP_REST_Request $request ) {
		$uuid = (string) $request->get_param( 'uuid' );

		if ( null === $this->rules->findByUuid( $uuid ) ) {
			return $this->notFound();
		}

		try {
			$rule = $this->mapper->toDomain( $this->body( $request ), $uuid );
			$this->rules->save( $rule );
		} catch ( InvalidRequestException $error ) {
			return $this->badRequest( $error );
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		return new WP_REST_Response( $this->presenter->present( $rule ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function destroy( WP_REST_Request $request ) {
		$uuid = (string) $request->get_param( 'uuid' );

		if ( null === $this->rules->findByUuid( $uuid ) ) {
			return $this->notFound();
		}

		try {
			$this->rules->delete( $uuid );
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		return new WP_REST_Response( [ 'deleted' => true ], 200 );
	}

	/**
	 * Apply a new ordering in one request.
	 *
	 * The whole ordering is sent, not a pair of swapped positions: a reorder
	 * applied as a sequence of individual moves is a sequence of states the
	 * engine could be asked to route against halfway through.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function reorder( WP_REST_Request $request ) {
		$body  = $this->body( $request );
		$order = $body['order'] ?? null;

		if ( ! is_array( $order ) || [] === $order ) {
			return new WP_Error(
				'prwc_missing_order',
				__( 'The "order" field must be a non-empty array of rule identifiers.', 'payment-router-for-woocommerce' ),
				[ 'status' => 400 ]
			);
		}

		$position = 0;

		foreach ( $order as $uuid ) {
			if ( ! is_string( $uuid ) ) {
				return new WP_Error(
					'prwc_invalid_order',
					__( 'The "order" field must contain rule identifiers.', 'payment-router-for-woocommerce' ),
					[ 'status' => 400 ]
				);
			}

			$rule = $this->rules->findByUuid( $uuid );

			// An unknown uuid is skipped rather than failing the whole request:
			// a stale builder tab reordering a list containing a rule someone
			// else deleted should still apply the ordering of the rules that
			// do exist.
			if ( null === $rule ) {
				continue;
			}

			try {
				$this->rules->save( $this->reposition( $rule, $position ) );
			} catch ( InvalidRequestException | PersistenceException $error ) {
				return $error instanceof InvalidRequestException
					? $this->badRequest( $error )
					: $this->storageError( $error );
			}

			++$position;
		}

		return new WP_REST_Response( $this->presenter->presentMany( $this->rules->all() ), 200 );
	}

	/**
	 * @throws InvalidRequestException When the rebuilt rule is rejected.
	 */
	private function reposition( Rule $rule, int $position ): Rule {
		return Rule::create(
			$rule->uuid(),
			$rule->label(),
			$position,
			$rule->connectionUuid(),
			$rule->matchType(),
			$rule->conditions(),
			$rule->isEnabled()
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function body( WP_REST_Request $request ): array {
		$params = $request->get_json_params();

		return is_array( $params ) ? $params : [];
	}

	private function notFound(): WP_Error {
		return new WP_Error(
			'prwc_rule_not_found',
			__( 'No rule with that identifier.', 'payment-router-for-woocommerce' ),
			[ 'status' => 404 ]
		);
	}

	private function badRequest( InvalidRequestException $error ): WP_Error {
		return new WP_Error( $error->errorCode(), $error->getMessage(), [ 'status' => 400 ] );
	}

	private function storageError( PersistenceException $error ): WP_Error {
		unset( $error );

		return new WP_Error(
			'prwc_storage_error',
			__( 'The change could not be saved.', 'payment-router-for-woocommerce' ),
			[ 'status' => 500 ]
		);
	}
}
