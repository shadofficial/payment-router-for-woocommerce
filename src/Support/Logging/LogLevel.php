<?php
declare( strict_types=1 );

namespace PRWC\Support\Logging;

/**
 * Severity levels, a subset of PSR-3 / RFC 5424.
 *
 * The unused PSR-3 levels (alert, emergency) are omitted deliberately: nothing
 * a payment plugin does warrants waking someone at 3am from a WordPress log
 * file, and offering the level invites misuse.
 *
 * @internal
 */
enum LogLevel: string {
	case Debug    = 'debug';
	case Info     = 'info';
	case Notice   = 'notice';
	case Warning  = 'warning';
	case Error    = 'error';
	case Critical = 'critical';

	/**
	 * Numeric severity, higher is more severe. Used for threshold filtering.
	 */
	public function severity(): int {
		return match ( $this ) {
			self::Debug    => 100,
			self::Info     => 200,
			self::Notice   => 250,
			self::Warning  => 300,
			self::Error    => 400,
			self::Critical => 500,
		};
	}

	/**
	 * Whether this level should be emitted given a minimum threshold.
	 */
	public function passes( self $threshold ): bool {
		return $this->severity() >= $threshold->severity();
	}
}
