/**
 * Why a rule will not do what its author thinks it does.
 *
 * The list used to render a broken rule and a working rule identically. A
 * rule pointing at a deleted account, or one whose only condition was removed,
 * sat in the table looking authoritative while the engine skipped it on every
 * cart. The merchant's first sign of trouble was money settling in the wrong
 * place.
 *
 * Every check below mirrors a real refusal in RoutingEngine or RuleEvaluator,
 * and nothing is reported that those two would not actually do. That
 * restraint matters more than coverage here: a warning that turns out to be
 * wrong teaches people to ignore the ones that are right.
 */

import type {
	AccountIdentityRecord,
	ConditionDefinition,
	Connection,
	Rule,
} from '@/types';

export type IssueLevel = 'error' | 'warning';

export interface RuleIssue {
	level: IssueLevel;
	text: string;
}

/**
 * Pull the values a rule pins a schema format to.
 *
 * Driven by the schema's declared `items.format` rather than by condition id,
 * so a condition contributed by an add-on that describes its field as holding
 * currency codes is understood here without this file knowing it exists.
 *
 * @param rule       The rule to read.
 * @param conditions Known condition definitions.
 * @param format     The `items.format` to look for.
 * @return Union of every value pinned to that format, or null when the rule
 *         does not constrain it at all.
 */
function pinnedTo(
	rule: Rule,
	conditions: ConditionDefinition[],
	format: string
): { values: Set< string >; scopes: Set< string > } | null {
	const values = new Set< string >();
	const scopes = new Set< string >();
	let found = false;

	for ( const assignment of rule.conditions ) {
		const definition = conditions.find(
			( candidate ) => candidate.id === assignment.condition_id
		);

		if ( ! definition || typeof assignment.value !== 'object' ) {
			continue;
		}

		const stored = assignment.value as Record< string, unknown >;

		for ( const [ name, field ] of Object.entries(
			definition.schema.fields
		) ) {
			if ( field.items?.format !== format ) {
				continue;
			}

			const entry = stored[ name ];

			if ( ! Array.isArray( entry ) || entry.length === 0 ) {
				continue;
			}

			found = true;
			entry.forEach( ( value ) => values.add( String( value ) ) );

			scopes.add(
				typeof stored.scope === 'string' ? stored.scope : 'any'
			);
		}
	}

	return found ? { values, scopes } : null;
}

function disjoint( left: Set< string >, right: string[] ): boolean {
	return ! right.some( ( value ) => left.has( value ) );
}

/**
 * Everything wrong with one rule, worst first.
 *
 * @param rule        The rule to inspect.
 * @param connections Every configured account.
 * @param conditions  Known condition definitions.
 */
export function diagnoseRule(
	rule: Rule,
	connections: Connection[],
	conditions: ConditionDefinition[]
): RuleIssue[] {
	const issues: RuleIssue[] = [];

	// RuleEvaluator returns notMatched('rule has no conditions') rather than
	// treating an empty rule as a catch-all, so this rule is simply inert.
	if ( rule.conditions.length === 0 ) {
		issues.push( {
			level: 'error',
			text: 'No conditions, so this rule never matches. Add one, or delete the rule.',
		} );
	}

	const account = connections.find(
		( connection ) => connection.uuid === rule.connection_uuid
	);

	if ( ! account ) {
		issues.push( {
			level: 'error',
			text: 'Its account no longer exists. Carts matching this rule fall through to the default account.',
		} );

		return issues;
	}

	// canServe() refuses outright when the account is disabled, so a matching
	// cart is passed over and routing continues below this rule.
	if ( ! account.enabled ) {
		issues.push( {
			level: 'error',
			text: `“${ account.label }” is disabled, so this rule is skipped and the cart falls through.`,
		} );
	}

	// canServe() does not check credentials -- this one gets as far as the
	// charge before failing, which is why it is worth saying here.
	if ( ! account.has_credentials ) {
		issues.push( {
			level: 'warning',
			text: `“${ account.label }” has no credentials stored. Payments routed here will fail at checkout.`,
		} );
	}

	const currency = pinnedTo( rule, conditions, 'currency-code' );

	if (
		currency &&
		account.supported_currencies.length > 0 &&
		disjoint( currency.values, account.supported_currencies )
	) {
		issues.push( {
			level: 'error',
			text: `This rule only matches ${ [ ...currency.values ].join(
				', '
			) }, which “${
				account.label
			}” does not accept. It can never route.`,
		} );
	}

	const country = pinnedTo( rule, conditions, 'country-code' );

	// Only provable for the billing scope. canServe() tests billing first and
	// falls back to shipping, so a rule matching on shipping country can still
	// pair with a cart whose billing country the account does accept.
	if (
		country &&
		country.scopes.size === 1 &&
		country.scopes.has( 'billing' ) &&
		account.supported_countries.length > 0 &&
		disjoint( country.values, account.supported_countries )
	) {
		issues.push( {
			level: 'error',
			text: `This rule only matches billing in ${ [
				...country.values,
			].join( ', ' ) }, which “${
				account.label
			}” does not serve. It can never route.`,
		} );
	}

	return issues;
}

export function worstLevel( issues: RuleIssue[] ): IssueLevel | null {
	if ( issues.some( ( issue ) => issue.level === 'error' ) ) {
		return 'error';
	}

	return issues.length > 0 ? 'warning' : null;
}

/**
 * Why an account cannot take a payment from this store.
 *
 * The counterpart to diagnoseRule, and the one that was missing when a store
 * charging INR had its only account restricted to USD: every checkout showed
 * "there are no payment methods available" while the Accounts tab showed a
 * healthy-looking row. Connection::canServe() refuses on exactly these
 * grounds, so this says so where the setting is made.
 *
 * @param connection    The account to inspect.
 * @param storeCurrency The store's own currency, or '' when unknown.
 * @param storeCountry  The store's base country, or '' when unknown.
 */
export function diagnoseConnection(
	connection: Connection,
	storeCurrency: string,
	storeCountry: string
): RuleIssue[] {
	const issues: RuleIssue[] = [];

	if ( ! connection.has_credentials ) {
		issues.push( {
			level: connection.enabled ? 'error' : 'warning',
			text: 'No credentials stored, so payments routed here will fail.',
		} );
	}

	// An empty list means unrestricted, which is the safe default and must
	// never be reported as a problem.
	if (
		storeCurrency !== '' &&
		connection.supported_currencies.length > 0 &&
		! connection.supported_currencies.includes( storeCurrency )
	) {
		issues.push( {
			level: 'error',
			text: `Restricted to ${ connection.supported_currencies.join(
				', '
			) }, so it cannot take ${ storeCurrency } — your store's own currency. It will never be used.`,
		} );
	}

	if (
		storeCountry !== '' &&
		connection.supported_countries.length > 0 &&
		! connection.supported_countries.includes( storeCountry )
	) {
		issues.push( {
			level: 'warning',
			text: `Restricted to ${ connection.supported_countries.join(
				', '
			) }, so orders billed in ${ storeCountry } will not use it.`,
		} );
	}

	return issues;
}

/**
 * What the provider's own answer says is wrong with an account's keys.
 *
 * Kept apart from diagnoseConnection because it needs every account, not
 * one: a provider account used by two router accounts is only visible from
 * above. Both findings are warnings -- each can be deliberate -- but both are
 * also how a merchant finds out a key was pasted into the wrong place.
 *
 * @param connection The account to inspect.
 * @param all        Every account, the inspected one included.
 */
export function diagnoseIdentity(
	connection: Connection,
	all: Connection[]
): RuleIssue[] {
	const issues: RuleIssue[] = [];
	const identities = connection.account_identities ?? {};
	const test = identities.test;
	const live = identities.live;

	// One provider account has one id in both modes, so two different ids
	// mean the test and live keys came from two different accounts.
	if (
		test?.status === 'found' &&
		live?.status === 'found' &&
		test.account_id !== live.account_id
	) {
		issues.push( {
			level: 'warning',
			text: `The test keys open ${ describeAccount(
				test
			) } but the live keys open ${ describeAccount(
				live
			) }. They usually come from the same account.`,
		} );
	}

	const active = activeIdentity( connection );

	if ( active !== null ) {
		const others = all.filter(
			( other ) =>
				other.uuid !== connection.uuid &&
				activeIdentity( other )?.account_id === active.account_id
		);

		if ( others.length > 0 ) {
			issues.push( {
				level: 'warning',
				text: `${ describeAccount( active ) } is also used by ${ others
					.map( ( other ) => `“${ other.label || 'untitled' }”` )
					.join(
						', '
					) }. Payments routed to either settle in the same place.`,
			} );
		}
	}

	return issues;
}

/**
 * The provider account behind the keys taking payments now, when known.
 *
 * @param connection The account to read.
 */
export function activeIdentity(
	connection: Connection
): Extract< AccountIdentityRecord, { status: 'found' } > | null {
	const record = connection.account_identities?.[ connection.mode ];

	return record?.status === 'found' ? record : null;
}

/**
 * A provider account, named the way the merchant knows it.
 *
 * @param identity The account the provider described.
 */
export function describeAccount(
	identity: Extract< AccountIdentityRecord, { status: 'found' } >
): string {
	return identity.display_name !== ''
		? `${ identity.display_name } (${ identity.account_id })`
		: identity.account_id;
}
