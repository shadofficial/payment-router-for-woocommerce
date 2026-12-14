<?php
declare( strict_types=1 );

namespace PRWC\Support\Logging;

/**
 * Structured logger.
 *
 * Shaped like PSR-3 but not an implementation of it: adopting the real
 * interface would mean a Composer dependency that must then be scoped, for a
 * contract we use six methods of. If a consumer ever needs genuine PSR-3, an
 * adapter is a dozen lines.
 *
 * @internal
 */
interface LoggerInterface {

	/**
	 * @param array<array-key, mixed> $context Redacted before it reaches a handler.
	 */
	public function log( LogLevel $level, string $message, array $context = [] ): void;

	/**
	 * @param array<array-key, mixed> $context Arbitrary context.
	 */
	public function debug( string $message, array $context = [] ): void;

	/**
	 * @param array<array-key, mixed> $context Arbitrary context.
	 */
	public function info( string $message, array $context = [] ): void;

	/**
	 * @param array<array-key, mixed> $context Arbitrary context.
	 */
	public function notice( string $message, array $context = [] ): void;

	/**
	 * @param array<array-key, mixed> $context Arbitrary context.
	 */
	public function warning( string $message, array $context = [] ): void;

	/**
	 * @param array<array-key, mixed> $context Arbitrary context.
	 */
	public function error( string $message, array $context = [] ): void;

	/**
	 * @param array<array-key, mixed> $context Arbitrary context.
	 */
	public function critical( string $message, array $context = [] ): void;

	/**
	 * Derive a logger that stamps every record with a correlation id.
	 *
	 * Used to trace one payment attempt across checkout, provider call, webhook
	 * and order update.
	 */
	public function withCorrelationId( string $correlationId ): self;

	/**
	 * Derive a logger writing to a different channel.
	 */
	public function withChannel( string $channel ): self;
}
