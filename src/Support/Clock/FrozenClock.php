<?php
declare( strict_types=1 );

namespace PRWC\Support\Clock;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A clock that does not move unless told to.
 *
 * @internal Test double, shipped in src/ so integration tests can swap it into
 *           the container without a separate autoload path.
 */
final class FrozenClock implements ClockInterface {

	private DateTimeImmutable $now;

	public function __construct( ?DateTimeImmutable $now = null ) {
		$this->now = $now ?? new DateTimeImmutable( '2026-01-01 00:00:00', new DateTimeZone( 'UTC' ) );
	}

	public function now(): DateTimeImmutable {
		return $this->now;
	}

	public function timestamp(): int {
		return $this->now->getTimestamp();
	}

	/**
	 * Move the clock forward.
	 *
	 * @param int $seconds Seconds to advance. May be negative.
	 */
	public function advance( int $seconds ): void {
		$this->now = $this->now->modify( sprintf( '%+d seconds', $seconds ) );
	}

	public function set( DateTimeImmutable $now ): void {
		$this->now = $now->setTimezone( new DateTimeZone( 'UTC' ) );
	}
}
