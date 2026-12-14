<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Webhooks;

use Throwable;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Contracts\SupportsWebhooks;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Persistence\PersistenceException;
use PRWC\Persistence\WebhookEventRepository;
use PRWC\Support\Logging\LoggerInterface;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Receives provider notifications.
 *
 * @internal
 *
 * One endpoint per connection, because the signing secret is per connection
 * and a single shared endpoint would have to try every secret in turn --
 * which is both slower and a way to confirm, by timing, that a given secret
 * exists.
 *
 * `permission_callback` returns true, and that is correct here rather than a
 * lapse: the caller is a provider's server, which has no WordPress session and
 * no nonce. The HMAC signature over the raw body IS the authentication, and it
 * is stronger than a capability check would be. Everything below treats the
 * request as hostile until that signature verifies.
 *
 * Order of operations matters and is deliberate:
 *
 *   1. Find the connection. Unknown uuid -> 404, nothing else happens.
 *   2. Verify the signature over the RAW body, before parsing it.
 *   3. Only then decode.
 *   4. Claim the event id, so a retried delivery is not processed twice.
 *   5. Act.
 *
 * Parsing before verifying would mean running a JSON decoder on unauthenticated
 * input, and deciding anything before claiming would make retries dangerous.
 */
final class WebhookController {

	public function __construct(
		private readonly ConnectionRepository $connections,
		private readonly CredentialStore $credentials,
		private readonly ProviderRegistryInterface $providers,
		private readonly WebhookEventRepository $events,
		private readonly WebhookProcessor $processor,
		private readonly LoggerInterface $logger
	) {}

	/**
	 * @param non-falsy-string $restNamespace REST namespace to register under.
	 */
	public function registerRoutes( string $restNamespace ): void {
		register_rest_route(
			$restNamespace,
			'/webhooks/(?P<uuid>[a-zA-Z0-9\-]{1,36})',
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'receive' ],
					// Authenticated by signature, not by session. See above.
					'permission_callback' => '__return_true',
				],
			]
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function receive( WP_REST_Request $request ) {
		$uuid       = (string) $request->get_param( 'uuid' );
		$connection = $this->connections->findByUuid( $uuid );

		if ( null === $connection ) {
			// Deliberately indistinguishable from any other unknown route. An
			// endpoint that said "no such connection" would enumerate them.
			return new WP_Error( 'prwc_not_found', __( 'Not found.', 'payment-router-for-woocommerce' ), [ 'status' => 404 ] );
		}

		$provider = $this->providers->get( $connection->providerId() );

		if ( ! $provider instanceof SupportsWebhooks ) {
			return new WP_Error( 'prwc_not_found', __( 'Not found.', 'payment-router-for-woocommerce' ), [ 'status' => 404 ] );
		}

		try {
			$secret = $this->credentials->secretsFor( $uuid )['webhook_secret'] ?? null;
		} catch ( PersistenceException $error ) {
			unset( $error );

			return $this->reject( $uuid, 'credentials_unreadable' );
		}

		if ( ! is_string( $secret ) || '' === $secret ) {
			return $this->reject( $uuid, 'no_webhook_secret' );
		}

		// get_body() is the unmodified request body. Signatures are computed
		// over exact bytes; get_json_params() would hand back a structure that
		// no longer corresponds to them.
		$rawBody = (string) $request->get_body();

		if ( ! $provider->verifyWebhook( $rawBody, $this->headers( $request ), $secret ) ) {
			return $this->reject( $uuid, 'bad_signature' );
		}

		$payload = json_decode( $rawBody, true );

		if ( ! is_array( $payload ) ) {
			return $this->reject( $uuid, 'unparsable_body' );
		}

		$event = $provider->interpretWebhook( $payload );

		if ( null === $event ) {
			// Verified, but not an event this plugin acts on. Acknowledged so
			// the provider stops retrying it.
			return new WP_REST_Response( [ 'ignored' => true ], 200 );
		}

		if ( ! $this->events->claim( $uuid, $event ) ) {
			// Already handled. Acknowledged, because a provider that gets an
			// error for a duplicate keeps retrying it.
			return new WP_REST_Response( [ 'duplicate' => true ], 200 );
		}

		try {
			$this->processor->process( $connection->uuid(), $event );
		} catch ( Throwable $error ) {
			// The event is claimed, so this will not be retried into the same
			// failure. Logged loudly because it now needs a human.
			$this->logger->error(
				'A webhook was verified but could not be processed.',
				[
					'connection_uuid' => $uuid,
					'event_id'        => $event->id(),
					'event_type'      => $event->type()->value,
					'error'           => get_class( $error ),
				]
			);
		}

		return new WP_REST_Response( [ 'received' => true ], 200 );
	}

	/**
	 * @return array<string, string> Lower-cased header names.
	 */
	private function headers( WP_REST_Request $request ): array {
		$headers = [];

		foreach ( $request->get_headers() as $name => $value ) {
			$headers[ strtolower( str_replace( '_', '-', (string) $name ) ) ] = is_array( $value )
				? (string) reset( $value )
				: (string) $value;
		}

		return $headers;
	}

	/**
	 * A uniform rejection.
	 *
	 * Always 401 with the same body, whatever the actual reason. Telling a
	 * caller whether a secret was missing, wrong, or merely stale is telling
	 * an attacker how far they got. The specifics go to the log instead.
	 */
	private function reject( string $uuid, string $reason ): WP_Error {
		$this->logger->warning(
			'Rejected a webhook delivery.',
			[
				'connection_uuid' => $uuid,
				'reason'          => $reason,
			]
		);

		return new WP_Error(
			'prwc_webhook_rejected',
			__( 'Signature verification failed.', 'payment-router-for-woocommerce' ),
			[ 'status' => 401 ]
		);
	}
}
