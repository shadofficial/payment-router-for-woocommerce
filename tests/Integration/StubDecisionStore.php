<?php
declare( strict_types=1 );

namespace PRWC\Tests\Integration;

use PRWC\Platform\WordPress\Checkout\ProvisionalDecisionStore;

/**
 * A provisional store a test can set directly.
 *
 * Stands in for the WooCommerce session, which does not exist in a CLI
 * process -- which is exactly why the context-hash guard went untested until
 * the store was extracted.
 */
final class StubDecisionStore implements ProvisionalDecisionStore {

	private ?string $hash;

	public function __construct( ?string $hash = null ) {
		$this->hash = $hash;
	}

	public function remember( string $hash ): void {
		$this->hash = $hash;
	}

	public function recall(): ?string {
		return $this->hash;
	}
}
