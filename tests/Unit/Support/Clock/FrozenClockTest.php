<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Support\Clock;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use PRWC\Support\Clock\FrozenClock;
use PRWC\Support\Clock\SystemClock;

/**
 * @covers \PRWC\Support\Clock\FrozenClock
 * @covers \PRWC\Support\Clock\SystemClock
 */
final class FrozenClockTest extends TestCase {

	public function test_system_clock_is_utc(): void {
		$this->assertSame( 'UTC', ( new SystemClock() )->now()->getTimezone()->getName() );
	}

	public function test_frozen_clock_does_not_move(): void {
		$clock = new FrozenClock();

		$first = $clock->now();
		usleep( 1000 );

		$this->assertEquals( $first, $clock->now() );
	}

	public function test_advance_moves_forward(): void {
		$clock = new FrozenClock( new DateTimeImmutable( '2026-10-17 12:00:00', new DateTimeZone( 'UTC' ) ) );
		$clock->advance( 90 );

		$this->assertSame( '2026-10-17 12:01:30', $clock->now()->format( 'Y-m-d H:i:s' ) );
	}

	public function test_advance_accepts_negative_values(): void {
		$clock = new FrozenClock( new DateTimeImmutable( '2026-10-17 12:00:00', new DateTimeZone( 'UTC' ) ) );
		$clock->advance( -60 );

		$this->assertSame( '2026-10-17 11:59:00', $clock->now()->format( 'Y-m-d H:i:s' ) );
	}

	public function test_set_normalises_to_utc(): void {
		$clock = new FrozenClock();
		$clock->set( new DateTimeImmutable( '2026-10-17 12:00:00', new DateTimeZone( 'Asia/Kolkata' ) ) );

		$this->assertSame( 'UTC', $clock->now()->getTimezone()->getName() );
		$this->assertSame( '2026-10-17 06:30:00', $clock->now()->format( 'Y-m-d H:i:s' ) );
	}

	public function test_timestamp_matches_now(): void {
		$clock = new FrozenClock( new DateTimeImmutable( '2026-10-17 12:00:00', new DateTimeZone( 'UTC' ) ) );

		$this->assertSame( $clock->now()->getTimestamp(), $clock->timestamp() );
	}
}
