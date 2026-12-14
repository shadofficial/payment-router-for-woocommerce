<?php
declare( strict_types=1 );

namespace PRWC\Support\Logging;

use Throwable;
use PRWC\Support\Clock\ClockInterface;

/**
 * The only logger in the plugin.
 *
 * Two non-negotiable behaviours live here:
 *
 *   - Every context array passes through Redactor. Call sites cannot opt out.
 *   - A failing handler never breaks the caller. Logging is diagnostics; it
 *     must not be able to take down a checkout.
 *
 * @internal
 */
final class Logger implements LoggerInterface {

	public function __construct(
		private readonly LogHandlerInterface $handler,
		private readonly Redactor $redactor,
		private readonly ClockInterface $clock,
		private readonly LogLevel $threshold = LogLevel::Info,
		private readonly string $channel = 'prwc',
		private readonly ?string $correlationId = null
	) {}

	public function log( LogLevel $level, string $message, array $context = [] ): void {
		if ( ! $level->passes( $this->threshold ) ) {
			return;
		}

		try {
			$record = new LogRecord(
				$this->clock->now(),
				$level,
				$this->channel,
				$this->redactor->redactString( $message ),
				$this->redactor->redact( $context ),
				$this->correlationId
			);

			$this->handler->handle( $record );
		} catch ( Throwable $error ) {
			// A broken log sink -- unwritable file, full disk, misconfigured
			// handler -- must not propagate into a payment flow. Swallowed
			// deliberately, and this is the one place in the codebase where
			// swallowing is correct.
			unset( $error );
		}
	}

	public function debug( string $message, array $context = [] ): void {
		$this->log( LogLevel::Debug, $message, $context );
	}

	public function info( string $message, array $context = [] ): void {
		$this->log( LogLevel::Info, $message, $context );
	}

	public function notice( string $message, array $context = [] ): void {
		$this->log( LogLevel::Notice, $message, $context );
	}

	public function warning( string $message, array $context = [] ): void {
		$this->log( LogLevel::Warning, $message, $context );
	}

	public function error( string $message, array $context = [] ): void {
		$this->log( LogLevel::Error, $message, $context );
	}

	public function critical( string $message, array $context = [] ): void {
		$this->log( LogLevel::Critical, $message, $context );
	}

	public function withCorrelationId( string $correlationId ): LoggerInterface {
		return new self(
			$this->handler,
			$this->redactor,
			$this->clock,
			$this->threshold,
			$this->channel,
			$correlationId
		);
	}

	public function withChannel( string $channel ): LoggerInterface {
		return new self(
			$this->handler,
			$this->redactor,
			$this->clock,
			$this->threshold,
			$channel,
			$this->correlationId
		);
	}
}
