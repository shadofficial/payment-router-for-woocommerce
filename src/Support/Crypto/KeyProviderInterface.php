<?php
declare( strict_types=1 );

namespace PRWC\Support\Crypto;

/**
 * Supplies the raw key material used by a SecretStoreInterface.
 *
 * Separated from the cipher so that where a key comes from (wp-config.php, an
 * environment variable, a key vault) is independent of how it is used.
 *
 * @internal
 */
interface KeyProviderInterface {

	/**
	 * The encryption key.
	 *
	 * @return string Exactly SecretStoreInterface::KEY_BYTES raw bytes.
	 *
	 * @throws CryptoException When no usable key can be produced.
	 */
	public function key(): string;

	/**
	 * Whether the key came from a dedicated, purpose-defined constant.
	 *
	 * False means we fell back to deriving a key from WordPress's generic
	 * salts. That still works, but it couples credential encryption to salts
	 * that administrators are routinely told to rotate -- which would render
	 * every stored credential undecryptable. The admin layer uses this to warn.
	 */
	public function isDedicated(): bool;
}
