<?php
declare( strict_types=1 );

namespace PRWC\Support\Logging;

/**
 * Destination for log records.
 *
 * Kept separate from Logger so that the WordPress-specific sink lives in
 * Platform\WordPress and Support stays framework-free.
 *
 * @internal
 */
interface LogHandlerInterface {

	public function handle( LogRecord $record ): void;
}
