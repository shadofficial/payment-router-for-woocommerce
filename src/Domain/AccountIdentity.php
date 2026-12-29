<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * Who a set of credentials belongs to, as the payment provider reports it.
 *
 * PUBLIC API. Returned by Contracts\IdentifiesAccounts.
 *
 * The name a merchant types for an account is a label they chose and can get
 * wrong. This is the provider's own answer, so the admin can show it beside
 * that label and catch the mistakes a label cannot: test and live keys copied
 * from two different accounts, or two router accounts pointed at the same
 * provider account.
 *
 * ## Labels, not secrets
 *
 * Every field is something the provider prints on its dashboard, its invoices
 * and its receipts. Nothing here can take a payment or read one, so it is
 * stored in the clear and sent to the admin screen. Contact details -- an
 * email address, an owner's name -- are deliberately absent: they are
 * personal data, and identifying an account does not need them.
 *
 * Constructed through create() for providers and fromArray() for storage.
 * fromArray() is tolerant: a stored record that no longer reads returns null
 * rather than throwing, so a bad row costs the label, not the screen.
 *
 * @since 0.3.0
 * @api
 */
final class AccountIdentity {

	/**
	 * Bounds on what is kept, so a provider returning something unexpected
	 * cannot fill the connections table.
	 */
	private const MAX_ID   = 255;
	private const MAX_NAME = 200;

	private function __construct(
		private readonly string $accountId,
		private readonly string $displayName,
		private readonly ?string $country,
		private readonly ?string $defaultCurrency
	) {}

	/**
	 * @param string      $accountId       The provider's id for the account, such as acct_1Nv0FGQ9RKHgCVdK.
	 * @param string      $displayName     The account's business name, or empty when it has none.
	 * @param string|null $country         ISO 3166-1 alpha-2, or null when unknown.
	 * @param string|null $defaultCurrency ISO 4217, or null when unknown.
	 *
	 * @throws InvalidValueException When the account id is empty or too long.
	 */
	public static function create(
		string $accountId,
		string $displayName = '',
		?string $country = null,
		?string $defaultCurrency = null
	): self {
		$accountId = trim( $accountId );

		if ( '' === $accountId ) {
			throw InvalidValueException::emptyValue( 'An account id' );
		}

		if ( strlen( $accountId ) > self::MAX_ID ) {
			// The length, not the value: a provider's unexpected output does
			// not belong in an exception message.
			throw InvalidValueException::notA( 'An account id of at most 255 characters', 'a longer one' );
		}

		return new self(
			$accountId,
			self::name( $displayName ),
			self::code( $country, 2 ),
			self::code( $defaultCurrency, 3 )
		);
	}

	/**
	 * Read a stored record, or null when it is not one.
	 *
	 * @param mixed $stored Whatever was stored.
	 */
	public static function fromArray( mixed $stored ): ?self {
		if ( ! is_array( $stored ) || ! is_string( $stored['account_id'] ?? null ) ) {
			return null;
		}

		try {
			return self::create(
				$stored['account_id'],
				is_string( $stored['display_name'] ?? null ) ? $stored['display_name'] : '',
				is_string( $stored['country'] ?? null ) ? $stored['country'] : null,
				is_string( $stored['default_currency'] ?? null ) ? $stored['default_currency'] : null
			);
		} catch ( InvalidValueException $error ) {
			unset( $error );

			return null;
		}
	}

	public function accountId(): string {
		return $this->accountId;
	}

	/**
	 * The business name, or empty when the account has none set.
	 */
	public function displayName(): string {
		return $this->displayName;
	}

	public function country(): ?string {
		return $this->country;
	}

	public function defaultCurrency(): ?string {
		return $this->defaultCurrency;
	}

	/**
	 * @return array{account_id: string, display_name: string, country: string|null, default_currency: string|null}
	 */
	public function toArray(): array {
		return [
			'account_id'       => $this->accountId,
			'display_name'     => $this->displayName,
			'country'          => $this->country,
			'default_currency' => $this->defaultCurrency,
		];
	}

	/**
	 * A business name, with control characters removed and its length bounded.
	 */
	private static function name( string $raw ): string {
		$clean = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $raw );
		$clean = trim( is_string( $clean ) ? $clean : '' );

		return function_exists( 'mb_substr' )
			? mb_substr( $clean, 0, self::MAX_NAME, 'UTF-8' )
			: substr( $clean, 0, self::MAX_NAME );
	}

	/**
	 * An upper-case code of the given length, or null when it is not one.
	 */
	private static function code( ?string $raw, int $length ): ?string {
		if ( null === $raw ) {
			return null;
		}

		$upper = strtoupper( trim( $raw ) );

		return 1 === preg_match( '/^[A-Z]{' . $length . '}$/', $upper ) ? $upper : null;
	}
}
