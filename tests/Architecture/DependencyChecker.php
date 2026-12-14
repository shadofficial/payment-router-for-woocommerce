<?php
declare( strict_types=1 );

namespace PRWC\Tests\Architecture;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Enforces the layering described in the architecture plan.
 *
 * The plan says Domain imports nothing, Routing imports only Domain and
 * Contracts, and nothing outside Platform/Admin/Rest/Persistence touches a
 * WordPress or WooCommerce symbol. Stated in a document, that lasts about two
 * sprints. Checked on every push, it lasts.
 *
 * This is what makes the routing engine genuinely unit-testable in
 * milliseconds without a WordPress bootstrap, and what will make a second
 * payment provider possible later without rewriting the engine.
 *
 * Deliberately implemented with the tokenizer and regular expressions rather
 * than a static-analysis framework: it must run on a bare checkout, with no
 * Composer install, so that it can gate everything else in CI.
 */
final class DependencyChecker {

	/**
	 * Directory => namespace prefixes it is allowed to import from.
	 *
	 * A directory absent from this map is unconstrained (the platform-facing
	 * layers). PHP's own global namespace is always allowed.
	 *
	 * @var array<string, list<string>>
	 */
	private const ALLOWED_IMPORTS = [
		'src/Domain'    => [ 'PRWC\\Domain' ],
		'src/Contracts' => [ 'PRWC\\Contracts', 'PRWC\\Domain' ],
		'src/Routing'   => [ 'PRWC\\Routing', 'PRWC\\Contracts', 'PRWC\\Domain' ],
		'src/Support'   => [ 'PRWC\\Support', 'PRWC\\Contracts', 'PRWC\\Domain' ],
		'src/Payments'  => [ 'PRWC\\Payments', 'PRWC\\Contracts', 'PRWC\\Domain', 'PRWC\\Support', 'PRWC\\Vendor' ],
	];

	/**
	 * Directories forbidden from referencing WordPress or WooCommerce.
	 *
	 * @var list<string>
	 */
	private const FRAMEWORK_FREE = [
		'src/Domain',
		'src/Contracts',
		'src/Routing',
		'src/Support',
		'src/Payments',
	];

	/**
	 * Class-name patterns that indicate a WordPress or WooCommerce dependency.
	 *
	 * @var list<string>
	 */
	private const FRAMEWORK_CLASS_PATTERNS = [
		'/\bWP_[A-Za-z_]+\b/',
		'/\bWC_[A-Za-z_]+\b/',
		'/\bAutomattic\\\\+WooCommerce\b/',
		'/(?<![\w\\\\])WooCommerce(?![\w\\\\])/',
	];

	/**
	 * Function-call patterns that indicate a WordPress or WooCommerce dependency.
	 *
	 * The trailing \s*\( matters: it keeps option NAMES such as
	 * 'prwc_schema_version' from being mistaken for function calls.
	 *
	 * @var list<string>
	 */
	private const FRAMEWORK_FUNCTION_PATTERNS = [
		'/(?<![\w$>])w[pc]_[a-z0-9_]+\s*\(/',
		'/(?<![\w$>])(?:add_action|add_filter|do_action|apply_filters|remove_action|remove_filter)\s*\(/',
		'/(?<![\w$>])(?:get_option|add_option|update_option|delete_option|get_transient|set_transient)\s*\(/',
		'/(?<![\w$>])(?:esc_html|esc_attr|esc_url|esc_js|esc_textarea|sanitize_[a-z_]+)\s*\(/',
		'/(?<![\w$>])(?:__|_e|_x|_n|esc_html__|esc_attr__)\s*\(/',
		'/(?<![\w$>])(?:current_user_can|get_bloginfo|is_multisite|switch_to_blog)\s*\(/',
		'/\$wpdb\b/',
	];

	/**
	 * Run every rule.
	 *
	 * @param string $root Plugin root directory.
	 *
	 * @return list<string> Violations, empty when the architecture holds.
	 */
	public function check( string $root ): array {
		$violations = [];

		foreach ( self::ALLOWED_IMPORTS as $directory => $allowed ) {
			foreach ( $this->phpFiles( $root . '/' . $directory ) as $file ) {
				$violations = [
					...$violations,
					...$this->checkImports( $root, $file, $directory, $allowed ),
				];
			}
		}

		foreach ( self::FRAMEWORK_FREE as $directory ) {
			foreach ( $this->phpFiles( $root . '/' . $directory ) as $file ) {
				$violations = [
					...$violations,
					...$this->checkFrameworkFree( $root, $file, $directory ),
				];
			}
		}

		return $violations;
	}

	/**
	 * @param list<string> $allowed Permitted namespace prefixes.
	 *
	 * @return list<string>
	 */
	private function checkImports( string $root, SplFileInfo $file, string $directory, array $allowed ): array {
		$source     = $this->stripComments( (string) file_get_contents( $file->getPathname() ) );
		$violations = [];

		preg_match_all( '/^use\s+(?:function\s+|const\s+)?([^;\s]+)/m', $source, $matches );

		foreach ( $matches[1] as $import ) {
			$import = ltrim( $import, '\\' );

			// Global-namespace and PHP built-in imports are always fine.
			if ( ! str_contains( $import, '\\' ) ) {
				continue;
			}

			if ( ! str_starts_with( $import, 'PRWC\\' ) ) {
				continue;
			}

			$permitted = false;

			foreach ( $allowed as $prefix ) {
				if ( str_starts_with( $import, $prefix . '\\' ) || $import === $prefix ) {
					$permitted = true;
					break;
				}
			}

			if ( ! $permitted ) {
				$violations[] = sprintf(
					'%s imports %s. %s may only import from: %s.',
					$this->relative( $root, $file ),
					$import,
					$directory,
					implode( ', ', $allowed )
				);
			}
		}

		return $violations;
	}

	/**
	 * @return list<string>
	 */
	private function checkFrameworkFree( string $root, SplFileInfo $file, string $directory ): array {
		$source     = $this->stripComments( (string) file_get_contents( $file->getPathname() ) );
		$violations = [];

		foreach ( [ ...self::FRAMEWORK_CLASS_PATTERNS, ...self::FRAMEWORK_FUNCTION_PATTERNS ] as $pattern ) {
			if ( preg_match( $pattern, $source, $matches ) ) {
				$violations[] = sprintf(
					'%s references the WordPress/WooCommerce symbol "%s". %s must stay framework-free.',
					$this->relative( $root, $file ),
					trim( $matches[0], '(' ),
					$directory
				);
			}
		}

		return $violations;
	}

	/**
	 * Remove comments, so documentation discussing WordPress does not trip the
	 * framework-free rule.
	 */
	private function stripComments( string $source ): string {
		$stripped = '';

		foreach ( token_get_all( $source ) as $token ) {
			if ( is_array( $token ) ) {
				if ( T_COMMENT === $token[0] || T_DOC_COMMENT === $token[0] ) {
					continue;
				}

				$stripped .= $token[1];
				continue;
			}

			$stripped .= $token;
		}

		return $stripped;
	}

	/**
	 * @return list<SplFileInfo>
	 */
	private function phpFiles( string $directory ): array {
		if ( ! is_dir( $directory ) ) {
			return [];
		}

		$files = [];

		/** @var iterable<SplFileInfo> $iterator */
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $directory, \FilesystemIterator::SKIP_DOTS )
		);

		foreach ( $iterator as $file ) {
			if ( $file instanceof SplFileInfo && 'php' === $file->getExtension() ) {
				$files[] = $file;
			}
		}

		return $files;
	}

	private function relative( string $root, SplFileInfo $file ): string {
		return str_replace( $root . '/', '', $file->getPathname() );
	}
}
