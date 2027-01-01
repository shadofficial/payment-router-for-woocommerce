<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Platform\WordPress\Webhooks\WebhookController;

/**
 * Registers every route this plugin serves.
 *
 * @internal
 *
 * One namespace, versioned from the first release. A breaking change to any of
 * these shapes becomes prwc/v2 rather than an edit, because the Phase 4 admin
 * bundle is cached in browsers and will keep calling v1 after an upgrade.
 */
final class RestRoutes {

	public const NAMESPACE = 'prwc/v1';

	public function __construct(
		private readonly WebhookController $webhooks,
		private readonly ConnectionsController $connections,
		private readonly RulesController $rules,
		private readonly ConditionsController $conditions,
		private readonly ProvidersController $providers,
		private readonly SimulatorController $simulator,
		private readonly CheckoutController $checkout,
		private readonly GatewayRulesController $gatewayRules,
		private readonly ReviewPromptController $reviewPrompt
	) {}

	/**
	 * Hooked to rest_api_init, which fires only on REST requests -- so none of
	 * this is constructed on a cart or checkout request.
	 */
	public function register(): void {
		$this->connections->registerRoutes( self::NAMESPACE );
		$this->rules->registerRoutes( self::NAMESPACE );
		$this->conditions->registerRoutes( self::NAMESPACE );
		$this->providers->registerRoutes( self::NAMESPACE );
		$this->simulator->registerRoutes( self::NAMESPACE );
		$this->gatewayRules->registerRoutes( self::NAMESPACE );
		$this->reviewPrompt->registerRoutes( self::NAMESPACE );

		// Shares the namespace but not the authentication model either: the
		// caller is the shopper, proving they hold the order key. See
		// CheckoutController.
		$this->checkout->registerRoutes( self::NAMESPACE );

		// Shares the namespace but not the authentication model: webhook
		// callers are provider servers with no session, authenticated by
		// signature. See WebhookController.
		$this->webhooks->registerRoutes( self::NAMESPACE );
	}
}
