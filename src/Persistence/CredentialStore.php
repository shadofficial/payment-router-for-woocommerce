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

use PRWC\Support\Clock\ClockInterface;
use PRWC\Support\Crypto\CryptoException;
use PRWC\Support\Crypto\SecretStoreInterface;
use PRWC\Support\Logging\LoggerInterface;

/**
 * The only way to reach a connection's credentials.
 *
 * @internal
 *
 * Separate from ConnectionRepository on purpose. The repository is called on
 * every cart request; this is called by the provider adapter at the moment of
 * payment and by the admin when credentials are saved. Keeping them apart means
 * "where can a secret escape from?" has a one-class answer.
 *
 * Nothing here is memoised. A decrypted API key held in a request-lifetime
 * cache is a key sitting in memory long after it was needed, and it would show
 * up in any stack trace or crash dump taken afterwards.
 *
 * Two classes of value, two treatments:
 *
 *   - public_config is stored as plain JSON. For Stripe that is the publishable
 *     key, which the browser needs at Elements mount time; it is public by
 *     design and encrypting it would buy nothing.
 *   - secrets is an encrypted envelope. It is never selected by the routing
 *     path and never returned by REST.
 */
final class CredentialStore {

	public function __construct(
		private readonly SecretStoreInterface $secretStore,
		private readonly LoggerInterface $logger,
		private readonly ClockInterface $clock
	) {}

	public const MODE_TEST = 'test';
	public const MODE_LIVE = 'live';

	/**
	 * Which mode an account is currently paying through.
	 *
	 * Stored in public_config rather than inferred, so a merchant who has
	 * entered both key sets controls which one takes money. Defaults to test:
	 * if the setting is ever lost, the safe failure is charging nothing real.
	 */
	public function modeFor( string $uuid ): string {
		$mode = $this->publicConfigFor( $uuid )['mode'] ?? null;

		return self::MODE_LIVE === $mode ? self::MODE_LIVE : self::MODE_TEST;
	}

	/**
	 * Which modes have credentials stored.
	 *
	 * @return list<string>
	 */
	public function storedModes( string $uuid ): array {
		$blob = $this->rawSecrets( $uuid );

		if ( ! $this->isModeKeyed( $blob ) ) {
			// Credentials saved before modes existed. They are whatever they
			// are, and reporting a mode for them would be a guess.
			return [] === $blob ? [] : [ $this->detectMode( $blob ) ];
		}

		$modes = [];

		foreach ( [ self::MODE_TEST, self::MODE_LIVE ] as $mode ) {
			if ( is_array( $blob[ $mode ] ?? null ) && [] !== $blob[ $mode ] ) {
				$modes[] = $mode;
			}
		}

		return $modes;
	}

	/**
	 * Decrypt the credentials for one connection.
	 *
	 * @return array<string, mixed> Empty when none are stored.
	 *
	 * @throws PersistenceException When stored credentials will not decrypt.
	 */
	public function secretsFor( string $uuid ): array {
		$envelope = $this->column( $uuid, 'secrets' );

		if ( null === $envelope || '' === $envelope ) {
			return [];
		}

		try {
			$plaintext = $this->secretStore->decrypt( $envelope );
		} catch ( CryptoException $error ) {
			// The crypto message is deliberately not propagated: it distinguishes
			// a wrong key from a tampered envelope, which is an oracle. The log
			// gets the uuid and nothing else.
			$this->logger->error(
				'Stored credentials could not be decrypted.',
				[ 'connection_uuid' => $uuid ]
			);

			throw PersistenceException::credentialsUnreadable( $uuid );
		}

		$decoded = json_decode( $plaintext, true );

		// Overwritten rather than left to the garbage collector.
		$plaintext = str_repeat( "\0", strlen( $plaintext ) );
		unset( $plaintext );

		if ( ! is_array( $decoded ) ) {
			throw PersistenceException::credentialsUnreadable( $uuid );
		}

		if ( ! $this->isModeKeyed( $decoded ) ) {
			// Saved before modes existed: one flat set, which is simply the
			// credentials this account uses. Returning it unchanged is what
			// keeps every account configured before this feature working,
			// and is why this is a read-time concern rather than a migration.
			return $decoded;
		}

		$mode = $this->modeFor( $uuid );
		$set  = $decoded[ $mode ] ?? [];

		return is_array( $set ) ? $set : [];
	}

	/**
	 * Decrypt one key set, whichever is active.
	 *
	 * secretsFor() returns the set that takes payments; this returns the set
	 * asked for, so the live keys can be checked while the account still pays
	 * with its test keys. A set saved before modes existed belongs to the
	 * mode its own key prefixes say it does.
	 *
	 * @param string $mode MODE_TEST or MODE_LIVE.
	 *
	 * @return array<string, mixed> Empty when that set is not stored.
	 *
	 * @throws PersistenceException When stored credentials will not decrypt.
	 */
	public function secretsForMode( string $uuid, string $mode ): array {
		$raw = $this->rawSecrets( $uuid );

		if ( [] === $raw ) {
			return [];
		}

		if ( ! $this->isModeKeyed( $raw ) ) {
			return $this->detectMode( $raw ) === $mode ? $raw : [];
		}

		$set = $raw[ $mode ] ?? [];

		return is_array( $set ) ? $set : [];
	}

	/**
	 * The stored blob exactly as written, without resolving a mode.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws PersistenceException When stored credentials will not decrypt.
	 */
	private function rawSecrets( string $uuid ): array {
		$envelope = $this->column( $uuid, 'secrets' );

		if ( null === $envelope || '' === $envelope ) {
			return [];
		}

		try {
			$plaintext = $this->secretStore->decrypt( $envelope );
		} catch ( CryptoException $error ) {
			$this->logger->error(
				'Stored credentials could not be decrypted.',
				[ 'connection_uuid' => $uuid ]
			);

			throw PersistenceException::credentialsUnreadable( $uuid );
		}

		$decoded = json_decode( $plaintext, true );

		$plaintext = str_repeat( "\0", strlen( $plaintext ) );
		unset( $plaintext );

		return is_array( $decoded ) ? $decoded : [];
	}

	/**
	 * Whether a blob is the mode-keyed shape rather than one flat set.
	 *
	 * Decided by structure, not by a version flag: a blob whose only
	 * top-level keys are `test` and `live`, each holding a map, cannot also
	 * be a credential set -- no provider names a credential "test".
	 *
	 * @param array<string, mixed> $blob Decoded secrets.
	 */
	private function isModeKeyed( array $blob ): bool {
		if ( [] === $blob ) {
			return false;
		}

		foreach ( $blob as $key => $value ) {
			if ( ! in_array( $key, [ self::MODE_TEST, self::MODE_LIVE ], true ) ) {
				return false;
			}

			if ( ! is_array( $value ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Guess which mode a flat, pre-modes credential set belongs to.
	 *
	 * Reads the live/test marker any Stripe-style key carries. Falls back to
	 * test, because mislabelling live keys as test costs a merchant a failed
	 * payment while the reverse costs them a real charge.
	 *
	 * @param array<string, mixed> $secrets A flat credential set.
	 */
	private function detectMode( array $secrets ): string {
		foreach ( $secrets as $value ) {
			if ( is_string( $value ) && 1 === preg_match( '/^(sk|pk|rk)_live_/', $value ) ) {
				return self::MODE_LIVE;
			}
		}

		return self::MODE_TEST;
	}

	/**
	 * Update one mode's secrets, keeping everything else.
	 *
	 * Two things are preserved, and both matter:
	 *
	 *   - The other mode. Saving live keys must not wipe the test ones; a
	 *     merchant switching back to test after a release would otherwise
	 *     find the account empty.
	 *   - Fields left blank. Stored secrets are write-only and cannot be
	 *     shown, so the form sends blanks for whatever was not touched.
	 *     Replacing wholesale would mean correcting a typo in the webhook
	 *     secret silently erased the API key.
	 *
	 * A set saved before modes existed is carried into whichever mode its
	 * own key prefixes say it belongs to, so upgrading loses nothing.
	 *
	 * Clearing a credential is deliberately not possible here: a blank means
	 * "unchanged", and erasing has its own explicit action.
	 *
	 * @param array<string, string> $secrets Values to set.
	 * @param string                $mode    Mode being edited.
	 *
	 * @throws PersistenceException When the connection is unknown or the write fails.
	 */
	public function mergeSecrets( string $uuid, array $secrets, string $mode = self::MODE_TEST ): void {
		$mode = self::MODE_LIVE === $mode ? self::MODE_LIVE : self::MODE_TEST;
		$blob = $this->rawSecrets( $uuid );

		if ( ! $this->isModeKeyed( $blob ) ) {
			// Upgrade in place. The existing flat set keeps its own mode,
			// which may not be the one being edited.
			$blob = [] === $blob ? [] : [ $this->detectMode( $blob ) => $blob ];
		}

		$existing = $blob[ $mode ] ?? [];
		$merged   = is_array( $existing ) ? $existing : [];

		foreach ( $secrets as $name => $value ) {
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$merged[ $name ] = $value;
			}
		}

		$blob[ $mode ] = $merged;

		try {
			$this->storeSecrets( $uuid, $blob );
		} finally {
			// Shorten the window in which decrypted keys sit in memory.
			$blob   = [];
			$merged = [];
			unset( $blob, $merged, $existing );
		}
	}

	/**
	 * Encrypt and store credentials, replacing whatever was there.
	 *
	 * @param array<string, mixed> $secrets Provider-defined credential map.
	 *
	 * @throws PersistenceException When the connection is unknown, or the write fails.
	 */
	public function storeSecrets( string $uuid, array $secrets ): void {
		$this->assertConnectionExists( $uuid );

		// json_encode() rather than wp_json_encode(): the wrapper's filters are
		// a place a secret could be observed on its way past.
		$encoded = json_encode( $secrets ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

		if ( ! is_string( $encoded ) ) {
			throw PersistenceException::writeFailed( TableNames::CONNECTIONS, 'encode credentials' );
		}

		$this->write( $uuid, [ 'secrets' => $this->secretStore->encrypt( $encoded ) ] );

		$this->logger->info(
			'Connection credentials updated.',
			[
				'connection_uuid' => $uuid,
				// The key NAMES are safe and genuinely useful when diagnosing a
				// provider rejecting a credential set. The values are not here.
				'fields'          => array_keys( $secrets ),
			]
		);
	}

	/**
	 * Whether credentials are stored, without loading them.
	 *
	 * The admin needs to show "configured" or "not configured". It never needs
	 * the value to decide that, so this answers with a boolean computed in the
	 * database -- the envelope is not selected, let alone decrypted.
	 */
	public function hasSecrets( string $uuid ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- credentials are never cached.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT 1 FROM %i WHERE uuid = %s AND secrets IS NOT NULL AND secrets != %s',
				TableNames::prefixed( TableNames::CONNECTIONS ),
				$uuid,
				''
			)
		);

		return null !== $found;
	}

	/**
	 * Non-secret provider configuration, safe to expose.
	 *
	 * @return array<string, mixed>
	 */
	public function publicConfigFor( string $uuid ): array {
		$raw = $this->column( $uuid, 'public_config' );

		if ( null === $raw || '' === $raw ) {
			return [];
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? $decoded : [];
	}

	/**
	 * @param array<string, mixed> $config Non-secret provider configuration.
	 *
	 * @throws PersistenceException When the connection is unknown, or the write fails.
	 */
	public function storePublicConfig( string $uuid, array $config ): void {
		$this->assertConnectionExists( $uuid );

		$encoded = wp_json_encode( $config );

		if ( ! is_string( $encoded ) ) {
			throw PersistenceException::writeFailed( TableNames::CONNECTIONS, 'encode public configuration' );
		}

		$this->write( $uuid, [ 'public_config' => $encoded ] );
	}

	/**
	 * Erase credentials while keeping the connection.
	 *
	 * Used when a merchant disconnects an account. The routing history stays
	 * readable; the keys do not.
	 *
	 * @throws PersistenceException When the write fails.
	 */
	public function forget( string $uuid ): void {
		$this->write(
			$uuid,
			[
				'secrets'       => null,
				'public_config' => null,
			]
		);

		$this->logger->info( 'Connection credentials erased.', [ 'connection_uuid' => $uuid ] );
	}

	/**
	 * @param array<string, mixed> $data Columns to write.
	 *
	 * @throws PersistenceException When the write fails.
	 */
	private function write( string $uuid, array $data ): void {
		global $wpdb;

		$data['updated_at'] = gmdate( 'Y-m-d H:i:s', $this->clock->timestamp() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- credentials are never cached.
		$written = $wpdb->update(
			TableNames::prefixed( TableNames::CONNECTIONS ),
			$data,
			[ 'uuid' => $uuid ]
		);

		if ( false === $written ) {
			throw PersistenceException::writeFailed( TableNames::CONNECTIONS, 'store credentials' );
		}
	}

	/**
	 * @param string $column One of the credential columns.
	 *
	 * @return string|null Raw column value.
	 */
	private function column( string $uuid, string $column ): ?string {
		global $wpdb;

		$table = TableNames::prefixed( TableNames::CONNECTIONS );

		// Both the column and the table are bound as identifiers with %i, so
		// neither is interpolated. $column is already a literal chosen by this
		// class rather than a caller's string; binding it as well means that
		// stays true even if a future caller is less careful.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- credentials are never cached.
		$value = $wpdb->get_var(
			$wpdb->prepare( 'SELECT %i FROM %i WHERE uuid = %s', $column, $table, $uuid )
		);

		return is_string( $value ) ? $value : null;
	}

	/**
	 * @throws PersistenceException When no such connection exists.
	 */
	private function assertConnectionExists( string $uuid ): void {
		global $wpdb;

		$table = TableNames::prefixed( TableNames::CONNECTIONS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table, existence probe.
		$found = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM %i WHERE uuid = %s', $table, $uuid )
		);

		if ( null === $found ) {
			throw PersistenceException::unknownConnection( $uuid );
		}
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
