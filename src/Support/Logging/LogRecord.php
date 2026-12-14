<?php
declare( strict_types=1 );

namespace PRWC\Support\Logging;

use DateTimeImmutable;

/**
 * One log entry, already redacted.
 *
 * Handlers receive this rather than loose arguments so that adding a field
 * later (a request id, a site id) does not change every handler signature.
 *
 * @internal
 */
final class LogRecord {

	/**
	 * @param array<array-key, mixed> $context Redacted context.
	 */
	public function __construct(
		public readonly DateTimeImmutable $time,
		public readonly LogLevel $level,
		public readonly string $channel,
		public readonly string $message,
		public readonly array $context = [],
		public readonly ?string $correlationId = null
	) {}

	/**
	 * Flatten to an array suitable for a structured log sink.
	 *
	 * Open format, no provider-specific shaping, so it can be forwarded to any
	 * observability pipeline without translation.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array_filter(
			[
				'timestamp'      => $this->time->format( DateTimeImmutable::ATOM ),
				'level'          => $this->level->value,
				'channel'        => $this->channel,
				'message'        => $this->message,
				'correlation_id' => $this->correlationId,
				'context'        => [] === $this->context ? null : $this->context,
			],
			static fn ( $value ): bool => null !== $value
		);
	}
}
