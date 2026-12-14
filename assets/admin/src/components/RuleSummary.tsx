/**
 * What a rule does, in a sentence.
 *
 * The rule list used to show "2 (all)" in a Conditions column, which told a
 * merchant nothing about whether the rule was the one sending European orders
 * to the wrong account. Reading the rule meant opening it and mentally
 * evaluating its conditions.
 *
 * This renders from the same condition schemas the builder uses, so a
 * condition contributed by an add-on describes itself here too, without this
 * file knowing anything about it.
 */

import type {
	ConditionAssignment,
	ConditionDefinition,
	Connection,
	Rule,
} from '@/types';

interface Props {
	rule: Rule;
	conditions: ConditionDefinition[];
	connections: Connection[];
	/** Value maps keyed by the schema format they label. */
	labels?: Record< string, Record< string, string > >;
	/**
	 * Whether to end with "→ account".
	 *
	 * The rule list shows the destination as a chip of its own, and having
	 * both meant every row named the same account twice in two different
	 * shapes. Callers with nowhere else to put it leave this on.
	 */
	showDestination?: boolean;
}

/**
 * Describe one configured condition.
 *
 * Falls back to listing the stored values when the shape is unfamiliar, which
 * is the honest answer for an add-on's condition this code has never seen:
 * better a rough description than a confident wrong one.
 * @param assignment
 * @param definition
 * @param labels
 */
/**
 * How each scope reads in a sentence.
 *
 * Spelled out rather than shown as "(billing)" after the values, because the
 * question a merchant is answering is "which address does this test?" and
 * the answer belongs at the front of the sentence where the subject is.
 */
const SCOPE_PREFIX: Record< string, string > = {
	billing: 'Billing',
	shipping: 'Shipping',
	either: 'Billing or shipping',
};

export function describeCondition(
	assignment: ConditionAssignment,
	definition: ConditionDefinition | undefined,
	labels: Record< string, Record< string, string > > = {}
): string {
	const label = definition?.label ?? assignment.condition_id;
	const value = assignment.value;

	if ( value === null || typeof value !== 'object' ) {
		return `${ label } is not configured`;
	}

	const fields = value as Record< string, unknown >;

	// Amount comparisons read badly as a generic field list, and they are the
	// condition merchants most often need to check at a glance.
	if (
		typeof fields.operator === 'string' &&
		typeof fields.amount !== 'undefined'
	) {
		const operators: Record< string, string > = {
			gt: 'is over',
			gte: 'is at least',
			lt: 'is under',
			lte: 'is at most',
			between: 'is between',
		};

		const comparison = operators[ fields.operator ] ?? fields.operator;
		const currency =
			typeof fields.currency === 'string' ? ` ${ fields.currency }` : '';

		if ( fields.operator === 'between' ) {
			return `${ label } ${ comparison } ${ String(
				fields.amount
			) } and ${ String( fields.amount_max ?? '?' ) }${ currency }`;
		}

		return `${ label } ${ comparison } ${ String(
			fields.amount
		) }${ currency }`;
	}

	// Values are rendered through whatever label map matches the field's
	// declared format, so a rule reads "Product category is Clothing →
	// Shirts" rather than "Product category is 21". The ids are still what
	// is stored and matched on; this only affects how they are read.
	const listed = Object.entries( fields )
		.filter( ( [ , entry ] ) => Array.isArray( entry ) )
		.flatMap( ( [ name, entry ] ) => {
			const format =
				definition?.schema.fields[ name ]?.items?.format ?? '';
			const map = labels[ format ] ?? {};

			return ( entry as unknown[] ).map( ( item ) => {
				const key = String( item );

				return map[ key ] ?? key;
			} );
		} );

	if ( listed.length > 0 ) {
		// `scope` says WHICH address the condition tests, and it was being
		// dropped: this looked for a field named `mode`, while the country
		// condition stores `scope` -- and compared against 'any' while that
		// condition's neutral value is 'either'. So a rule testing the
		// billing address and one testing the shipping address both read
		// "Country is US", which is the single most important thing a rule
		// about countries has to say.
		const scope = typeof fields.scope === 'string' ? fields.scope : '';

		const scoped = SCOPE_PREFIX[ scope ];
		const subject =
			scoped === undefined
				? label
				: `${ scoped } ${ label.toLowerCase() }`;

		// `mode` is a different idea -- how many of the listed values must
		// match -- and is used by the product category condition.
		const mode =
			typeof fields.mode === 'string' && fields.mode !== 'any'
				? ` (${ fields.mode })`
				: '';

		return `${ subject } is ${ listed.join( ' or ' ) }${ mode }`;
	}

	return `${ label } is configured`;
}

export function RuleSummary( {
	rule,
	conditions,
	connections,
	labels = {},
	showDestination = true,
}: Props ) {
	const account = connections.find(
		( connection ) => connection.uuid === rule.connection_uuid
	);

	if ( rule.conditions.length === 0 ) {
		return (
			<span className="text-sm text-danger-500">
				No conditions — this rule never matches.
			</span>
		);
	}

	const joiner = rule.match_type === 'all' ? ' and ' : ' or ';

	const described = rule.conditions.map( ( assignment ) =>
		describeCondition(
			assignment,
			conditions.find(
				( candidate ) => candidate.id === assignment.condition_id
			),
			labels
		)
	);

	if ( ! showDestination ) {
		return (
			<span className="text-sm text-ink-700">
				When{ ' ' }
				<span className="font-medium text-ink-900">
					{ described.join( joiner ) }
				</span>
			</span>
		);
	}

	return (
		<span className="text-sm text-ink-700">
			When{ ' ' }
			<span className="font-medium text-ink-900">
				{ described.join( joiner ) }
			</span>
			{ ' \u2192 ' }
			{ account ? (
				<span className="font-medium text-ink-900">
					{ account.label || account.uuid }
				</span>
			) : (
				<span className="font-medium text-danger-500">
					missing account
				</span>
			) }
		</span>
	);
}
