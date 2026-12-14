<?php
declare( strict_types=1 );

namespace PRWC\Persistence\Schema;

/**
 * One forward schema change.
 *
 * There is deliberately no down() method. Rolling a schema migration backwards
 * on a live store that has already written data into the new shape destroys
 * that data, and the "safe" rollbacks are the ones that would not have needed
 * one. Reversal is a new forward migration.
 *
 * @internal
 */
interface MigrationInterface {

	/**
	 * Sortable version identifier, e.g. '2026_10_17_0001'.
	 *
	 * String rather than integer so the date is readable, and so two
	 * migrations authored on the same day cannot collide silently.
	 */
	public function version(): string;

	/**
	 * Short description, used in logs.
	 */
	public function describe(): string;

	/**
	 * Apply the change.
	 *
	 * Must be idempotent: dbDelta() semantics, CREATE TABLE IF NOT EXISTS, and
	 * column checks before ALTER. A migration can be re-entered after a
	 * timeout or a fatal error mid-run, and must tolerate that.
	 *
	 * @throws MigrationFailedException When the change could not be applied.
	 */
	public function up(): void;
}
