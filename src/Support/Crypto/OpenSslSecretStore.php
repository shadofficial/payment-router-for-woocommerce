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
// esc_html() is also unavailable here: this directory is framework-free, and
// bin/verify-architecture.php fails the build on any WordPress call.

namespace PRWC\Support\Crypto;

/**
 * AES-256-GCM secret storage.
 *
 * GCM is authenticated encryption: tampering with stored ciphertext produces a
 * decryption failure rather than silently different plaintext. That matters
 * here because the plaintext is an API key that would otherwise be sent to a
 * payment provider.
 *
 * OpenSSL is used rather than libsodium's AEAD because sodium's AES-256-GCM
 * implementation is only available on CPUs with AES-NI
 * (sodium_crypto_aead_aes256gcm_is_available()), whereas OpenSSL's is
 * universally present. libsodium is still used for the operations where it is
 * strictly better: constant-time comparison and memory zeroing.
 *
 * Envelope format:
 *
 *     prwc1.<base64url( iv[12] || tag[16] || ciphertext )>
 *
 * The version prefix is authenticated as additional data, so an attacker cannot
 * downgrade a v2 envelope to v1 by rewriting the prefix.
 *
 * @internal
 */
final class OpenSslSecretStore implements SecretStoreInterface {

	private const CIPHER    = 'aes-256-gcm';
	private const VERSION   = 'prwc1';
	private const IV_BYTES  = 12;
	private const TAG_BYTES = 16;
	private const SEPARATOR = '.';

	public function __construct(
		private readonly KeyProviderInterface $keyProvider
	) {}

	public function encrypt( string $plaintext ): string {
		$key = $this->resolveKey();

		$iv  = random_bytes( self::IV_BYTES );
		$tag = '';

		$ciphertext = openssl_encrypt(
			$plaintext,
			self::CIPHER,
			$key,
			OPENSSL_RAW_DATA,
			$iv,
			$tag,
			self::VERSION,
			self::TAG_BYTES
		);

		$this->wipe( $key );

		if ( false === $ciphertext ) {
			throw CryptoException::encryptionFailed();
		}

		return self::VERSION . self::SEPARATOR . $this->base64UrlEncode( $iv . $tag . $ciphertext );
	}

	public function decrypt( string $envelope ): string {
		$parts = explode( self::SEPARATOR, $envelope, 2 );

		if ( 2 !== count( $parts ) ) {
			throw CryptoException::malformedEnvelope( 'missing version prefix' );
		}

		[ $version, $payload ] = $parts;

		if ( ! hash_equals( self::VERSION, $version ) ) {
			throw CryptoException::malformedEnvelope( 'unsupported envelope version' );
		}

		$binary = $this->base64UrlDecode( $payload );

		if ( null === $binary ) {
			throw CryptoException::malformedEnvelope( 'payload is not valid base64url' );
		}

		// An empty plaintext encrypts to a zero-length ciphertext, so a payload of
		// exactly iv+tag is valid. Only shorter than that is structurally broken.
		if ( strlen( $binary ) < self::IV_BYTES + self::TAG_BYTES ) {
			throw CryptoException::malformedEnvelope( 'payload too short' );
		}

		$iv         = substr( $binary, 0, self::IV_BYTES );
		$tag        = substr( $binary, self::IV_BYTES, self::TAG_BYTES );
		$ciphertext = substr( $binary, self::IV_BYTES + self::TAG_BYTES );

		$key = $this->resolveKey();

		$plaintext = openssl_decrypt(
			$ciphertext,
			self::CIPHER,
			$key,
			OPENSSL_RAW_DATA,
			$iv,
			$tag,
			$version
		);

		$this->wipe( $key );

		if ( false === $plaintext ) {
			throw CryptoException::decryptionFailed();
		}

		return $plaintext;
	}

	/**
	 * Fetch and validate the key.
	 *
	 * @throws CryptoException When OpenSSL lacks the cipher, or the key is the wrong length.
	 */
	private function resolveKey(): string {
		if ( ! function_exists( 'openssl_encrypt' )
			|| ! in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
			throw CryptoException::missingExtension();
		}

		$key = $this->keyProvider->key();

		if ( self::KEY_BYTES !== strlen( $key ) ) {
			throw CryptoException::badKeyLength( strlen( $key ) );
		}

		return $key;
	}

	/**
	 * Zero key material as soon as it is no longer needed.
	 *
	 * Best-effort: PHP strings are copy-on-write and the engine may hold other
	 * copies. It still shortens the window in which a core dump or a verbose
	 * stack trace would expose the key.
	 *
	 * @param string $secret Passed by reference so the original is overwritten.
	 */
	private function wipe( string &$secret ): void {
		if ( function_exists( 'sodium_memzero' ) ) {
			sodium_memzero( $secret );
			return;
		}

		$secret = str_repeat( "\0", strlen( $secret ) );
	}

	// base64 here is transport encoding, not obfuscation: the envelope has to
	// survive a varchar column and a JSON response, and the ciphertext it
	// carries is already AES-256-GCM. The sniff cannot tell the two uses apart,
	// so it is answered here rather than switched off for the whole project.
	private function base64UrlEncode( string $binary ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- see above.
		return rtrim( strtr( base64_encode( $binary ), '+/', '-_' ), '=' );
	}

	/**
	 * @return string|null Null when the input is not valid base64url.
	 */
	private function base64UrlDecode( string $encoded ): ?string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- transport encoding; strict mode rejects anything malformed.
		$decoded = base64_decode( strtr( $encoded, '-_', '+/' ), true );

		return false === $decoded ? null : $decoded;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
