<?php
declare( strict_types=1 );

namespace PRWC\Tests\Unit\Routing;

use RuntimeException;
use PRWC\Domain\RoutingContext;
use PRWC\Contracts\ConditionInterface;

/**
 * A condition that does exactly what a test tells it to.
 *
 * Lets the engine and evaluator tests exercise matching, non-matching and
 * exploding conditions without dragging a real condition's own rules in.
 */
final class StubCondition implements ConditionInterface {

	/**
	 * @param callable(mixed, RoutingContext): bool $behaviour What evaluate() does.
	 */
	private function __construct(
		private readonly string $id,
		private readonly mixed $behaviour
	) {}

	public static function matching( string $id = 'stub_yes' ): self {
		return new self( $id, static fn (): bool => true );
	}

	public static function notMatching( string $id = 'stub_no' ): self {
		return new self( $id, static fn (): bool => false );
	}

	/**
	 * A condition from a badly written add-on.
	 */
	public static function throwing( string $id = 'stub_boom' ): self {
		return new self(
			$id,
			static function (): bool {
				throw new RuntimeException( 'condition exploded' );
			}
		);
	}

	/**
	 * Matches when the stored value is the string "yes", so that tests can
	 * check the value actually reaches the condition.
	 */
	public static function echoing( string $id = 'stub_echo' ): self {
		return new self( $id, static fn ( mixed $value ): bool => 'yes' === $value );
	}

	public function id(): string {
		return $this->id;
	}

	public function label(): string {
		return 'Stub';
	}

	/**
	 * @return array<string, mixed>
	 */
	public function valueSchema(): array {
		return [
			'type'   => 'object',
			'fields' => [],
		];
	}

	public function evaluate( mixed $value, RoutingContext $context ): bool {
		return ( $this->behaviour )( $value, $context );
	}
}
