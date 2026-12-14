<?php
declare( strict_types=1 );

namespace PRWC\Support\Clock;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The real clock.
 *
 * Always UTC. The site's configured timezone is a display concern and is
 * applied in the admin layer; everything persisted is UTC so that logs from
 * different sites remain comparable.
 *
 * @internal
 */
final class SystemClock implements ClockInterface {

	public function now(): DateTimeImmutable {
		return new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
	}

	public function timestamp(): int {
		return time();
	}
}
