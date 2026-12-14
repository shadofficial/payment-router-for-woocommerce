<?php
declare( strict_types=1 );

namespace PRWC\Support\Http;

/**
 * An HTTP response, already read.
 *
 * @internal
 */
final class HttpResponse {

	/**
	 * @param array<string, string> $headers Response headers, lower-cased keys.
	 */
	public function __construct(
		private readonly int $status,
		private readonly string $body,
		private readonly array $headers = []
	) {}

	public function status(): int {
		return $this->status;
	}

	public function body(): string {
		return $this->body;
	}

	public function isSuccessful(): bool {
		return $this->status >= 200 && $this->status < 300;
	}

	public function header( string $name ): ?string {
		return $this->headers[ strtolower( $name ) ] ?? null;
	}

	/**
	 * Decode a JSON body.
	 *
	 * @return array<string, mixed> Empty when the body is not a JSON object,
	 *                              which callers treat as a malformed reply
	 *                              rather than guessing at its meaning.
	 */
	public function json(): array {
		$decoded = json_decode( $this->body, true );

		return is_array( $decoded ) ? $decoded : [];
	}
}
