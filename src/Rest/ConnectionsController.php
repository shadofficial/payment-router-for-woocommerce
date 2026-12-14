<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Contracts\SupportsWebhooks;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Persistence\PersistenceException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Connections, and the separate write-only route for their credentials.
 *
 * @internal
 *
 * Credentials are a different route on purpose. There is no request body in
 * which a label and an API key travel together, so an ordinary edit cannot
 * blank a key, and a client that logs request bodies does not log a key every
 * time someone renames an account.
 *
 * Nothing here can read a credential back. That is not an oversight: a
 * write-only secret is one that a compromised admin session can replace but
 * cannot exfiltrate.
 */
final class ConnectionsController {

	public function __construct(
		private readonly ConnectionRepository $connections,
		private readonly CredentialStore $credentials,
		private readonly ConnectionPresenter $presenter,
		private readonly ConnectionRequest $mapper,
		private readonly ProviderRegistryInterface $providers
	) {}

	/**
	 * @param non-falsy-string $restNamespace REST namespace to register under.
	 */
	public function registerRoutes( string $restNamespace ): void {
		register_rest_route(
			$restNamespace,
			'/connections',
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
			'/connections/(?P<uuid>[a-zA-Z0-9\-]{1,36})',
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

		register_rest_route(
			$restNamespace,
			'/connections/(?P<uuid>[a-zA-Z0-9\-]{1,36})/credentials',
			[
				[
					'methods'             => 'PUT',
					'callback'            => [ $this, 'storeCredentials' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
				[
					'methods'             => 'DELETE',
					'callback'            => [ $this, 'forgetCredentials' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
			]
		);
	}

	public function index(): WP_REST_Response {
		$connections  = $this->connections->all();
		$credentialed = [];
		$configs      = [];
		$webhookUrls  = [];
		$modes        = [];
		$storedModes  = [];

		foreach ( $connections as $connection ) {
			$uuid                  = $connection->uuid();
			$credentialed[ $uuid ] = $this->credentials->hasSecrets( $uuid );
			$configs[ $uuid ]      = $this->credentials->publicConfigFor( $uuid );
			$webhookUrls[ $uuid ]  = $this->webhookUrl( $connection->providerId(), $uuid );
			$modes[ $uuid ]        = $this->credentials->modeFor( $uuid );
			$storedModes[ $uuid ]  = $this->credentials->storedModes( $uuid );
		}

		return new WP_REST_Response(
			$this->presenter->presentMany(
				$connections,
				$credentialed,
				$configs,
				$webhookUrls,
				$modes,
				$storedModes
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function show( WP_REST_Request $request ) {
		$uuid       = (string) $request->get_param( 'uuid' );
		$connection = $this->connections->findByUuid( $uuid );

		if ( null === $connection ) {
			return $this->notFound();
		}

		return new WP_REST_Response(
			$this->presenter->present(
				$connection,
				$this->credentials->hasSecrets( $uuid ),
				$this->credentials->publicConfigFor( $uuid ),
				$this->webhookUrl( $connection->providerId(), $uuid ),
				$this->credentials->modeFor( $uuid ),
				$this->credentials->storedModes( $uuid )
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		try {
			$connection = $this->mapper->toDomain( $this->body( $request ), wp_generate_uuid4() );
			$this->connections->save( $connection );
		} catch ( InvalidRequestException $error ) {
			return $this->badRequest( $error );
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		return new WP_REST_Response( $this->presenter->present( $connection, false ), 201 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function update( WP_REST_Request $request ) {
		$uuid = (string) $request->get_param( 'uuid' );

		if ( null === $this->connections->findByUuid( $uuid ) ) {
			return $this->notFound();
		}

		try {
			$connection = $this->mapper->toDomain( $this->body( $request ), $uuid );
			$this->connections->save( $connection );
		} catch ( InvalidRequestException $error ) {
			return $this->badRequest( $error );
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		return new WP_REST_Response(
			$this->presenter->present(
				$connection,
				$this->credentials->hasSecrets( $uuid ),
				$this->credentials->publicConfigFor( $uuid ),
				$this->webhookUrl( $connection->providerId(), $uuid ),
				$this->credentials->modeFor( $uuid ),
				$this->credentials->storedModes( $uuid )
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function destroy( WP_REST_Request $request ) {
		$uuid = (string) $request->get_param( 'uuid' );

		if ( null === $this->connections->findByUuid( $uuid ) ) {
			return $this->notFound();
		}

		try {
			$this->connections->delete( $uuid );
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		return new WP_REST_Response( [ 'deleted' => true ], 200 );
	}

	/**
	 * Replace the stored credentials.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function storeCredentials( WP_REST_Request $request ) {
		$uuid = (string) $request->get_param( 'uuid' );

		if ( null === $this->connections->findByUuid( $uuid ) ) {
			return $this->notFound();
		}

		$body    = $this->body( $request );
		$secrets = $body['secrets'] ?? null;

		// Which key set is being written. Defaults to test rather than live:
		// a client that forgets to say should not be able to replace the
		// credentials that take real money.
		$mode = 'live' === ( $body['mode'] ?? null ) ? 'live' : 'test';

		if ( ! is_array( $secrets ) || [] === $secrets ) {
			return new WP_Error(
				'prwc_missing_secrets',
				__( 'The "secrets" field must be a non-empty object.', 'payment-router-for-woocommerce' ),
				[ 'status' => 400 ]
			);
		}

		try {
			// Merge, not replace. The form cannot show what is already
			// stored -- secrets are write-only -- so it sends blanks for the
			// fields the merchant did not touch, and replacing wholesale
			// would erase them.
			$this->credentials->mergeSecrets( $uuid, $secrets, $mode );

			if ( isset( $body['public_config'] ) && is_array( $body['public_config'] ) ) {
				$this->credentials->storePublicConfig( $uuid, $body['public_config'] );
			}
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		// The field NAMES come back so a client can confirm what it sent landed.
		// The values do not: this endpoint is write-only by design.
		return new WP_REST_Response(
			[
				'updated' => true,
				'fields'  => array_keys( $secrets ),
			],
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function forgetCredentials( WP_REST_Request $request ) {
		$uuid = (string) $request->get_param( 'uuid' );

		if ( null === $this->connections->findByUuid( $uuid ) ) {
			return $this->notFound();
		}

		try {
			$this->credentials->forget( $uuid );
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		return new WP_REST_Response( [ 'updated' => true ], 200 );
	}

	/**
	 * The endpoint this connection's provider should call.
	 *
	 * Empty for a provider that sends no webhooks, so the admin does not
	 * display an address nothing will ever call -- which would look like
	 * something the merchant had failed to configure.
	 */
	private function webhookUrl( string $providerId, string $uuid ): string {
		$provider = $this->providers->get( $providerId );

		if ( ! $provider instanceof SupportsWebhooks ) {
			return '';
		}

		return esc_url_raw( rest_url( RestRoutes::NAMESPACE . '/webhooks/' . $uuid ) );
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
			'prwc_connection_not_found',
			__( 'No connection with that identifier.', 'payment-router-for-woocommerce' ),
			[ 'status' => 404 ]
		);
	}

	private function badRequest( InvalidRequestException $error ): WP_Error {
		return new WP_Error( $error->errorCode(), $error->getMessage(), [ 'status' => 400 ] );
	}

	/**
	 * Storage failures return a generic message. The exception text names
	 * tables and columns, which is not something an API should narrate.
	 */
	private function storageError( PersistenceException $error ): WP_Error {
		unset( $error );

		return new WP_Error(
			'prwc_storage_error',
			__( 'The change could not be saved.', 'payment-router-for-woocommerce' ),
			[ 'status' => 500 ]
		);
	}
}
