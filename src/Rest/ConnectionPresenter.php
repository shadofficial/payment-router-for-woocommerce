<?php
declare( strict_types=1 );

namespace PRWC\Rest;

use PRWC\Domain\Connection;
use PRWC\Domain\CountryCode;
use PRWC\Domain\CurrencyCode;

/**
 * Shapes a Connection for an API response.
 *
 * @internal
 *
 * There is no code path from here to the secrets column, and that is the
 * design. A presenter that merely "remembers not to include" credentials is one
 * refactor away from including them; this one is handed a Connection, which has
 * never carried them in the first place.
 *
 * Credential state is reported as a boolean. The admin needs to know whether an
 * account is configured; it never needs the value to decide that.
 */
final class ConnectionPresenter {

	/**
	 * @param bool                 $hasCredentials Whether an encrypted envelope is stored.
	 * @param array<string, mixed> $publicConfig   Non-secret provider configuration.
	 * @param string               $webhookUrl     Endpoint for this connection, or '' when the provider sends none.
	 * @param string               $mode           Which key set takes payments: 'test' or 'live'.
	 * @param list<string>         $storedModes    Modes that have credentials stored.
	 *
	 * @return array<string, mixed>
	 */
	public function present(
		Connection $connection,
		bool $hasCredentials,
		array $publicConfig = [],
		string $webhookUrl = '',
		string $mode = 'test',
		array $storedModes = []
	): array {
		return [
			'uuid'                 => $connection->uuid(),
			'provider_id'          => $connection->providerId(),
			'label'                => $connection->label(),
			'enabled'              => $connection->isEnabled(),
			'is_default'           => $connection->isDefault(),
			'supported_currencies' => array_map(
				static fn ( CurrencyCode $code ): string => $code->toString(),
				$connection->supportedCurrencies()
			),
			'supported_countries'  => array_map(
				static fn ( CountryCode $code ): string => $code->toString(),
				$connection->supportedCountries()
			),
			'has_credentials'      => $hasCredentials,
			// Which key set is live, and which sets exist. Still no values:
			// knowing that live keys are stored is not knowing what they are.
			'mode'                 => $mode,
			'stored_modes'         => $storedModes,
			'public_config'        => IdentityRecords::withoutRecords( $publicConfig ),
			// What the provider says each key set's account is. Server-written
			// labels, never secrets; see IdentityRecords.
			'account_identities'   => (object) IdentityRecords::from( $publicConfig ),
			// Shown so the merchant can paste it into the provider's
			// dashboard. Empty for a provider that sends no webhooks, so the
			// admin does not display an endpoint nothing will ever call.
			'webhook_url'          => $webhookUrl,
		];
	}

	/**
	 * @param list<Connection>                    $connections   Connections to present.
	 * @param array<string, bool>                 $credentialed  Keyed by uuid.
	 * @param array<string, array<string, mixed>> $publicConfigs Keyed by uuid.
	 * @param array<string, string>               $webhookUrls   Keyed by uuid.
	 * @param array<string, string>               $modes         Keyed by uuid.
	 * @param array<string, list<string>>         $storedModes   Keyed by uuid.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function presentMany(
		array $connections,
		array $credentialed = [],
		array $publicConfigs = [],
		array $webhookUrls = [],
		array $modes = [],
		array $storedModes = []
	): array {
		return array_map(
			fn ( Connection $connection ): array => $this->present(
				$connection,
				$credentialed[ $connection->uuid() ] ?? false,
				$publicConfigs[ $connection->uuid() ] ?? [],
				$webhookUrls[ $connection->uuid() ] ?? '',
				$modes[ $connection->uuid() ] ?? 'test',
				$storedModes[ $connection->uuid() ] ?? []
			),
			$connections
		);
	}
}
