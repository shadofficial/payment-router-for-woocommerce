<?php
declare( strict_types=1 );

namespace PRWC\Domain;

use InvalidArgumentException;

/**
 * A value object was handed something it cannot represent.
 *
 * PUBLIC API. Add-ons constructing domain values catch this.
 *
 * Thrown at construction time, never at evaluation time: a routing decision
 * must not depend on an exception escaping the engine. The engine treats a
 * condition that throws as "did not match" rather than letting this propagate
 * into checkout.
 *
 * @api
 */
final class InvalidValueException extends InvalidArgumentException {

	public static function notA( string $expected, string $given ): self {
		return new self( sprintf( '%s expected, got "%s".', $expected, $given ) );
	}

	public static function currencyMismatch( string $left, string $right ): self {
		return new self(
			sprintf( 'Cannot compare amounts in different currencies: %s and %s.', $left, $right )
		);
	}

	public static function tooPrecise( string $amount, string $currency, int $exponent ): self {
		return new self(
			sprintf(
				'Amount "%s" carries more precision than %s allows (%d decimal places).',
				$amount,
				$currency,
				$exponent
			)
		);
	}

	public static function emptyValue( string $what ): self {
		return new self( sprintf( '%s cannot be empty.', $what ) );
	}
}
