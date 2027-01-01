<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Contracts\DescribesCredentials;
use PRWC\Contracts\PaymentProviderInterface;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Contracts\SupportsRefunds;
use PRWC\Contracts\SupportsWebhooks;
use PRWC\Contracts\ChoosesPaymentMethods;
use PRWC\Contracts\IdentifiesAccounts;
use WP_REST_Response;

/**
 * Tells the admin what providers exist and what each one needs.
 *
 * @internal
 *
 * Without this the admin had a free-text box for the provider id, which meant
 * a typo produced a connection that could never take a payment and gave no
 * hint why. The list comes from the live registry, so it is exactly the set
 * the router can actually route to.
 *
 * Capability flags travel with each provider so the admin can stop offering
 * things that will not work -- a refund button for a provider with no
 * SupportsRefunds, a webhook URL for one that sends none.
 */
final class ProvidersController {

	public function __construct(
		private readonly ProviderRegistryInterface $providers
	) {}

	/**
	 * @param non-falsy-string $restNamespace REST namespace to register under.
	 */
	public function registerRoutes( string $restNamespace ): void {
		register_rest_route(
			$restNamespace,
			'/providers',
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
		$providers = [];

		foreach ( $this->providers->all() as $id => $provider ) {
			$providers[] = $this->present( $id, $provider );
		}

		return new WP_REST_Response( $providers, 200 );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function present( string $id, PaymentProviderInterface $provider ): array {
		return [
			'id'                      => $id,
			'label'                   => $provider->label(),
			'credential_fields'       => $this->fields( $provider ),
			'supports_refunds'        => $provider instanceof SupportsRefunds,
			'supports_webhooks'       => $provider instanceof SupportsWebhooks,
			'identifies_accounts'     => $provider instanceof IdentifiesAccounts,
			'chooses_payment_methods' => $provider instanceof ChoosesPaymentMethods,
		];
	}

	/**
	 * A provider that does not describe its credentials still gets a usable
	 * form -- a single secret field -- rather than no form at all.
	 *
	 * @return array<string, array{label: string, secret: bool, required: bool, help: string}>
	 */
	private function fields( PaymentProviderInterface $provider ): array {
		if ( $provider instanceof DescribesCredentials ) {
			return $provider->credentialFields();
		}

		return [
			'secret_key' => [
				'label'    => 'Secret key',
				'secret'   => true,
				'required' => true,
				'help'     => 'This provider does not describe its credentials, so only a single key can be entered here.',
			],
		];
	}
}
