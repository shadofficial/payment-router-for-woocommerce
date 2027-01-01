/**
 * The "If" half of a rule: which conditions an order must meet.
 *
 * Shared by every kind of rule -- an account rule and a payment method rule
 * ask the same question about an order and only answer it differently -- so
 * the two editors cannot drift apart.
 */

import type {
	ConditionAssignment,
	ConditionDefinition,
	ConditionSchema,
	MatchType,
} from '@/types';
import { ConditionFields } from './ConditionFields';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { Picker } from '@/components/ui/picker';
import { Icon, plus, trash } from '@wordpress/icons';

/**
 * Whether a field is meant to show for the value as it stands.
 *
 * Mirrors ConditionFields: a field with `appliesTo` (the upper amount, only
 * for "between") is part of the condition only when its trigger is set.
 *
 * @param appliesTo The field's trigger, if any.
 * @param value     The condition's current value.
 */
function applies(
	appliesTo: Record< string, string > | undefined,
	value: Record< string, unknown >
): boolean {
	return (
		appliesTo === undefined ||
		Object.entries( appliesTo ).every(
			( [ key, expected ] ) => value[ key ] === expected
		)
	);
}

function isBlank( value: unknown ): boolean {
	if ( value === undefined || value === null ) {
		return true;
	}

	if ( typeof value === 'string' ) {
		return value.trim() === '';
	}

	return Array.isArray( value ) && value.length === 0;
}

/**
 * Whether a condition has everything it needs to be able to match.
 *
 * Checks the schema's required fields rather than "is anything set", which
 * passed a condition holding only an empty list -- one the engine can never
 * match. Without a schema (a condition no plugin provides any more) it falls
 * back to whether anything at all is stored.
 *
 * @param assignment The condition as configured.
 * @param definition Its definition, when a plugin still provides it.
 */
export function conditionFilled(
	assignment: ConditionAssignment,
	definition: ConditionDefinition | undefined
): boolean {
	const value =
		assignment.value !== null && typeof assignment.value === 'object'
			? ( assignment.value as Record< string, unknown > )
			: {};

	if ( definition === undefined ) {
		return Object.values( value ).some( ( field ) => ! isBlank( field ) );
	}

	const fields = Object.entries( definition.schema.fields ).filter(
		( [ , field ] ) => applies( field.appliesTo, value )
	);
	const required = fields.filter( ( [ , field ] ) => field.required );

	if ( required.length === 0 ) {
		return fields.some( ( [ key ] ) => ! isBlank( value[ key ] ) );
	}

	return required.every( ( [ key ] ) => ! isBlank( value[ key ] ) );
}

/**
 * A new condition's starting value: the defaults its form already shows.
 *
 * A choice list displays its default and a currency field displays the
 * store's currency, but neither was stored until touched -- so an order
 * total rule could look complete with no currency saved, and never match.
 *
 * @param schema        The condition's value schema.
 * @param storeCurrency The store's own currency.
 */
export function seedValue(
	schema: ConditionSchema,
	storeCurrency: string
): Record< string, unknown > {
	const seeded: Record< string, unknown > = {};

	for ( const [ key, field ] of Object.entries( schema.fields ) ) {
		if ( field.type === 'string' && field.enum && field.default ) {
			seeded[ key ] = field.default;
		} else if ( field.format === 'currency-code' && storeCurrency ) {
			seeded[ key ] = storeCurrency;
		}
	}

	return seeded;
}

export function StepHeading( {
	tag,
	title,
	hint,
}: {
	tag: string;
	title: string;
	hint?: string;
} ) {
	return (
		<div>
			<div className="flex items-center gap-2.5">
				<span className="rounded-md bg-accent-500 px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide text-white">
					{ tag }
				</span>
				<h3 className="m-0 text-base font-semibold text-ink-900">
					{ title }
				</h3>
			</div>
			{ hint ? (
				<p className="m-0 mt-1.5 text-[13px] text-ink-500">{ hint }</p>
			) : null }
		</div>
	);
}

/** The dashed drop between IF and THEN, as on the rules list. */
export function StepDivider() {
	return (
		<div aria-hidden="true" className="my-2 ml-6 flex flex-col items-start">
			<span className="h-8 border-l-2 border-dashed border-surface-300" />
			<span className="-ml-[4px] h-0 w-0 border-x-[5px] border-t-[6px] border-x-transparent border-t-surface-300" />
		</div>
	);
}

/**
 * "All" or "any", as two buttons rather than a dropdown sentence.
 *
 * Only shown once there are two conditions: with one, the choice changes
 * nothing, and asking it anyway made the form look harder than it is.
 *
 * @param root0
 * @param root0.value
 * @param root0.onChange
 */
function MatchTypeSwitch( {
	value,
	onChange,
}: {
	value: MatchType;
	onChange: ( next: MatchType ) => void;
} ) {
	const options: Array< { value: MatchType; label: string } > = [
		{ value: 'all', label: 'All of these' },
		{ value: 'any', label: 'Any of these' },
	];

	return (
		<div className="mt-3 flex flex-wrap items-center gap-2 text-[13px] text-ink-500">
			Match when
			<span
				role="radiogroup"
				aria-label="Match when"
				className="inline-flex rounded-lg bg-surface-100 p-0.5"
			>
				{ options.map( ( option ) => (
					<button
						key={ option.value }
						type="button"
						role="radio"
						aria-checked={ value === option.value }
						onClick={ () => onChange( option.value ) }
						className={ `cursor-pointer rounded-md border-0 px-3 py-1 text-[13px] font-medium transition-colors ${
							value === option.value
								? 'bg-surface-0 text-ink-900 shadow-[0_1px_2px_rgba(16,24,40,0.08)]'
								: 'bg-transparent text-ink-500 hover:text-ink-900'
						}` }
					>
						{ option.label }
					</button>
				) ) }
			</span>
			are true
		</div>
	);
}

function Joiner( { type }: { type: MatchType } ) {
	return (
		<div aria-hidden="true" className="flex items-center gap-2 py-1.5 pl-5">
			<span className="h-4 border-l-2 border-dashed border-surface-300" />
			<span className="rounded-full bg-surface-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-ink-500">
				{ type === 'all' ? 'and' : 'or' }
			</span>
		</div>
	);
}

/**
 * One-click starting points, in place of a blank "Add condition".
 *
 * @param root0
 * @param root0.conditions
 * @param root0.onPick
 */
function QuickStart( {
	conditions,
	onPick,
}: {
	conditions: ConditionDefinition[];
	onPick: ( id: string ) => void;
} ) {
	if ( conditions.length === 0 ) {
		return (
			<Notice status="warning" className="mt-4">
				No conditions are available, so a rule cannot be built yet.
			</Notice>
		);
	}

	return (
		<div className="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
			{ conditions.map( ( condition ) => (
				<button
					key={ condition.id }
					type="button"
					onClick={ () => onPick( condition.id ) }
					className="flex cursor-pointer items-center gap-2 rounded-xl border border-surface-200 bg-surface-0 px-4 py-3 text-left text-sm font-medium text-ink-900 transition-colors hover:border-accent-300 hover:bg-accent-50"
				>
					<span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-accent-50 text-accent-600">
						<Icon icon={ plus as never } size={ 16 } />
					</span>
					{ condition.label }
				</button>
			) ) }
		</div>
	);
}

interface ConditionCardProps {
	index: number;
	assignment: ConditionAssignment;
	definition: ConditionDefinition | undefined;
	conditions: ConditionDefinition[];
	storeCurrency: string;
	countries: Record< string, string >;
	currencies: Record< string, string >;
	categories: Record< string, string >;
	onChangeType: ( id: string ) => void;
	onChangeValue: ( value: Record< string, unknown > ) => void;
	onRemove: () => void;
}

function ConditionCard( {
	index,
	assignment,
	definition,
	conditions,
	storeCurrency,
	countries,
	currencies,
	categories,
	onChangeType,
	onChangeValue,
	onRemove,
}: ConditionCardProps ) {
	const filled = conditionFilled( assignment, definition );

	return (
		<div
			className={ `rounded-xl border bg-surface-0 p-4 ${
				filled ? 'border-surface-200' : 'border-accent-200'
			}` }
		>
			<div className="flex items-end gap-2">
				<div className="min-w-0 flex-1 sm:max-w-xs">
					<Picker
						id={ `prwc-condition-${ index }` }
						label="Look at"
						value={ assignment.condition_id }
						options={ [
							...conditions.map( ( candidate ) => ( {
								label: candidate.label,
								value: candidate.id,
							} ) ),
							...( definition
								? []
								: [
										{
											label: `${ assignment.condition_id } (unavailable)`,
											value: assignment.condition_id,
										},
								  ] ),
						] }
						onChange={ onChangeType }
					/>
				</div>
				<Button
					variant="ghost"
					icon={ trash }
					label="Remove condition"
					className="ml-auto"
					onClick={ onRemove }
				/>
			</div>

			<div className="mt-3">
				{ definition ? (
					<ConditionFields
						categories={ categories }
						countries={ countries }
						currencies={ currencies }
						schema={ definition.schema }
						storeCurrency={ storeCurrency }
						value={
							( assignment.value ?? {} ) as Record<
								string,
								unknown
							>
						}
						onChange={ onChangeValue }
					/>
				) : (
					<Notice status="warning">
						No plugin currently provides this condition, so it
						cannot be edited here. It is kept as saved, and the rule
						will not match while it stays unavailable.
					</Notice>
				) }
			</div>
		</div>
	);
}

interface ConditionListProps {
	matchType: MatchType;
	value: ConditionAssignment[];
	conditions: ConditionDefinition[];
	storeCurrency: string;
	countries: Record< string, string >;
	currencies: Record< string, string >;
	categories: Record< string, string >;
	onChange: ( next: {
		match_type?: MatchType;
		conditions?: ConditionAssignment[];
	} ) => void;
}

/**
 * The conditions themselves: a quick start while there are none, then one
 * card each, joined by "and" or "or", and a way to add another.
 *
 * @param root0
 * @param root0.matchType
 * @param root0.value
 * @param root0.conditions
 * @param root0.storeCurrency
 * @param root0.countries
 * @param root0.currencies
 * @param root0.categories
 * @param root0.onChange
 */
export function ConditionList( {
	matchType,
	value,
	conditions,
	storeCurrency,
	countries,
	currencies,
	categories,
	onChange,
}: ConditionListProps ) {
	const definitionOf = ( id: string ) =>
		conditions.find( ( candidate ) => candidate.id === id );

	const update = ( index: number, next: Partial< ConditionAssignment > ) =>
		onChange( {
			conditions: value.map( ( condition, position ) =>
				position === index ? { ...condition, ...next } : condition
			),
		} );

	const add = ( id?: string ) => {
		const definition = id ? definitionOf( id ) : conditions[ 0 ];

		if ( ! definition ) {
			return;
		}

		onChange( {
			conditions: [
				...value,
				{
					condition_id: definition.id,
					value: seedValue( definition.schema, storeCurrency ),
				},
			],
		} );
	};

	return (
		<>
			{ value.length > 1 ? (
				<MatchTypeSwitch
					value={ matchType }
					onChange={ ( next ) => onChange( { match_type: next } ) }
				/>
			) : null }

			{ value.length === 0 ? (
				<QuickStart conditions={ conditions } onPick={ add } />
			) : (
				<ol className="m-0 mt-4 list-none p-0">
					{ value.map( ( assignment, index ) => (
						<li key={ `${ assignment.condition_id }-${ index }` }>
							{ index > 0 ? <Joiner type={ matchType } /> : null }
							<ConditionCard
								index={ index }
								assignment={ assignment }
								definition={ definitionOf(
									assignment.condition_id
								) }
								conditions={ conditions }
								storeCurrency={ storeCurrency }
								countries={ countries }
								currencies={ currencies }
								categories={ categories }
								onChangeType={ ( id ) => {
									const definition = definitionOf( id );

									update( index, {
										condition_id: id,
										// The new type has its own value
										// shape; carrying the old one over
										// would store something it cannot
										// read.
										value: definition
											? seedValue(
													definition.schema,
													storeCurrency
											  )
											: {},
									} );
								} }
								onChangeValue={ ( next ) =>
									update( index, { value: next } )
								}
								onRemove={ () =>
									onChange( {
										conditions: value.filter(
											( _condition, position ) =>
												position !== index
										),
									} )
								}
							/>
						</li>
					) ) }
				</ol>
			) }

			{ value.length > 0 ? (
				<button
					type="button"
					disabled={ conditions.length === 0 }
					onClick={ () => add() }
					className="mt-3 flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-dashed border-surface-300 bg-transparent px-4 py-3 text-[13px] font-medium text-ink-500 transition-colors hover:border-accent-300 hover:bg-accent-50 hover:text-accent-700"
				>
					<Icon icon={ plus as never } size={ 18 } />
					Add another condition
				</button>
			) : null }
		</>
	);
}
