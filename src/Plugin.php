<?php
declare( strict_types=1 );

namespace WPR;

use WPR\Contracts\Hooks;
use WPR\Persistence\Schema\Migrator;
use WPR\Platform\WordPress\Crypto\WpConfigKeyProvider;
use WPR\Platform\WordPress\Logging\WooCommerceLogHandler;
use WPR\Support\Clock\ClockInterface;
use WPR\Support\Clock\SystemClock;
use WPR\Support\Container;
use WPR\Support\Crypto\KeyProviderInterface;
use WPR\Support\Crypto\OpenSslSecretStore;
use WPR\Support\Crypto\SecretStoreInterface;
use WPR\Support\Logging\LogHandlerInterface;
use WPR\Support\Logging\LogLevel;
use WPR\Support\Logging\Logger;
use WPR\Support\Logging\LoggerInterface;
use WPR\Support\Logging\Redactor;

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
		 * @since 0.1.0
		 *
		 * @param string $version Plugin version.
		 */
		do_action( Hooks::BOOTED, $version );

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
	 * Phase 0 registers the cross-cutting services only. Routing, persistence,
	 * REST and the Stripe provider are added here as their phases land.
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
				// Migrations are registered in Phase 2.
				[],
				$c->typed( LoggerInterface::class ),
				$c->typed( ClockInterface::class )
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
