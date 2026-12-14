<?php
declare( strict_types=1 );

namespace PRWC\Domain;

/**
 * One payment-provider account a payment can be routed to.
 *
 * PUBLIC API.
 *
 * Credentials are deliberately absent. This object travels into REST
 * responses, logs and the rule builder; a secret reachable from here would
 * eventually be serialised into one of them. The provider adapter fetches
 * credentials by uuid from the encrypted store instead.
 *
 * @api
 */
final class Connection {

	/**
	 * @param list<CurrencyCode> $supportedCurrencies Empty means "no restriction".
	 * @param list<CountryCode>  $supportedCountries  Empty means "no restriction".
	 */
	private function __construct(
		private readonly string $uuid,
		private readonly string $providerId,
		private readonly string $label,
		private readonly bool $enabled,
		private readonly bool $isDefault,
		private readonly array $supportedCurrencies,
		private readonly array $supportedCountries
	) {}

	/**
	 * @param string             $uuid                Stable identifier, generated at creation.
	 * @param string             $providerId          Provider slug, such as the Stripe adapter's.
	 * @param string             $label               Merchant-facing name.
	 * @param list<CurrencyCode> $supportedCurrencies Empty means "no restriction".
	 * @param list<CountryCode>  $supportedCountries  Empty means "no restriction".
	 *
	 * @throws InvalidValueException When the uuid or provider id is empty.
	 */
	public static function create(
		string $uuid,
		string $providerId,
		string $label,
		bool $enabled = true,
		bool $isDefault = false,
		array $supportedCurrencies = [],
		array $supportedCountries = []
	): self {
		if ( '' === trim( $uuid ) ) {
			throw InvalidValueException::emptyValue( 'A connection uuid' );
		}

		if ( '' === trim( $providerId ) ) {
			throw InvalidValueException::emptyValue( 'A provider id' );
		}

		return new self(
			$uuid,
			$providerId,
			$label,
			$enabled,
			$isDefault,
			array_values( $supportedCurrencies ),
			array_values( $supportedCountries )
		);
	}

	public function uuid(): string {
		return $this->uuid;
	}

	public function providerId(): string {
		return $this->providerId;
	}

	public function label(): string {
		return $this->label;
	}

	public function isEnabled(): bool {
		return $this->enabled;
	}

	public function isDefault(): bool {
		return $this->isDefault;
	}

	/**
	 * @return list<CurrencyCode>
	 */
	public function supportedCurrencies(): array {
		return $this->supportedCurrencies;
	}

	/**
	 * @return list<CountryCode>
	 */
	public function supportedCountries(): array {
		return $this->supportedCountries;
	}

	/**
	 * Whether this account can actually take this payment.
	 *
	 * Fails closed in one specific way worth noting: a connection restricted by
	 * country will not serve a cart whose country is still unknown. Routing a
	 * payment to a country-restricted account on the assumption that the
	 * customer will turn out to be in the right place is how a payment gets
	 * declined after the order exists.
	 */
	public function canServe( RoutingContext $context ): bool {
		if ( ! $this->enabled ) {
			return false;
		}

		if ( [] !== $this->supportedCurrencies && ! $this->supportsCurrency( $context->currency() ) ) {
			return false;
		}

		if ( [] === $this->supportedCountries ) {
			return true;
		}

		$country = $context->billingCountry() ?? $context->shippingCountry();

		if ( null === $country ) {
			return false;
		}

		return $this->supportsCountry( $country );
	}

	private function supportsCurrency( CurrencyCode $currency ): bool {
		foreach ( $this->supportedCurrencies as $supported ) {
			if ( $supported->equals( $currency ) ) {
				return true;
			}
		}

		return false;
	}

	private function supportsCountry( CountryCode $country ): bool {
		foreach ( $this->supportedCountries as $supported ) {
			if ( $supported->equals( $country ) ) {
				return true;
			}
		}

		return false;
	}
}
