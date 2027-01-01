<?php
declare( strict_types=1 );

namespace PRWC\Routing\Gateways;

use PRWC\Domain\ConditionAssignment;
use PRWC\Domain\InvalidValueException;
use PRWC\Domain\MatchType;

/**
 * One rule about which payment methods a customer is offered.
 *
 * @internal
 *
 * Built from the same conditions as an account rule, but it ends differently:
 * instead of choosing an account, it hides payment methods or keeps only some.
 * Every matching rule applies, in order, rather than the first one winning,
 * because "no cash on delivery over $100" and "no cards outside Europe" are
 * meant to hold at the same time.
 */
final class GatewayRule {

	/**
	 * Payment method ids as WooCommerce writes them: bacs, cod, ppcp-gateway.
	 */
	public const GATEWAY_ID_PATTERN = '/^[A-Za-z0-9_\-]{1,100}$/';

	/**
	 * @param list<ConditionAssignment> $conditions Configured conditions.
	 * @param list<string>              $gatewayIds The payment methods it acts on.
	 */
	private function __construct(
		private readonly string $uuid,
		private readonly string $label,
		private readonly bool $enabled,
		private readonly MatchType $matchType,
		private readonly array $conditions,
		private readonly GatewayAction $action,
		private readonly array $gatewayIds
	) {}

	/**
	 * @param list<ConditionAssignment> $conditions Configured conditions.
	 * @param list<string>              $gatewayIds The payment methods it acts on.
	 *
	 * @throws InvalidValueException When the uuid is empty, or no usable payment method is listed.
	 */
	public static function create(
		string $uuid,
		string $label,
		bool $enabled,
		MatchType $matchType,
		array $conditions,
		GatewayAction $action,
		array $gatewayIds
	): self {
		if ( '' === trim( $uuid ) ) {
			throw InvalidValueException::emptyValue( 'A payment method rule uuid' );
		}

		$ids = [];

		foreach ( $gatewayIds as $id ) {
			if ( ! is_string( $id ) || 1 !== preg_match( self::GATEWAY_ID_PATTERN, $id ) ) {
				// The value is not echoed back: it came from outside.
				throw InvalidValueException::notA( 'payment method id', 'something else' );
			}

			$ids[ $id ] = true;
		}

		if ( [] === $ids ) {
			throw InvalidValueException::emptyValue( 'A payment method rule\'s list of methods' );
		}

		return new self(
			$uuid,
			$label,
			$enabled,
			$matchType,
			array_values( $conditions ),
			$action,
			array_keys( $ids )
		);
	}

	public function uuid(): string {
		return $this->uuid;
	}

	public function label(): string {
		return $this->label;
	}

	public function isEnabled(): bool {
		return $this->enabled;
	}

	public function matchType(): MatchType {
		return $this->matchType;
	}

	/**
	 * @return list<ConditionAssignment>
	 */
	public function conditions(): array {
		return $this->conditions;
	}

	public function action(): GatewayAction {
		return $this->action;
	}

	/**
	 * @return list<string>
	 */
	public function gatewayIds(): array {
		return $this->gatewayIds;
	}
}
