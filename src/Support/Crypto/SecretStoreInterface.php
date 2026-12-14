<?php
declare( strict_types=1 );

namespace PRWC\Support\Crypto;

/**
 * Symmetric encryption for credentials at rest.
 *
 * Provider API keys and webhook signing secrets are stored encrypted so that a
 * database dump alone -- the overwhelmingly common breach shape for WordPress
 * -- is not sufficient to move money. The key lives in wp-config.php, outside
 * the database.
 *
 * This is an interface rather than a concrete class so that a managed
 * deployment can back it with an external key service (Azure Key Vault, AWS
 * KMS) without touching the repositories that consume it.
 *
 * @internal Implementations are swappable; the interface itself is stable.
 */
interface SecretStoreInterface {

	/**
	 * Required key length in bytes. AES-256 means a 256-bit key.
	 */
	public const KEY_BYTES = 32;

	/**
	 * Encrypt a plaintext secret.
	 *
	 * @param string $plaintext Raw secret, e.g. an API key.
	 *
	 * @return string Self-describing, versioned envelope safe for a TEXT column.
	 *
	 * @throws CryptoException When encryption fails.
	 */
	public function encrypt( string $plaintext ): string;

	/**
	 * Decrypt an envelope produced by encrypt().
	 *
	 * @param string $envelope Value previously returned by encrypt().
	 *
	 * @return string The original plaintext.
	 *
	 * @throws CryptoException When the envelope is malformed, or fails authentication.
	 */
	public function decrypt( string $envelope ): string;
}
