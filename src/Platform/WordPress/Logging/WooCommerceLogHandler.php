<?php
declare( strict_types=1 );

namespace PRWC\Platform\WordPress\Logging;

use PRWC\Support\Logging\LogHandlerInterface;
use PRWC\Support\Logging\LogRecord;

/**
 * Writes to WooCommerce's own log store.
 *
 * Reusing WC_Logger rather than writing our own files means merchants find our
 * logs where they already look (WooCommerce > Status > Logs), log rotation and
 * retention are handled, and the configured log handler -- file, database, or a
 * forwarder to an external pipeline -- is respected automatically.
 *
 * Records arrive already redacted; this class adds nothing to them.
 *
 * @internal
 */
final class WooCommerceLogHandler implements LogHandlerInterface {

	/**
	 * @var \WC_Logger_Interface|null
	 */
	private $logger = null;

	public function handle( LogRecord $record ): void {
		$logger = $this->logger();

		if ( null === $logger ) {
			return;
		}

		$payload = $record->toArray();

		// The message is kept human-readable at the front of the line, with the
		// structured payload following as JSON, so the log is greppable by eye
		// and parseable by machine.
		unset( $payload['message'], $payload['timestamp'], $payload['level'] );

		$line = $record->message;

		if ( [] !== $payload ) {
			$encoded = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

			if ( is_string( $encoded ) ) {
				$line .= ' ' . $encoded;
			}
		}

		$logger->log(
			$record->level->value,
			$line,
			[ 'source' => $record->channel ]
		);
	}

	/**
	 * @return \WC_Logger_Interface|null
	 */
	private function logger() {
		if ( null !== $this->logger ) {
			return $this->logger;
		}

		if ( ! function_exists( 'wc_get_logger' ) ) {
			return null;
		}

		$this->logger = wc_get_logger();

		return $this->logger;
	}
}
