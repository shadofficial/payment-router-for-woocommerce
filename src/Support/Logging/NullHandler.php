<?php
declare( strict_types=1 );

namespace PRWC\Support\Logging;

/**
 * Discards everything.
 *
 * The default handler, so that a half-wired container logs nothing rather than
 * fatally erroring.
 *
 * @internal
 */
final class NullHandler implements LogHandlerInterface {

	public function handle( LogRecord $record ): void {
		// Intentionally empty.
	}
}
