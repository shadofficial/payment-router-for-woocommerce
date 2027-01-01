<?php
declare( strict_types=1 );

namespace PRWC;

use Throwable;
use PRWC\Admin\AdminPage;
use PRWC\Admin\OrderRoutingPanel;
use PRWC\Admin\PromotedExtensions;
use PRWC\Admin\ReviewPrompt;
use PRWC\Contracts\ConditionRegistryInterface;
use PRWC\Contracts\ProviderRegistryInterface;
use PRWC\Contracts\ConnectionDirectoryInterface;
use PRWC\Contracts\Hooks;
use PRWC\Persistence\ConnectionMapper;
use PRWC\Persistence\ConnectionRepository;
use PRWC\Persistence\CredentialStore;
use PRWC\Persistence\RuleMapper;
use PRWC\Persistence\RuleRepository;
use PRWC\Persistence\WebhookEventRepository;
use PRWC\Persistence\Schema\Migrations\CreateConnectionsTable;
use PRWC\Persistence\Schema\Migrations\CreateRuleConditionsTable;
use PRWC\Persistence\Schema\Migrations\CreateRulesTable;
use PRWC\Persistence\Schema\Migrations\CreateWebhookEventsTable;
use PRWC\Persistence\Schema\Migrator;
use PRWC\Platform\WordPress\Crypto\WpConfigKeyProvider;
use PRWC\Payments\FakeProvider;
use PRWC\Payments\Stripe\StripeClient;
use PRWC\Payments\Stripe\StripeProvider;
use PRWC\Payments\Stripe\StripeWebhookVerifier;
use PRWC\Payments\ProviderRegistry;
use PRWC\Platform\WordPress\Checkout\BlocksPaymentMethod;
use PRWC\Platform\WordPress\Checkout\PaymentConfirmer;
use PRWC\Platform\WordPress\Checkout\PaymentCoordinator;
use PRWC\Platform\WordPress\Checkout\ReturnConfirmation;
use PRWC\Platform\WordPress\Checkout\RefundCoordinator;
use PRWC\Platform\WordPress\Checkout\RouterGateway;
use PRWC\Platform\WordPress\Checkout\ProvisionalDecisionStore;
use PRWC\Platform\WordPress\Checkout\PaymentEvents;
use PRWC\Platform\WordPress\Checkout\SessionDecisionStore;
use PRWC\Platform\WordPress\Http\WordPressHttpClient;
use PRWC\Platform\WordPress\Logging\WooCommerceLogHandler;
use PRWC\Platform\WordPress\Routing\ContextFactory;
use PRWC\Platform\WordPress\Routing\RoutingService;
use PRWC\Platform\WordPress\StoreApi\CartExtension;
use PRWC\Platform\WordPress\Storefront\PayLaterMessages;
use PRWC\Platform\WordPress\Webhooks\WebhookController;
use PRWC\Platform\WordPress\Webhooks\WebhookProcessor;
use PRWC\Rest\CheckoutController;
use PRWC\Rest\ConditionsController;
use PRWC\Rest\ConnectionPresenter;
use PRWC\Rest\ConnectionRequest;
use PRWC\Rest\ConnectionsController;
use PRWC\Rest\DecisionPresenter;
use PRWC\Rest\ProvidersController;
use PRWC\Rest\RestRoutes;
use PRWC\Rest\ReviewPromptController;
use PRWC\Rest\RulePresenter;
use PRWC\Rest\RuleRequest;
use PRWC\Rest\RulesController;
use PRWC\Rest\SimulationRequest;
use PRWC\Rest\SimulatorController;
use PRWC\Routing\ConditionRegistry;
use PRWC\Routing\Conditions\CountryCondition;
use PRWC\Routing\Conditions\CurrencyCondition;
use PRWC\Routing\Conditions\OrderTotalCondition;
use PRWC\Routing\Conditions\ProductCategoryCondition;
use PRWC\Routing\RoutingEngine;
use PRWC\Routing\RuleEvaluator;
use PRWC\Routing\Gateways\GatewayFilter;
use PRWC\Persistence\GatewayRuleStore;
use PRWC\Platform\WordPress\Checkout\GatewayCatalogue;
use PRWC\Platform\WordPress\Checkout\GatewayVisibility;
use PRWC\Rest\GatewayRuleRequest;
use PRWC\Rest\GatewayRulesController;
use PRWC\Support\Clock\ClockInterface;
use PRWC\Support\Clock\SystemClock;
use PRWC\Support\Container;
use PRWC\Support\Crypto\KeyProviderInterface;
use PRWC\Support\Crypto\OpenSslSecretStore;
use PRWC\Support\Crypto\SecretStoreInterface;
use PRWC\Support\Http\HttpClientInterface;
use PRWC\Support\Logging\LogHandlerInterface;
use PRWC\Support\Logging\LogLevel;
use PRWC\Support\Logging\Logger;
use PRWC\Support\Logging\LoggerInterface;
use PRWC\Support\Logging\Redactor;

/**
 * Composition root.
 *
 * The entire object graph is wired here, explicitly, in one readable file.
 * There is no autowiring: when something is slow or wrong at 2am, being able
 * to read the whole dependency tree in one place is worth more than the
 * keystrokes saved.
 *
 * @internal
 */
final class Plugin {

	private static ?self $instance = null;

	private function __construct(
		private readonly Container $container,
		private readonly string $pluginFile,
		private readonly string $version
	) {}

	/**
	 * Build and start the plugin. Idempotent.
	 *
	 * @param string $pluginFile Absolute path to the main plugin file.
	 * @param string $version    Plugin version.
	 */
	public static function boot( string $pluginFile, string $version ): self {
		if ( null !== self::$instance ) {
			return self::$instance;
		}

		$container = new Container();
		$plugin    = new self( $container, $pluginFile, $version );

		$plugin->registerServices();
		$plugin->registerHooks();

		self::$instance = $plugin;

		/**
		 * Fires once the plugin has finished wiring itself.
		 *
		 * The connection directory is passed because an add-on's own settings
		 * screens need to list the merchant's accounts, and there is no other
		 * supported way to reach them from PHP.
		 *
		 * @since 0.1.0
		 *
		 * @param string                       $version     Plugin version.
		 * @param ConnectionDirectoryInterface $connections Every configured account, read-only.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the name is a Hooks:: constant, which the sniff cannot resolve; PRWC\Tests\Unit\Contracts\HooksTest asserts every one of them is prefixed.
		do_action( Hooks::BOOTED, $version, $container->typed( ConnectionRepository::class ) );

		return $plugin;
	}

	/**
	 * Reset between tests. Not used in production.
	 *
	 * @internal
	 */
	public static function reset(): void {
		self::$instance = null;
	}

	public static function instance(): ?self {
		return self::$instance;
	}

	public function container(): Container {
		return $this->container;
	}

	public function version(): string {
		return $this->version;
	}

	public function pluginFile(): string {
		return $this->pluginFile;
	}

	/**
	 * Absolute path to a file inside the plugin directory.
	 *
	 * @param string $relative Path relative to the plugin root, no leading slash.
	 */
	public function path( string $relative = '' ): string {
		return plugin_dir_path( $this->pluginFile ) . ltrim( $relative, '/' );
	}

	/**
	 * Public URL of a file inside the plugin directory.
	 *
	 * @param string $relative Path relative to the plugin root, no leading slash.
	 */
	public function url( string $relative = '' ): string {
		return plugin_dir_url( $this->pluginFile ) . ltrim( $relative, '/' );
	}

	/**
	 * Wire the object graph.
	 *
	 * Phase 7 adds refunds and webhooks.
	 */
	private function registerServices(): void {
		$container = $this->container;

		$container->set(
			ClockInterface::class,
			static fn (): ClockInterface => new SystemClock()
		);

		$container->set(
			Redactor::class,
			static fn (): Redactor => new Redactor()
		);

		$container->set(
			LogHandlerInterface::class,
			static fn (): LogHandlerInterface => new WooCommerceLogHandler()
		);

		$container->set(
			LoggerInterface::class,
			static function ( Container $c ): LoggerInterface {
				return new Logger(
					$c->typed( LogHandlerInterface::class ),
					$c->typed( Redactor::class ),
					$c->typed( ClockInterface::class ),
					self::logThreshold()
				);
			}
		);

		$container->set(
			KeyProviderInterface::class,
			static fn (): KeyProviderInterface => new WpConfigKeyProvider()
		);

		$container->set(
			SecretStoreInterface::class,
			static fn ( Container $c ): SecretStoreInterface => new OpenSslSecretStore(
				$c->typed( KeyProviderInterface::class )
			)
		);

		$container->set(
			Migrator::class,
			static fn ( Container $c ): Migrator => new Migrator(
				// Ordered by version string, not by position in this list --
				// Migrator sorts. Listed in creation order for readability.
				[
					new CreateConnectionsTable(),
					new CreateRulesTable(),
					new CreateRuleConditionsTable(),
					new CreateWebhookEventsTable(),
				],
				$c->typed( LoggerInterface::class ),
				$c->typed( ClockInterface::class )
			)
		);

		$container->set(
			ConnectionMapper::class,
			static fn (): ConnectionMapper => new ConnectionMapper()
		);

		$container->set(
			RuleMapper::class,
			static fn (): RuleMapper => new RuleMapper()
		);

		$container->set(
			ConnectionRepository::class,
			static fn ( Container $c ): ConnectionRepository => new ConnectionRepository(
				$c->typed( ConnectionMapper::class ),
				$c->typed( LoggerInterface::class ),
				$c->typed( ClockInterface::class )
			)
		);

		$container->set(
			RuleRepository::class,
			static fn ( Container $c ): RuleRepository => new RuleRepository(
				$c->typed( RuleMapper::class ),
				$c->typed( LoggerInterface::class ),
				$c->typed( ClockInterface::class )
			)
		);

		// Credentials are wired separately from the connection repository so
		// that the dependency graph itself shows which collaborators can reach
		// a secret. Only this service holds the SecretStore.
		$container->set(
			CredentialStore::class,
			static fn ( Container $c ): CredentialStore => new CredentialStore(
				$c->typed( SecretStoreInterface::class ),
				$c->typed( LoggerInterface::class ),
				$c->typed( ClockInterface::class )
			)
		);

		// REST. None of this is constructed unless rest_api_init fires, so a
		// cart request pays nothing for its existence.
		$container->set( ConnectionPresenter::class, static fn (): ConnectionPresenter => new ConnectionPresenter() );
		$container->set( RulePresenter::class, static fn (): RulePresenter => new RulePresenter() );
		$container->set( DecisionPresenter::class, static fn (): DecisionPresenter => new DecisionPresenter() );
		$container->set( ConnectionRequest::class, static fn (): ConnectionRequest => new ConnectionRequest() );
		$container->set( RuleRequest::class, static fn (): RuleRequest => new RuleRequest() );
		$container->set( SimulationRequest::class, static fn (): SimulationRequest => new SimulationRequest() );

		$container->set(
			ConnectionsController::class,
			static fn ( Container $c ): ConnectionsController => new ConnectionsController(
				$c->typed( ConnectionRepository::class ),
				$c->typed( CredentialStore::class ),
				$c->typed( ConnectionPresenter::class ),
				$c->typed( ConnectionRequest::class ),
				$c->typed( ProviderRegistryInterface::class ),
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			RulesController::class,
			static fn ( Container $c ): RulesController => new RulesController(
				$c->typed( RuleRepository::class ),
				$c->typed( RulePresenter::class ),
				$c->typed( RuleRequest::class )
			)
		);

		$container->set(
			ConditionsController::class,
			static fn ( Container $c ): ConditionsController => new ConditionsController(
				$c->typed( ConditionRegistryInterface::class )
			)
		);

		$container->set(
			ProvidersController::class,
			static fn ( Container $c ): ProvidersController => new ProvidersController(
				$c->typed( ProviderRegistryInterface::class )
			)
		);

		$container->set(
			SimulatorController::class,
			static fn ( Container $c ): SimulatorController => new SimulatorController(
				$c->typed( RoutingEngine::class ),
				$c->typed( RuleRepository::class ),
				$c->typed( ConnectionRepository::class ),
				$c->typed( SimulationRequest::class ),
				$c->typed( DecisionPresenter::class ),
				$c->typed( GatewayRuleStore::class ),
				$c->typed( GatewayFilter::class ),
				$c->typed( GatewayCatalogue::class )
			)
		);

		$container->set(
			GatewayRuleStore::class,
			static fn ( Container $c ): GatewayRuleStore => new GatewayRuleStore(
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			GatewayCatalogue::class,
			static fn (): GatewayCatalogue => new GatewayCatalogue()
		);

		$container->set(
			GatewayFilter::class,
			static fn ( Container $c ): GatewayFilter => new GatewayFilter(
				$c->typed( RuleEvaluator::class )
			)
		);

		$container->set(
			GatewayRulesController::class,
			static fn ( Container $c ): GatewayRulesController => new GatewayRulesController(
				$c->typed( GatewayRuleStore::class ),
				$c->typed( GatewayCatalogue::class ),
				new GatewayRuleRequest()
			)
		);

		$container->set(
			GatewayVisibility::class,
			static fn ( Container $c ): GatewayVisibility => new GatewayVisibility(
				$c->typed( GatewayRuleStore::class ),
				$c->typed( GatewayFilter::class ),
				$c->typed( ContextFactory::class ),
				$c->typed( RoutingService::class ),
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			CheckoutController::class,
			static fn ( Container $c ): CheckoutController => new CheckoutController(
				$c->typed( PaymentConfirmer::class )
			)
		);

		$container->set(
			RestRoutes::class,
			static fn ( Container $c ): RestRoutes => new RestRoutes(
				$c->typed( WebhookController::class ),
				$c->typed( ConnectionsController::class ),
				$c->typed( RulesController::class ),
				$c->typed( ConditionsController::class ),
				$c->typed( ProvidersController::class ),
				$c->typed( SimulatorController::class ),
				$c->typed( CheckoutController::class ),
				$c->typed( GatewayRulesController::class ),
				$c->typed( ReviewPromptController::class )
			)
		);

		$container->set(
			HttpClientInterface::class,
			static fn (): HttpClientInterface => new WordPressHttpClient()
		);

		$container->set(
			StripeClient::class,
			static fn ( Container $c ): StripeClient => new StripeClient(
				$c->typed( HttpClientInterface::class )
			)
		);

		// Providers. Built-ins first, then add-ons, so a duplicate id fails at
		// registration rather than quietly at payment time.
		$container->set(
			ProviderRegistryInterface::class,
			static function ( Container $c ): ProviderRegistryInterface {
				$registry = new ProviderRegistry();

				$registry->register(
					new StripeProvider(
						$c->typed( StripeClient::class ),
						new StripeWebhookVerifier(),
						$c->typed( ClockInterface::class )
					)
				);

				// The fake provider is opt-in. It takes no money, so its
				// presence on a live store would be a way to complete an order
				// without paying for it.
				if ( defined( 'PRWC_ENABLE_FAKE_PROVIDER' ) && true === constant( 'PRWC_ENABLE_FAKE_PROVIDER' ) ) {
					$registry->register( new FakeProvider() );
				}

				// Contained for the same reason as REGISTER_CONDITIONS above.
				try {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the name is a Hooks:: constant, which the sniff cannot resolve; PRWC\Tests\Unit\Contracts\HooksTest asserts every one of them is prefixed.
					do_action( Hooks::REGISTER_PROVIDERS, $registry );
				} catch ( Throwable $error ) {
					error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the logger needs the container, which is still being built.
						sprintf(
							'[prwc] A plugin failed to register a payment provider: %s',
							$error->getMessage()
						)
					);
				}

				return $registry;
			}
		);

		$container->set(
			ContextFactory::class,
			static fn ( Container $c ): ContextFactory => new ContextFactory(
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			RoutingService::class,
			static fn ( Container $c ): RoutingService => new RoutingService(
				$c->typed( RoutingEngine::class ),
				$c->typed( RuleRepository::class ),
				$c->typed( ConnectionRepository::class ),
				$c->typed( ContextFactory::class ),
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			ProvisionalDecisionStore::class,
			static fn (): ProvisionalDecisionStore => new SessionDecisionStore()
		);

		$container->set(
			CartExtension::class,
			static fn ( Container $c ): CartExtension => new CartExtension(
				$c->typed( RoutingService::class ),
				$c->typed( ConnectionRepository::class ),
				$c->typed( CredentialStore::class ),
				$c->typed( ProviderRegistryInterface::class ),
				$c->typed( ProvisionalDecisionStore::class ),
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			PayLaterMessages::class,
			fn ( Container $c ): PayLaterMessages => new PayLaterMessages(
				$c->typed( ContextFactory::class ),
				$c->typed( RoutingService::class ),
				$c->typed( ConnectionRepository::class ),
				$c->typed( CredentialStore::class ),
				$c->typed( ProviderRegistryInterface::class ),
				$this->pluginFile,
				$this->version
			)
		);

		$container->set(
			PaymentCoordinator::class,
			static fn ( Container $c ): PaymentCoordinator => new PaymentCoordinator(
				$c->typed( RoutingService::class ),
				$c->typed( ConnectionRepository::class ),
				$c->typed( CredentialStore::class ),
				$c->typed( ProviderRegistryInterface::class ),
				$c->typed( ProvisionalDecisionStore::class ),
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			PaymentConfirmer::class,
			static fn ( Container $c ): PaymentConfirmer => new PaymentConfirmer(
				$c->typed( ConnectionRepository::class ),
				$c->typed( CredentialStore::class ),
				$c->typed( ProviderRegistryInterface::class ),
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			ReturnConfirmation::class,
			static fn ( Container $c ): ReturnConfirmation => new ReturnConfirmation(
				$c->typed( PaymentConfirmer::class )
			)
		);

		$container->set(
			RefundCoordinator::class,
			static fn ( Container $c ): RefundCoordinator => new RefundCoordinator(
				$c->typed( ConnectionRepository::class ),
				$c->typed( CredentialStore::class ),
				$c->typed( ProviderRegistryInterface::class ),
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			WebhookEventRepository::class,
			static fn ( Container $c ): WebhookEventRepository => new WebhookEventRepository(
				$c->typed( ClockInterface::class )
			)
		);

		$container->set(
			WebhookProcessor::class,
			static fn ( Container $c ): WebhookProcessor => new WebhookProcessor(
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			WebhookController::class,
			static fn ( Container $c ): WebhookController => new WebhookController(
				$c->typed( ConnectionRepository::class ),
				$c->typed( CredentialStore::class ),
				$c->typed( ProviderRegistryInterface::class ),
				$c->typed( WebhookEventRepository::class ),
				$c->typed( WebhookProcessor::class ),
				$c->typed( LoggerInterface::class )
			)
		);

		$container->set(
			OrderRoutingPanel::class,
			static fn ( Container $c ): OrderRoutingPanel => new OrderRoutingPanel(
				$c->typed( ConnectionRepository::class ),
				$c->typed( RuleRepository::class )
			)
		);

		$container->set(
			ReviewPrompt::class,
			static fn (): ReviewPrompt => new ReviewPrompt()
		);

		$container->set(
			ReviewPromptController::class,
			static fn ( Container $c ): ReviewPromptController => new ReviewPromptController(
				$c->typed( ReviewPrompt::class )
			)
		);

		$container->set(
			PromotedExtensions::class,
			static fn (): PromotedExtensions => new PromotedExtensions()
		);

		$container->set(
			AdminPage::class,
			fn ( Container $c ): AdminPage => new AdminPage(
				$this->pluginFile,
				$this->version,
				$c->typed( PromotedExtensions::class ),
				$c->typed( KeyProviderInterface::class ),
				$c->typed( ReviewPrompt::class )
			)
		);

		// Built-in conditions first, then add-ons, so that an add-on can see
		// what already exists and a duplicate id fails loudly at registration
		// rather than quietly at evaluation.
		//
		// Resolved lazily: a request that never reaches checkout never builds
		// the registry, and REGISTER_CONDITIONS never fires.
		$container->set(
			ConditionRegistry::class,
			static function (): ConditionRegistry {
				$registry = new ConditionRegistry();

				$registry->register( new CurrencyCondition() );
				$registry->register( new CountryCondition() );
				$registry->register( new OrderTotalCondition() );
				$registry->register( new ProductCategoryCondition() );

				// An add-on registering a duplicate id throws, and an
				// exception escaping do_action() here would fatal every
				// request on the site. One badly written add-on must not take
				// a store down -- the same rule RuleEvaluator applies to a
				// condition that throws during evaluation.
				//
				// WordPress offers no way to isolate individual callbacks, so
				// a throw does stop the add-ons queued after it. That is worse
				// than nothing and far better than a white screen, and it is
				// logged loudly enough to diagnose.
				try {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the name is a Hooks:: constant, which the sniff cannot resolve; PRWC\Tests\Unit\Contracts\HooksTest asserts every one of them is prefixed.
					do_action( Hooks::REGISTER_CONDITIONS, $registry );
				} catch ( Throwable $error ) {
					error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the logger needs the container, which is still being built.
						sprintf(
							'[prwc] A plugin failed to register a routing condition: %s',
							$error->getMessage()
						)
					);
				}

				return $registry;
			}
		);

		$container->set(
			ConditionRegistryInterface::class,
			static fn ( Container $c ): ConditionRegistryInterface => $c->typed( ConditionRegistry::class )
		);

		$container->set(
			RuleEvaluator::class,
			static fn ( Container $c ): RuleEvaluator => new RuleEvaluator(
				$c->typed( ConditionRegistryInterface::class )
			)
		);

		$container->set(
			RoutingEngine::class,
			static fn ( Container $c ): RoutingEngine => new RoutingEngine(
				$c->typed( RuleEvaluator::class )
			)
		);
	}

	/**
	 * Register WordPress hooks.
	 */
	private function registerHooks(): void {
		// Schema changes run in admin context only. Running them on a frontend
		// request means the first visitor after an upgrade pays for the
		// migration, and a checkout request is the worst possible place to
		// discover that an ALTER TABLE is slow.
		add_action( 'admin_init', [ $this, 'maybeMigrate' ] );

		// Resolved inside the callback rather than here, so that the REST
		// object graph is only built on REST requests.
		add_action(
			'rest_api_init',
			function (): void {
				$this->container->typed( RestRoutes::class )->register();
			}
		);

		// The gateway WooCommerce sees. One gateway for every provider: the
		// account, and therefore the provider, is chosen per cart.
		add_filter(
			'woocommerce_payment_gateways',
			static function ( $gateways ): array {
				$gateways   = is_array( $gateways ) ? $gateways : [];
				$gateways[] = RouterGateway::class;

				return $gateways;
			}
		);

		// Block checkout registration. Separate from the gateway because
		// WooCommerce Blocks has its own registry, and a gateway absent from
		// it simply never appears at a block checkout.
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			function ( $registry ): void {
				if ( is_object( $registry ) && method_exists( $registry, 'register' ) ) {
					$registry->register(
						new BlocksPaymentMethod( $this->pluginFile, $this->version )
					);
				}
			}
		);

		// Store API cart extension. Registered on init because the Store API
		// container is not available earlier, and needed on both front-end and
		// REST requests since the cart endpoint is itself REST.
		add_action(
			'woocommerce_blocks_loaded',
			function (): void {
				$this->container->typed( CartExtension::class )->register();
			}
		);

		// Payment method rules. Built on the first call rather than here, so
		// requests that never list payment methods never construct it. Late,
		// so it sees the list after other plugins have changed it.
		add_filter(
			'woocommerce_available_payment_gateways',
			function ( $gateways ) {
				return $this->container->typed( GatewayVisibility::class )->filter( $gateways );
			},
			100
		);

		// Pay-later messages on product and cart pages. On 'wp' so the
		// object graph is built only for a front-end page, never on admin,
		// REST or webhook requests.
		if ( ! is_admin() ) {
			add_action(
				'wp',
				function (): void {
					$this->container->typed( PayLaterMessages::class )->register();
				}
			);
		}

		// The order-received page, for methods that take the customer away to
		// pay. Hooking it costs nothing until such an order comes back.
		$this->container->typed( ReturnConfirmation::class )->register();

		// Not admin-only and not front-end-only: an order can reach paid on a
		// webhook request, which is neither.
		( new PaymentEvents() )->register();

		// Notes the first live payment, for the review request. Registered
		// beside PaymentEvents for the same reason: a webhook can be the
		// request that marks an order paid.
		$this->container->typed( ReviewPrompt::class )->register();

		// Admin screen. is_admin() keeps the menu and enqueue callbacks off
		// front-end and REST requests entirely.
		if ( is_admin() ) {
			$this->container->typed( AdminPage::class )->register();

			// Order screens. Reads the routing meta each payment already
			// wrote, so it costs nothing until an admin opens an order.
			$this->container->typed( OrderRoutingPanel::class )->register();
		}
	}

	/**
	 * Apply pending schema migrations.
	 *
	 * @internal Public only because it is a hook callback.
	 */
	public function maybeMigrate(): void {
		$migrator = $this->container->typed( Migrator::class );

		if ( ! $migrator->hasPending() ) {
			return;
		}

		$migrator->migrate();
	}

	/**
	 * Minimum level that reaches the log sink.
	 *
	 * Debug logging is opt-in via WP_DEBUG, because at scale a debug-level line
	 * per checkout is a meaningful write load on its own.
	 */
	private static function logThreshold(): LogLevel {
		if ( defined( 'WP_DEBUG' ) && true === constant( 'WP_DEBUG' ) ) {
			return LogLevel::Debug;
		}

		return LogLevel::Info;
	}
}
