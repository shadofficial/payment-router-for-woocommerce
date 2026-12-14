<?php
declare( strict_types=1 );

namespace PRWC\Support\Clock;

use DateTimeImmutable;

/**
 * Source of the current time.
 *
 * Injected rather than read from `time()` so that idempotency windows, webhook
 * signature tolerances and log timestamps are all deterministically testable.
 * The routing engine itself must never consult a clock -- see
 * ArchitectureTest -- but everything around it does.
 *
 * @internal
 */
interface ClockInterface {

	/**
	 * Current time, always in UTC.
	 */
	public function now(): DateTimeImmutable;

	/**
	 * Current Unix timestamp in seconds.
	 */
	public function timestamp(): int;
}
