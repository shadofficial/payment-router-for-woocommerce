<?php
declare( strict_types=1 );

namespace PRWC\Admin;

use PRWC\Contracts\Hooks;

/**
 * The extensions offered on the home screen.
 *
 * @internal
 *
 * Data, not markup. The home screen renders whatever this returns, so a new
 * extension is a filter callback rather than a React change -- which matters
 * because the people who will add one are not necessarily the people who
 * build this bundle.
 *
 * Every entry is validated before it is sent. A third party hooking
 * Hooks::FILTER_EXTENSIONS can return anything at all, and a malformed entry
 * must drop out rather than reach the browser as a half-rendered card or an
 * unescaped URL.
 */
final class PromotedExtensions {

	/**
	 * @return list<array{id: string, title: string, description: string, url: string, badge: string, active: bool, kind: string}>
	 */
	public function all(): array {
		/**
		 * Filters the extensions promoted on the home screen.
		 *
		 * @since 0.1.0
		 *
		 * @param array<int, mixed> $extensions Promoted extensions.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the name is a Hooks:: constant, which the sniff cannot resolve; PRWC\Tests\Unit\Contracts\HooksTest asserts every one of them is prefixed.
		$filtered = apply_filters( Hooks::FILTER_EXTENSIONS, $this->defaults() );

		if ( ! is_array( $filtered ) ) {
			return [];
		}

		$clean = [];

		foreach ( $filtered as $entry ) {
			$valid = $this->validate( $entry );

			if ( null !== $valid ) {
				$clean[] = $valid;
			}
		}

		return $clean;
	}

	/**
	 * Shipped suggestions: none.
	 *
	 * This returned three placeholder add-ons during development. They are
	 * gone because none of them exists yet, and a payment screen advertising
	 * products a merchant cannot buy is both a poor first impression and the
	 * kind of thing a plugin review asks about.
	 *
	 * The method stays, and so does Hooks::FILTER_EXTENSIONS around it: an
	 * add-on adds itself through the filter, so shipping an empty list here
	 * costs nothing later. Until one does, the home screen simply renders no
	 * sidebar.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function defaults(): array {
		return [];
	}

	/**
	 * @param mixed $entry One filtered extension.
	 *
	 * @return array{id: string, title: string, description: string, url: string, badge: string, active: bool, kind: string}|null
	 */
	private function validate( mixed $entry ): ?array {
		if ( ! is_array( $entry ) ) {
			return null;
		}

		$id    = $this->text( $entry['id'] ?? null );
		$title = $this->text( $entry['title'] ?? null );
		$url   = $this->text( $entry['url'] ?? null );

		// Without these three there is nothing to render and nowhere to send
		// anyone, so the entry is dropped rather than shown half-formed.
		if ( '' === $id || '' === $title || '' === $url ) {
			return null;
		}

		// esc_url_raw() returns '' for a scheme it does not allow, which is
		// what stops a filter smuggling javascript: into a link the merchant
		// is invited to click.
		$safeUrl = esc_url_raw( $url, [ 'http', 'https' ] );

		if ( '' === $safeUrl ) {
			return null;
		}

		return [
			'id'          => $id,
			'title'       => $title,
			'description' => $this->text( $entry['description'] ?? null ),
			'url'         => $safeUrl,
			'badge'       => $this->text( $entry['badge'] ?? null ),
			'active'      => true === ( $entry['active'] ?? false ),
			// Defaults to 'feature', so an add-on that does not say what it
			// is never ends up offered as a payment provider.
			'kind'        => 'provider' === ( $entry['kind'] ?? null ) ? 'provider' : 'feature',
		];
	}

	/**
	 * @param mixed $value Candidate string.
	 */
	private function text( mixed $value ): string {
		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}
}
