<?php
declare( strict_types=1 );

namespace PRWC\Contracts;

use PRWC\Domain\Connection;

/**
 * Read-only access to the accounts a merchant has configured.
 *
 * PUBLIC API. Passed to Hooks::BOOTED as its second argument, and to
 * Hooks::FILTER_ROUTING_DECISION as its third.
 *
 * An add-on that overrides a routing decision has to know which accounts exist
 * before it can choose between them, and the repository holding them is marked
 * internal and may change in any release. This is the supported way to ask.
 *
 * Deliberately read-only. Creating, editing and deleting accounts stays with
 * the merchant: an add-on able to write here could route settlements into an
 * account the merchant never approved, and the order screen would then report a
 * payment they cannot reconcile.
 *
 * @api
 */
interface ConnectionDirectoryInterface {

	/**
	 * Every configured connection, including disabled ones.
	 *
	 * Disabled connections are included on purpose. An add-on choosing between
	 * accounts needs to see that one exists but is switched off, so that it can
	 * say so in its trace; filtering them out here would leave it unable to
	 * explain why it passed one over.
	 *
	 * @return list<Connection>
	 */
	public function all(): array;

	/**
	 * @return Connection|null Null when no connection has that uuid.
	 */
	public function findByUuid( string $uuid ): ?Connection;
}
