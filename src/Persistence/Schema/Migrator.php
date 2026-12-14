<?php
declare( strict_types=1 );
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- these
// messages are developer-facing and never reach a response body. The REST layer
// catches domain exceptions and rethrows with literal-only text, and storage
// failures return a generic string, so no value taken from a request is ever
// echoed back; see Rest\InvalidRequestException and the controllers'
// storageError(). What the messages do reach is the log, where esc_html()
// would turn every quote and arrow into an entity and make the record harder
// to read than the failure it describes.

namespace PRWC\Persistence\Schema;

use Throwable;
use PRWC\Support\Clock\ClockInterface;
use PRWC\Support\Logging\LoggerInterface;

/**
 * Runs pending schema migrations.
 *
 * Deliberate properties:
 *
 *   - Version state lives in a NON-autoloaded option. Autoloading plugin state
 *     is how WordPress sites end up with a megabyte of options on every request.
 *   - A lock prevents two concurrent requests from running the same migration.
 *     On a busy store, an upgrade and a checkout can race trivially.
 *   - Each migration commits its version on success, so an interrupted run
 *     resumes rather than restarting.
 *   - A failure stops the run. Applying migration N+1 over a failed N produces
 *     a schema no one can reason about.
 *
 * @internal
 */
final class Migrator {

	public const VERSION_OPTION = 'prwc_schema_version';

	private const LOCK_OPTION = 'prwc_migration_lock';

	/**
	 * Seconds after which a held lock is assumed abandoned.
	 */
	private const LOCK_TTL = 300;

	/**
	 * @param list<MigrationInterface> $migrations Registered migrations, any order.
	 */
	public function __construct(
		private readonly array $migrations,
		private readonly LoggerInterface $logger,
		private readonly ClockInterface $clock
	) {}

	/**
	 * The schema version currently recorded as applied.
	 */
	public function currentVersion(): string {
		$stored = get_option( self::VERSION_OPTION, '' );

		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * Whether any migration remains unapplied.
	 */
	public function hasPending(): bool {
		return [] !== $this->pending();
	}

	/**
	 * Apply every pending migration, in order.
	 *
	 * @return bool True when the schema is up to date afterwards.
	 */
	public function migrate(): bool {
		$pending = $this->pending();

		if ( [] === $pending ) {
			return true;
		}

		if ( ! $this->acquireLock() ) {
			$this->logger->notice(
				'Schema migration skipped: another process holds the lock.',
				[ 'pending' => count( $pending ) ]
			);

			return false;
		}

		try {
			foreach ( $pending as $migration ) {
				$this->runOne( $migration );
			}
		} catch ( Throwable $error ) {
			$this->logger->critical(
				'Schema migration aborted.',
				[
					'error' => $error->getMessage(),
					'at'    => $this->currentVersion(),
				]
			);

			return false;
		} finally {
			$this->releaseLock();
		}

		return true;
	}

	/**
	 * @throws MigrationFailedException When the migration throws.
	 */
	private function runOne( MigrationInterface $migration ): void {
		$this->logger->info(
			'Applying schema migration.',
			[
				'version'   => $migration->version(),
				'describes' => $migration->describe(),
			]
		);

		try {
			$migration->up();
		} catch ( Throwable $error ) {
			throw MigrationFailedException::forVersion( $migration->version(), $error->getMessage() );
		}

		// Committed per migration so an interrupted run resumes where it
		// stopped rather than replaying everything.
		update_option( self::VERSION_OPTION, $migration->version(), false );
	}

	/**
	 * Migrations newer than the recorded version, oldest first.
	 *
	 * @return list<MigrationInterface>
	 */
	private function pending(): array {
		$current = $this->currentVersion();

		$pending = array_filter(
			$this->migrations,
			static fn ( MigrationInterface $migration ): bool => $migration->version() > $current
		);

		usort(
			$pending,
			static fn ( MigrationInterface $a, MigrationInterface $b ): int => strcmp( $a->version(), $b->version() )
		);

		return array_values( $pending );
	}

	/**
	 * Take the migration lock.
	 *
	 * add_option() is atomic enough for this: option_name carries a UNIQUE
	 * index, so exactly one concurrent caller can insert it. A stale lock older
	 * than LOCK_TTL is reclaimed, which covers a process that died mid-run.
	 */
	private function acquireLock(): bool {
		$now = $this->clock->timestamp();

		if ( add_option( self::LOCK_OPTION, (string) $now, '', false ) ) {
			return true;
		}

		$heldSince = (int) get_option( self::LOCK_OPTION, '0' );

		if ( $heldSince > 0 && ( $now - $heldSince ) < self::LOCK_TTL ) {
			return false;
		}

		$this->logger->warning(
			'Reclaiming a stale schema migration lock.',
			[ 'held_for_seconds' => $now - $heldSince ]
		);

		update_option( self::LOCK_OPTION, (string) $now, false );

		return true;
	}

	private function releaseLock(): void {
		delete_option( self::LOCK_OPTION );
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
