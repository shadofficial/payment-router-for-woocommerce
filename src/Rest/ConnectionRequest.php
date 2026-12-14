<?php
declare( strict_types=1 );
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- these
// messages are developer-facing and never reach a response body. The REST layer
// catches domain exceptions and rethrows with literal-only text, and storage
// failures return a generic string, so no value taken from a request is ever
// echoed back; see Rest\InvalidRequestException and the controllers'
// storageError(). What the messages do reach is the log, where esc_html()
// would turn every quote and arrow into an entity and make the record harder
// to read than the failure it describes.

namespace PRWC\Rest;

use PRWC\Domain\Connection;
use PRWC\Domain\CountryCode;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;

/**
 * Builds a Connection from a write request body.
 *
 * @internal
 *
 * Pure. Credentials are not read here at all: they arrive on a separate
 * endpoint, so there is no payload shape in which a secret and a label travel
 * together, and no route by which saving a label can blank an API key.
 */
final class ConnectionRequest {

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 * @param string               $uuid    Existing uuid, or a freshly generated one.
	 *
	 * @throws InvalidRequestException When the payload does not describe a connection.
	 */
	public function toDomain( array $payload, string $uuid ): Connection {
		$providerId = $payload['provider_id'] ?? null;

		if ( ! is_string( $providerId ) || '' === trim( $providerId ) ) {
			throw InvalidRequestException::missingField( 'provider_id' );
		}

		$label = $payload['label'] ?? '';

		if ( ! is_string( $label ) ) {
			throw InvalidRequestException::badField( 'label', 'a string' );
		}

		try {
			return Connection::create(
				$uuid,
				$providerId,
				$label,
				$this->flag( $payload, 'enabled', true ),
				$this->flag( $payload, 'is_default', false ),
				$this->currencies( $payload ),
				$this->countries( $payload )
			);
		} catch ( InvalidValueException $error ) {
			// Not forwarded: the domain message embeds the offending value.
			unset( $error );

			throw InvalidRequestException::badField( 'payload', 'a complete connection' );
		}
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @return list<CurrencyCode>
	 *
	 * @throws InvalidRequestException When present but not a list of currency codes.
	 */
	private function currencies( array $payload ): array {
		$codes = [];

		foreach ( $this->stringList( $payload, 'supported_currencies' ) as $code ) {
			try {
				$codes[] = CurrencyCode::fromString( $code );
			} catch ( InvalidValueException $error ) {
				unset( $error );

				throw InvalidRequestException::badField(
					'supported_currencies',
					'an array of three-letter ISO 4217 codes'
				);
			}
		}

		return $codes;
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 *
	 * @return list<CountryCode>
	 *
	 * @throws InvalidRequestException When present but not a list of country codes.
	 */
	private function countries( array $payload ): array {
		$codes = [];

		foreach ( $this->stringList( $payload, 'supported_countries' ) as $code ) {
			try {
				$codes[] = CountryCode::fromString( $code );
			} catch ( InvalidValueException $error ) {
				unset( $error );

				throw InvalidRequestException::badField(
					'supported_countries',
					'an array of two-letter ISO 3166-1 codes'
				);
			}
		}

		return $codes;
	}

	/**
	 * @param array<string, mixed> $payload Decoded request body.
	 * @param string               $field   Field holding a list of strings.
	 *
	 * @return list<string>
	 *
	 * @throws InvalidRequestException When present but not a list of strings.
	 */
	private function stringList( array $payload, string $field ): array {
		$raw = $payload[ $field ] ?? [];

		if ( ! is_array( $raw ) ) {
			throw InvalidRequestException::badField( $field, 'an array' );
		}

		$values = [];

		foreach ( $raw as $item ) {
			if ( ! is_string( $item ) ) {
				throw InvalidRequestException::badField( $field, 'an array of strings' );
			}

			$values[] = $item;
		}

		return $values;
	}

	/**
	 * @param array<string, mixed> $payload  Decoded request body.
	 * @param string               $field    Boolean field.
	 * @param bool                 $fallback Used when the field is absent.
	 *
	 * @throws InvalidRequestException When present but not a boolean.
	 */
	private function flag( array $payload, string $field, bool $fallback ): bool {
		if ( ! array_key_exists( $field, $payload ) ) {
			return $fallback;
		}

		$raw = $payload[ $field ];

		// JSON booleans only. "false" as a string is a common client bug, and
		// accepting it would silently enable a connection someone disabled.
		if ( ! is_bool( $raw ) ) {
			throw InvalidRequestException::badField( $field, 'a boolean' );
		}

		return $raw;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
