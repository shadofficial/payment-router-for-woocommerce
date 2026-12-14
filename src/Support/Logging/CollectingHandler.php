<?php
declare( strict_types=1 );

namespace PRWC\Support\Logging;

/**
 * Keeps records in memory.
 *
 * Lets tests assert on what was logged -- in particular, that nothing
 * sensitive was. Shipped in src/ so integration tests can substitute it into
 * the container.
 *
 * @internal
 */
final class CollectingHandler implements LogHandlerInterface {

	/**
	 * @var list<LogRecord>
	 */
	private array $records = [];

	public function handle( LogRecord $record ): void {
		$this->records[] = $record;
	}

	/**
	 * @return list<LogRecord>
	 */
	public function records(): array {
		return $this->records;
	}

	public function clear(): void {
		$this->records = [];
	}

	/**
	 * Every record rendered as one JSON line, for substring assertions.
	 *
	 * Uses json_encode directly rather than wp_json_encode so that Support
	 * remains loadable without WordPress.
	 */
	public function dump(): string {
		$lines = array_map(
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Support layer stays free of WordPress functions.
			static fn ( LogRecord $record ): string => (string) json_encode(
				$record->toArray(),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR
			),
			$this->records
		);

		return implode( "\n", $lines );
	}
}
