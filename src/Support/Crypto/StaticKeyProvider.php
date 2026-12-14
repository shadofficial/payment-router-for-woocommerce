<?php
declare( strict_types=1 );

namespace PRWC\Support\Crypto;

/**
 * A key provider holding key material given to it directly.
 *
 * Used by tests, and by any deployment that resolves its key from somewhere
 * other than wp-config.php (an environment variable, a key vault client) and
 * simply needs to hand the bytes over.
 *
 * @internal
 */
final class StaticKeyProvider implements KeyProviderInterface {

	/**
	 * @param string $key        Exactly SecretStoreInterface::KEY_BYTES raw bytes.
	 * @param bool   $isDedicated Whether this key is purpose-specific.
	 */
	public function __construct(
		private readonly string $key,
		private readonly bool $isDedicated = true
	) {}

	/**
	 * Build a provider with a freshly generated random key.
	 */
	public static function random(): self {
		return new self( random_bytes( SecretStoreInterface::KEY_BYTES ) );
	}

	public function key(): string {
		return $this->key;
	}

	public function isDedicated(): bool {
		return $this->isDedicated;
	}
}
