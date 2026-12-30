/**
 * What is stopping payments from routing, and what to do about it.
 *
 * Extracted from the notice that renders it so it can be tested without a
 * DOM. This is the function that explains to a merchant why their checkout
 * shows no payment method, which makes it the last place in the codebase
 * where a wrong answer should go unnoticed.
 *
 * Each check corresponds to a real refusal in the engine or in
 * Connection::canServe(), phrased as the thing to fix rather than the error
 * it causes.
 */

import type { Connection, Rule } from '@/types';

export interface Problem {
	severity: 'error' | 'warning';
	text: string;
	/**
	 * Set on the problems the setup guide already walks through as a step,
	 * so the Home screen can leave them out rather than say them twice.
	 */
	step?: 'account' | 'keys' | 'route';
}

export function problemsWith(
	connections: Connection[],
	rules: Rule[],
	storeCurrency = '',
	storeCountry = ''
): Problem[] {
	const problems: Problem[] = [];

	if ( connections.length === 0 ) {
		return [
			{
				severity: 'error',
				step: 'account',
				text: 'No accounts yet. Nothing can be paid for until you add one and give it credentials.',
			},
		];
	}

	const usable = connections.filter(
		( connection ) => connection.enabled && connection.has_credentials
	);

	if ( usable.length === 0 ) {
		problems.push( {
			severity: 'error',
			step: 'keys',
			text: 'No account is both enabled and has credentials stored, so every payment will be refused.',
		} );
	}

	// The one that is invisible from this screen otherwise.
	//
	// An account restricted to currencies that do not include the store's own
	// cannot serve any ordinary cart, so every checkout hides the payment
	// method and says only "there are no payment methods available". The
	// facts needed to explain that are all here; they were just never
	// compared. Connection::canServe() refuses on exactly this basis.
	const enabled = connections.filter( ( connection ) => connection.enabled );

	const acceptsStoreCurrency = enabled.filter(
		( connection ) =>
			connection.supported_currencies.length === 0 ||
			connection.supported_currencies.includes( storeCurrency )
	);

	if (
		storeCurrency !== '' &&
		enabled.length > 0 &&
		acceptsStoreCurrency.length === 0
	) {
		const named =
			enabled.length === 1 && enabled[ 0 ]
				? `“${
						enabled[ 0 ].label
				  }” only accepts ${ enabled[ 0 ].supported_currencies.join(
						', '
				  ) }`
				: `None of your accounts accept ${ storeCurrency }`;

		problems.push( {
			severity: 'error',
			text: `${ named }, but your store charges in ${ storeCurrency }. No cart can route, so checkout shows no payment method. Clear the currency restriction on the account, or add ${ storeCurrency } to it.`,
		} );
	}

	// Carts can come from anywhere, so this is a warning: orders from the
	// store's own country are simply the ones most certain to exist.
	const servesStoreCountry = enabled.filter(
		( connection ) =>
			connection.supported_countries.length === 0 ||
			connection.supported_countries.includes( storeCountry )
	);

	if (
		storeCountry !== '' &&
		enabled.length > 0 &&
		servesStoreCountry.length === 0
	) {
		problems.push( {
			severity: 'warning',
			text: `No account serves ${ storeCountry }, the country your store is based in. Orders billed there will not route.`,
		} );
	}

	const missingCredentials = connections.filter(
		( connection ) => connection.enabled && ! connection.has_credentials
	);

	if ( missingCredentials.length > 0 ) {
		problems.push( {
			severity: 'warning',
			text: `${ missingCredentials.length } enabled account(s) have no credentials stored. Rules pointing at them will be skipped.`,
		} );
	}

	const hasDefault = connections.some(
		( connection ) => connection.is_default && connection.enabled
	);
	const activeRules = rules.filter( ( rule ) => rule.enabled );

	if ( ! hasDefault && activeRules.length === 0 ) {
		problems.push( {
			severity: 'error',
			step: 'route',
			text: 'There are no active rules and no default account, so no cart can route. Add a rule, or mark an account as the default.',
		} );
	} else if ( ! hasDefault ) {
		problems.push( {
			severity: 'warning',
			text: 'There is no default account. Any cart your rules do not cover will have no payment method at checkout.',
		} );
	}

	const emptyRules = activeRules.filter(
		( rule ) => rule.conditions.length === 0
	);

	if ( emptyRules.length > 0 ) {
		problems.push( {
			severity: 'warning',
			text: `${ emptyRules.length } active rule(s) have no conditions. A rule with no conditions never matches.`,
		} );
	}

	const orphaned = activeRules.filter(
		( rule ) =>
			! connections.some(
				( connection ) => connection.uuid === rule.connection_uuid
			)
	);

	if ( orphaned.length > 0 ) {
		problems.push( {
			severity: 'warning',
			text: `${ orphaned.length } active rule(s) point at an account that no longer exists and will be skipped.`,
		} );
	}

	return problems;
}
