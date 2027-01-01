<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Contracts\ChoosesPaymentMethods;
use PRWC\Contracts\DescribesCredentials;
use PRWC\Contracts\IdentifiesAccounts;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Contracts\SupportsWebhooks;
use PRWC\Domain\Connection;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Persistence\PersistenceException;
use PRWC\Support\Logging\LoggerInterface;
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
		private readonly ProviderRegistryInterface $providers,
		private readonly LoggerInterface $logger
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

		// Asks the provider again whose account each stored key set opens.
		// POST, not GET: it calls the provider and writes the answer.
		register_rest_route(
			$restNamespace,
			'/connections/(?P<uuid>[a-zA-Z0-9\-]{1,36})/identity',
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'refreshIdentity' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
				],
			]
		);

		// The account's sets of payment methods, and which one it uses, per
		// key set. GET asks the provider; PUT saves a choice after checking
		// it is one of them.
		register_rest_route(
			$restNamespace,
			'/connections/(?P<uuid>[a-zA-Z0-9\-]{1,36})/payment-methods',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ $this, 'paymentMethods' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
					'args'                => [
						'mode' => [
							'type'     => 'string',
							'enum'     => [ ModeConfig::TEST, ModeConfig::LIVE ],
							'required' => true,
						],
					],
				],
				[
					'methods'             => 'PUT',
					'callback'            => [ $this, 'choosePaymentMethods' ],
					'permission_callback' => [ Permissions::class, 'manageRouting' ],
					'args'                => [
						'mode'   => [
							'type'     => 'string',
							'enum'     => [ ModeConfig::TEST, ModeConfig::LIVE ],
							'required' => true,
						],
						'choice' => [
							'type'      => 'string',
							'required'  => true,
							'maxLength' => 120,
						],
					],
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
		$uuid       = (string) $request->get_param( 'uuid' );
		$connection = $this->connections->findByUuid( $uuid );

		if ( null === $connection ) {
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
			$stored = $this->credentials->publicConfigFor( $uuid );

			// Merge, not replace. The form cannot show what is already
			// stored -- secrets are write-only -- so it sends blanks for the
			// fields the merchant did not touch, and replacing wholesale
			// would erase them.
			$this->credentials->mergeSecrets( $uuid, $secrets, $mode );

			// Public values are saved for the key set being written, never
			// over the other one: storing live keys without switching to them
			// used to replace the publishable key the test keys were paying
			// with. Which set takes payments only changes when the form says.
			$incoming = isset( $body['public_config'] ) && is_array( $body['public_config'] )
				? $body['public_config']
				: [];
			$active   = isset( $incoming['mode'] )
				? ( 'live' === $incoming['mode'] ? 'live' : 'test' )
				: ModeConfig::activeMode( $stored );

			$config = ModeConfig::withValues(
				$stored,
				$mode,
				$this->publicValues( $connection, $incoming ),
				$active
			);

			// The account details are the server's: carried over, then
			// refreshed for the keys just saved.
			$records = $this->identify( $connection, IdentityRecords::from( $stored ), [ $mode ] );

			$this->credentials->storePublicConfig( $uuid, IdentityRecords::into( $config, $records ) );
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
	 * Ask the provider again whose account each stored key set opens.
	 *
	 * For accounts whose keys were saved before the provider could be asked,
	 * or after the provider was unreachable.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function refreshIdentity( WP_REST_Request $request ) {
		$uuid       = (string) $request->get_param( 'uuid' );
		$connection = $this->connections->findByUuid( $uuid );

		if ( null === $connection ) {
			return $this->notFound();
		}

		try {
			$stored  = $this->credentials->publicConfigFor( $uuid );
			$records = $this->identify( $connection, IdentityRecords::from( $stored ), [ CredentialStore::MODE_TEST, CredentialStore::MODE_LIVE ] );

			$this->credentials->storePublicConfig( $uuid, IdentityRecords::into( $stored, $records ) );
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		return $this->show( $request );
	}

	/**
	 * The account's sets of payment methods for one key set.
	 *
	 * `available` is false, with a reason, when there is nothing to choose
	 * from: the provider has no such feature, there are no keys for the mode,
	 * or the provider could not be asked. The admin then says so instead of
	 * showing an empty list.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function paymentMethods( WP_REST_Request $request ) {
		$uuid       = (string) $request->get_param( 'uuid' );
		$mode       = ModeConfig::LIVE === $request->get_param( 'mode' ) ? ModeConfig::LIVE : ModeConfig::TEST;
		$connection = $this->connections->findByUuid( $uuid );

		if ( null === $connection ) {
			return $this->notFound();
		}

		try {
			$choices = $this->choicesFor( $connection, $mode );
			$stored  = ModeConfig::forMode( $this->credentials->publicConfigFor( $uuid ), $mode );
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		if ( is_string( $choices ) ) {
			return new WP_REST_Response(
				[
					'available' => false,
					'reason'    => $choices,
				],
				200
			);
		}

		$selected = $stored[ ChoosesPaymentMethods::CONFIG_KEY ] ?? '';

		return new WP_REST_Response(
			[
				'available' => true,
				'choices'   => $choices,
				'selected'  => $selected,
			],
			200
		);
	}

	/**
	 * Save which set of payment methods one key set uses.
	 *
	 * An empty choice goes back to the account's default. Anything else must
	 * be one of the sets the provider lists for those keys right now: the id
	 * reaches the browser and the payment, so it is never taken on trust.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function choosePaymentMethods( WP_REST_Request $request ) {
		$uuid       = (string) $request->get_param( 'uuid' );
		$mode       = ModeConfig::LIVE === $request->get_param( 'mode' ) ? ModeConfig::LIVE : ModeConfig::TEST;
		$choice     = trim( (string) $request->get_param( 'choice' ) );
		$connection = $this->connections->findByUuid( $uuid );

		if ( null === $connection ) {
			return $this->notFound();
		}

		try {
			if ( '' !== $choice ) {
				$choices = $this->choicesFor( $connection, $mode );
				$known   = is_array( $choices ) && in_array( $choice, array_column( $choices, 'id' ), true );

				if ( ! $known ) {
					return new WP_Error(
						'prwc_unknown_payment_methods',
						__( 'That set of payment methods was not found on this account. Reload the list and choose again.', 'payment-router-for-woocommerce' ),
						[ 'status' => 400 ]
					);
				}
			}

			$this->credentials->storePublicConfig(
				$uuid,
				ModeConfig::withValue(
					$this->credentials->publicConfigFor( $uuid ),
					$mode,
					ChoosesPaymentMethods::CONFIG_KEY,
					'' === $choice ? null : $choice
				)
			);
		} catch ( PersistenceException $error ) {
			return $this->storageError( $error );
		}

		return new WP_REST_Response( [ 'selected' => $choice ], 200 );
	}

	/**
	 * The provider's sets of payment methods for one key set, or why not.
	 *
	 * @return list<array{id: string, name: string, default: bool, methods: list<string>}>|string
	 *         The sets, or 'unsupported', 'no_keys' or 'unavailable'.
	 *
	 * @throws PersistenceException When stored credentials will not decrypt.
	 */
	private function choicesFor( Connection $connection, string $mode ): array|string {
		$provider = $this->providers->get( $connection->providerId() );

		if ( ! $provider instanceof ChoosesPaymentMethods ) {
			return 'unsupported';
		}

		$secrets = $this->credentials->secretsForMode( $connection->uuid(), $mode );

		if ( [] === $secrets ) {
			return 'no_keys';
		}

		$choices = $provider->paymentMethodChoices( $secrets );

		if ( null === $choices ) {
			$this->logger->warning(
				'The payment provider did not list the account\'s payment methods.',
				[
					'connection_uuid' => $connection->uuid(),
					'mode'            => $mode,
				]
			);

			return 'unavailable';
		}

		return $choices;
	}

	/**
	 * The public credential values a request may save: only fields the
	 * provider declares and does not mark secret.
	 *
	 * An allowlist, so a request cannot write settings the server owns -- a
	 * payment method choice, say, which is only accepted after checking it
	 * with the provider. A provider that does not describe its credentials
	 * keeps the behaviour it had: any plain value is accepted.
	 *
	 * @param array<string, mixed> $incoming The request's public configuration.
	 *
	 * @return array<string, string>
	 */
	private function publicValues( Connection $connection, array $incoming ): array {
		$provider = $this->providers->get( $connection->providerId() );
		$allowed  = null;

		if ( $provider instanceof DescribesCredentials ) {
			$allowed = [];

			foreach ( $provider->credentialFields() as $name => $field ) {
				if ( ! $field['secret'] ) {
					$allowed[] = $name;
				}
			}
		}

		$values = [];

		foreach ( $incoming as $key => $value ) {
			if ( ! is_string( $key ) || ! is_scalar( $value ) || 'mode' === $key ) {
				continue;
			}

			if ( null === $allowed || in_array( $key, $allowed, true ) ) {
				$values[ $key ] = trim( (string) $value );
			}
		}

		return $values;
	}

	/**
	 * Update the account details for some modes, from the provider.
	 *
	 * A provider that cannot identify accounts leaves the records as they
	 * were, which for every provider but one that gained the ability is none.
	 *
	 * Logs that details could not be read, with the connection and the mode.
	 * Never the account's name or id: the log is not where a merchant reads
	 * those, and keeping it free of them keeps it free of anything a provider
	 * might one day put in a name.
	 *
	 * @param array<string, array<string, mixed>> $records Current records.
	 * @param list<string>                        $modes   Modes to ask about.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @throws PersistenceException When stored credentials will not decrypt.
	 */
	private function identify( Connection $connection, array $records, array $modes ): array {
		$provider = $this->providers->get( $connection->providerId() );

		if ( ! $provider instanceof IdentifiesAccounts ) {
			return $records;
		}

		foreach ( $modes as $mode ) {
			$secrets  = $this->credentials->secretsForMode( $connection->uuid(), $mode );
			$identity = [] === $secrets ? null : $provider->identifyAccount( $secrets );

			if ( [] !== $secrets && null === $identity ) {
				$this->logger->warning(
					'The payment provider did not say which account these credentials belong to.',
					[
						'connection_uuid' => $connection->uuid(),
						'mode'            => $mode,
					]
				);
			}

			$records = IdentityRecords::record( $records, $mode, [] !== $secrets, $identity );
		}

		return $records;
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
