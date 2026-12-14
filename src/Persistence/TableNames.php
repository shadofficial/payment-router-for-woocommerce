<?php
declare( strict_types=1 );
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- these
// messages are developer-facing and never reach a response body. The REST layer
// catches domain exceptions and rethrows with literal-only text, and storage
// failures return a generic string, so no value taken from a request is ever
// echoed back; see Rest\InvalidRequestException and the controllers'
// storageError(). What the messages do reach is the log, where esc_html()
// would turn every quote and arrow into an entity and make the record harder
// to read than the failure it describes.

namespace PRWC\Persistence;

/**
 * Resolves this plugin's table names against the site prefix.
 *
 * @internal
 *
 * One place, so that a prefix is never hand-concatenated at a call site. Table
 * names cannot be bound as SQL placeholders, so every query interpolates them
 * directly -- which is safe only for as long as they provably come from this
 * fixed list rather than from anything a request can influence.
 *
 * On multisite each site has its own set, which is why the prefix is read at
 * call time rather than cached: switch_to_blog() changes it underneath us.
 */
final class TableNames {

	public const CONNECTIONS     = 'prwc_connections';
	public const RULES           = 'prwc_rules';
	public const RULE_CONDITIONS = 'prwc_rule_conditions';
	public const WEBHOOK_EVENTS  = 'prwc_webhook_events';

	/**
	 * Every table this plugin owns, unprefixed.
	 *
	 * @var list<string>
	 */
	private const ALL = [
		self::CONNECTIONS,
		self::RULES,
		self::RULE_CONDITIONS,
		self::WEBHOOK_EVENTS,
	];

	/**
	 * Not instantiable.
	 */
	private function __construct() {}

	/**
	 * Prefixed name of one of this plugin's tables.
	 *
	 * @param string $table One of the class constants.
	 *
	 * @throws PersistenceException When asked for a table this plugin does not own.
	 */
	public static function prefixed( string $table ): string {
		if ( ! in_array( $table, self::ALL, true ) ) {
			throw PersistenceException::unknownTable( $table );
		}

		global $wpdb;

		return $wpdb->prefix . $table;
	}

	/**
	 * @return list<string> Prefixed names, dependency order last-first for dropping.
	 */
	public static function allPrefixed(): array {
		return array_map(
			static fn ( string $table ): string => self::prefixed( $table ),
			self::ALL
		);
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
