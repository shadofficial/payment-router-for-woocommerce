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

namespace PRWC\Persistence;

use PRWC\Domain\Connection;
use PRWC\Domain\CountryCode;
use PRWC\Domain\CurrencyCode;
use PRWC\Domain\InvalidValueException;

/**
 * Translates between a connections row and a Connection.
 *
 * @internal
 *
 * No $wpdb, no globals, no clock: this is the seam that makes persistence
 * testable without a WordPress bootstrap.
 *
 * Malformed input throws rather than degrading. That is the opposite of the
 * engine's fail-closed-and-carry-on stance, and deliberately so: a restriction
 * list that fails to parse would otherwise produce an UNRESTRICTED connection,
 * which is a fail-open -- a connection limited to EUR would quietly start
 * serving every currency. The repository catches this per row and drops the
 * connection entirely, so a corrupt row can only ever remove a payment option,
 * never widen one.
 */
final class ConnectionMapper {

	/**
	 * @param array<string, mixed> $row One row from the connections table.
	 *
	 * @throws PersistenceException When the row cannot be trusted.
	 */
	public function toDomain( array $row ): Connection {
		$uuid       = $this->requireString( $row, 'uuid' );
		$providerId = $this->requireString( $row, 'provider_id' );

		try {
			return Connection::create(
				$uuid,
				$providerId,
				is_string( $row['label'] ?? null ) ? $row['label'] : '',
				$this->toBool( $row['enabled'] ?? null ),
				$this->toBool( $row['is_default'] ?? null ),
				$this->currencies( $row ),
				$this->countries( $row )
			);
		} catch ( InvalidValueException $error ) {
			throw PersistenceException::malformedRow(
				TableNames::CONNECTIONS,
				sprintf( 'uuid %s: %s', $uuid, $error->getMessage() )
			);
		}
	}

	/**
	 * @param string $now MySQL datetime, supplied by the caller so this stays pure.
	 *
	 * @return array<string, mixed> Column values, excluding credentials.
	 */
	public function toRow( Connection $connection, string $now ): array {
		return [
			'uuid'                 => $connection->uuid(),
			'provider_id'          => $connection->providerId(),
			'label'                => $connection->label(),
			'enabled'              => $connection->isEnabled() ? 1 : 0,
			'is_default'           => $connection->isDefault() ? 1 : 0,
			'supported_currencies' => $this->encodeList(
				array_map(
					static fn ( CurrencyCode $code ): string => $code->toString(),
					$connection->supportedCurrencies()
				)
			),
			'supported_countries'  => $this->encodeList(
				array_map(
					static fn ( CountryCode $code ): string => $code->toString(),
					$connection->supportedCountries()
				)
			),
			'updated_at'           => $now,
		];
	}

	/**
	 * @param array<string, mixed> $row Row being mapped.
	 *
	 * @return list<CurrencyCode>
	 *
	 * @throws PersistenceException When the stored list is unreadable.
	 */
	private function currencies( array $row ): array {
		return array_map(
			static fn ( string $code ): CurrencyCode => CurrencyCode::fromString( $code ),
			$this->decodeList( $row, 'supported_currencies' )
		);
	}

	/**
	 * @param array<string, mixed> $row Row being mapped.
	 *
	 * @return list<CountryCode>
	 *
	 * @throws PersistenceException When the stored list is unreadable.
	 */
	private function countries( array $row ): array {
		return array_map(
			static fn ( string $code ): CountryCode => CountryCode::fromString( $code ),
			$this->decodeList( $row, 'supported_countries' )
		);
	}

	/**
	 * @param array<string, mixed> $row    Row being mapped.
	 * @param string               $column Column holding a JSON list of strings.
	 *
	 * @return list<string>
	 *
	 * @throws PersistenceException When the column holds something other than a JSON list of strings.
	 */
	private function decodeList( array $row, string $column ): array {
		$raw = $row[ $column ] ?? null;

		// NULL and '' both mean "no restriction", which is the common case and
		// must not be confused with "unparsable".
		if ( null === $raw || '' === $raw ) {
			return [];
		}

		if ( ! is_string( $raw ) ) {
			throw PersistenceException::malformedRow( TableNames::CONNECTIONS, $column . ' is not a string' );
		}

		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) ) {
			throw PersistenceException::malformedRow( TableNames::CONNECTIONS, $column . ' is not valid JSON' );
		}

		// Shape is not checked beyond "array": a JSON object such as
		// {"0":"USD"} is accepted, because that is what json_encode() produces
		// from an array whose keys stopped being sequential, and the intent is
		// unambiguous. Strictness lives on the VALUES instead -- every entry is
		// validated as a real code below and by CurrencyCode/CountryCode. That
		// is the check that matters: a bad value could widen what the
		// connection serves, whereas a surprising key shape cannot.

		$values = [];

		foreach ( $decoded as $item ) {
			if ( ! is_string( $item ) ) {
				throw PersistenceException::malformedRow(
					TableNames::CONNECTIONS,
					$column . ' contains a non-string entry'
				);
			}

			$values[] = $item;
		}

		return $values;
	}

	/**
	 * @param list<string> $values Codes to store.
	 *
	 * @throws PersistenceException When the list cannot be encoded.
	 */
	private function encodeList( array $values ): string {
		// json_encode() rather than wp_json_encode(): this class must run in the
		// unit suite, which has no WordPress. The input is a list of validated
		// two- and three-letter codes, so there is nothing for WordPress's
		// wrapper to protect against here.
		$encoded = json_encode( array_values( $values ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

		if ( ! is_string( $encoded ) ) {
			throw PersistenceException::writeFailed( TableNames::CONNECTIONS, 'encode a restriction list' );
		}

		return $encoded;
	}

	/**
	 * @param array<string, mixed> $row    Row being mapped.
	 * @param string               $column Required column.
	 *
	 * @throws PersistenceException When absent or empty.
	 */
	private function requireString( array $row, string $column ): string {
		$value = $row[ $column ] ?? null;

		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			throw PersistenceException::malformedRow( TableNames::CONNECTIONS, $column . ' is missing' );
		}

		return $value;
	}

	/**
	 * MySQL hands tinyint back as the string "0" or "1" depending on driver and
	 * PHP version, so neither (bool) nor === 1 is safe on its own.
	 *
	 * @param mixed $value Raw column value.
	 */
	private function toBool( mixed $value ): bool {
		return in_array( $value, [ 1, '1', true ], true );
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
