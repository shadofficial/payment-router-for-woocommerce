/**
 * Build or change one rule.
 *
 * Two things the previous editor did not do, and both were the difference
 * between guessing and knowing:
 *
 *   1. It says in a sentence what the rule will do, updated as you type.
 *   2. It will run the rule against a cart you describe, using the real
 *      engine, before you save it. Previously the only way to find out
 *      whether a rule worked was to save it and reach a checkout.
 *
 * The test panel deliberately simulates the SAVED rules, and says so: the
 * engine only knows what is stored. Testing an unsaved draft would require
 * the server to evaluate a rule it has not been given, and a preview that
 * disagreed with live behaviour would be worse than none.
 */

import { useState } from 'react';
import type {
	ConditionSchema,
	ConditionAssignment,
	ConditionDefinition,
	Connection,
	MatchType,
	Rule,
	SimulationResult,
} from '@/types';
import { ConditionFields } from '../components/ConditionFields';
import { describeCondition } from '../components/RuleSummary';
import { credentials as credentialsIcon } from '../components/icons';
import { activeIdentity } from '@/lib/diagnostics';
import { SimulatorForm } from '../components/SimulatorForm';
import { DecisionView } from '../components/DecisionView';
import { Button } from '@/components/ui/button';
import { Card, CardBody } from '@/components/ui/card';
import { Notice } from '@/components/ui/notice';
import { Input, Toggle } from '@/components/ui/field';
import { Picker } from '@/components/ui/picker';
import {
	Icon,
	arrowLeft,
	check,
	payment,
	plus,
	tool,
	trash,
} from '@wordpress/icons';

interface Props {
	rule: Rule;
	connections: Connection[];
	conditions: ConditionDefinition[];
	storeCurrency: string;
	countries: Record< string, string >;
	currencies: Record< string, string >;
	categories: Record< string, string >;
	isNew: boolean;
	onSave: ( rule: Rule ) => Promise< unknown >;
	onCancel: () => void;
	onSimulate: (
		payload: Record< string, unknown >
	) => Promise< SimulationResult >;
}

/**
 * One account, as a row in the "Route to" list.
 *
 * Why an account cannot be used goes on its own line rather than being
 * appended to the name. It used to read "Stripe EU — no credentials", which
 * looks like part of what the merchant called the account.
 *
 * @param connection The account to describe.
 */
function accountOption( connection: Connection ): {
	label: string;
	value: string;
	description?: string;
} {
	let description;

	if ( ! connection.enabled ) {
		description = 'Disabled';
	} else if ( ! connection.has_credentials ) {
		description = 'No credentials stored';
	}

	return {
		label: connection.label || connection.uuid,
		value: connection.uuid,
		description,
	};
}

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

export function validate(
	rule: Rule,
	definitions: ConditionDefinition[] = []
): string[] {
	const problems: string[] = [];

	if ( rule.conditions.length === 0 ) {
		problems.push( 'Add a condition' );
	}

	const unfilled = rule.conditions.filter(
		( assignment ) =>
			! conditionFilled(
				assignment,
				definitions.find(
					( definition ) => definition.id === assignment.condition_id
				)
			)
	).length;

	if ( unfilled > 0 ) {
		problems.push(
			unfilled === 1
				? 'Finish the condition'
				: `Finish ${ unfilled } conditions`
		);
	}

	if ( rule.connection_uuid === '' ) {
		problems.push( 'Choose an account' );
	}

	return problems;
}

export function RuleEditPage( {
	rule,
	connections,
	conditions,
	storeCurrency,
	countries,
	currencies,
	categories,
	isNew,
	onSave,
	onCancel,
	onSimulate,
}: Props ) {
	const [ draft, setDraft ] = useState< Rule >( () => ( {
		...rule,
		// A template seeds a condition with an empty value; give it the
		// defaults its form shows, as adding one by hand does.
		conditions: rule.conditions.map( ( assignment ) => {
			const definition = conditions.find(
				( candidate ) => candidate.id === assignment.condition_id
			);
			const empty =
				assignment.value === null ||
				typeof assignment.value !== 'object' ||
				Object.keys( assignment.value as object ).length === 0;

			return definition && empty
				? {
						...assignment,
						value: seedValue( definition.schema, storeCurrency ),
				  }
				: assignment;
		} ),
	} ) );
	const [ saving, setSaving ] = useState( false );
	const [ showTest, setShowTest ] = useState( false );
	const [ result, setResult ] = useState< SimulationResult | null >( null );

	const problems = validate( draft, conditions );
	const definitionOf = ( id: string ) =>
		conditions.find( ( candidate ) => candidate.id === id );

	const update = < K extends keyof Rule >( key: K, value: Rule[ K ] ) => {
		setDraft( ( current ) => ( { ...current, [ key ]: value } ) );
	};

	const updateCondition = (
		index: number,
		next: Partial< ConditionAssignment >
	) => {
		setDraft( ( current ) => ( {
			...current,
			conditions: current.conditions.map( ( condition, position ) =>
				position === index ? { ...condition, ...next } : condition
			),
		} ) );
	};

	const addCondition = ( id?: string ) => {
		const definition = id ? definitionOf( id ) : conditions[ 0 ];

		if ( ! definition ) {
			return;
		}

		setDraft( ( current ) => ( {
			...current,
			conditions: [
				...current.conditions,
				{
					condition_id: definition.id,
					value: seedValue( definition.schema, storeCurrency ),
				},
			],
		} ) );
	};

	const removeCondition = ( index: number ) => {
		setDraft( ( current ) => ( {
			...current,
			conditions: current.conditions.filter(
				( _condition, position ) => position !== index
			),
		} ) );
	};

	const labels = { 'product-category-id': categories };
	const account = connections.find(
		( connection ) => connection.uuid === draft.connection_uuid
	);

	return (
		<div>
			<button
				type="button"
				onClick={ onCancel }
				className="inline-flex cursor-pointer items-center gap-1 border-0 bg-transparent p-0 text-[13px] font-medium text-ink-500 hover:text-accent-700"
			>
				<Icon icon={ arrowLeft as never } size={ 16 } />
				All rules
			</button>

			<h2 className="m-0 mt-2 text-xl font-semibold text-ink-900">
				{ isNew ? 'New rule' : rule.label || 'Edit rule' }
			</h2>
			<p className="m-0 mt-1 max-w-2xl text-sm leading-relaxed text-ink-500">
				Orders that match go to the account you choose. Rules are
				checked from the top down, and the first match wins.
			</p>

			<form
				className="mt-5 grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]"
				onSubmit={ async ( event ) => {
					event.preventDefault();

					if ( problems.length > 0 ) {
						return;
					}

					setSaving( true );

					try {
						await onSave( draft );
					} finally {
						setSaving( false );
					}
				} }
			>
				<div className="min-w-0">
					<Card size="large">
						<CardBody>
							{ /* IF: the conditions. First, because a rule is
							     read "if this, then that", and the form used
							     to ask for "that" before "this". */ }
							<StepHeading
								tag="If"
								title="An order matches"
								hint={
									draft.conditions.length > 1
										? undefined
										: 'Choose what to look at in the order.'
								}
							/>

							{ draft.conditions.length > 1 ? (
								<MatchTypeSwitch
									value={ draft.match_type }
									onChange={ ( next ) =>
										update( 'match_type', next )
									}
								/>
							) : null }

							{ draft.conditions.length === 0 ? (
								<QuickStart
									conditions={ conditions }
									onPick={ addCondition }
								/>
							) : (
								<ol className="m-0 mt-4 list-none p-0">
									{ draft.conditions.map(
										( assignment, index ) => (
											<li
												key={ `${ assignment.condition_id }-${ index }` }
											>
												{ index > 0 ? (
													<Joiner
														type={
															draft.match_type
														}
													/>
												) : null }
												<ConditionCard
													index={ index }
													assignment={ assignment }
													definition={ definitionOf(
														assignment.condition_id
													) }
													conditions={ conditions }
													storeCurrency={
														storeCurrency
													}
													countries={ countries }
													currencies={ currencies }
													categories={ categories }
													onChangeType={ ( id ) => {
														const definition =
															definitionOf( id );

														updateCondition(
															index,
															{
																condition_id:
																	id,
																// The new type has its
																// own value shape;
																// carrying the old one
																// over would store
																// something it cannot
																// read.
																value: definition
																	? seedValue(
																			definition.schema,
																			storeCurrency
																	  )
																	: {},
															}
														);
													} }
													onChangeValue={ ( value ) =>
														updateCondition(
															index,
															{ value }
														)
													}
													onRemove={ () =>
														removeCondition( index )
													}
												/>
											</li>
										)
									) }
								</ol>
							) }

							{ draft.conditions.length > 0 ? (
								<button
									type="button"
									disabled={ conditions.length === 0 }
									onClick={ () => addCondition() }
									className="mt-3 flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-dashed border-surface-300 bg-transparent px-4 py-3 text-[13px] font-medium text-ink-500 transition-colors hover:border-accent-300 hover:bg-accent-50 hover:text-accent-700"
								>
									<Icon icon={ plus as never } size={ 18 } />
									Add another condition
								</button>
							) : null }

							<StepDivider />

							{ /* THEN: where the payment goes. */ }
							<StepHeading
								tag="Then"
								title="Send the payment to"
							/>
							<AccountChoice
								connections={ connections }
								value={ draft.connection_uuid }
								onChange={ ( next ) =>
									update( 'connection_uuid', next )
								}
							/>

							<div className="mt-7 grid grid-cols-1 gap-4 border-t border-surface-200 pt-6 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start">
								<Input
									label="Rule name (optional)"
									placeholder="e.g. High-value EU orders"
									help="Only for you. Without one, the rule is shown by its conditions."
									value={ draft.label }
									onChange={ ( next ) =>
										update( 'label', next )
									}
								/>
								<div className="sm:pt-7">
									<Toggle
										label="Active"
										checked={ draft.enabled }
										onChange={ ( next ) =>
											update( 'enabled', next )
										}
									/>
								</div>
							</div>
						</CardBody>
					</Card>
				</div>

				{ /* The preview sits beside the form, and stays in view while
				     scrolling: it says in plain words what the rule will do,
				     and lists what is still missing instead of a warning box
				     that shouted before anything had been typed. */ }
				<aside className="lg:sticky lg:top-12">
					<Card>
						<CardBody>
							<p className="m-0 text-[11px] font-semibold uppercase tracking-wide text-ink-500">
								Preview
							</p>
							<Preview
								rule={ draft }
								account={ account }
								conditions={ conditions }
								labels={ labels }
							/>

							<ul className="m-0 mt-4 list-none space-y-1.5 border-t border-surface-200 p-0 pt-4">
								<CheckItem
									done={ draft.conditions.length > 0 }
									text="Add a condition"
								/>
								{ draft.conditions.length > 0 ? (
									<CheckItem
										done={
											! problems.some( ( problem ) =>
												problem.startsWith( 'Finish' )
											)
										}
										text="Fill in every condition"
									/>
								) : null }
								<CheckItem
									done={ draft.connection_uuid !== '' }
									text="Choose an account"
								/>
							</ul>

							<div className="mt-5 flex flex-wrap items-center gap-2">
								<Button
									type="submit"
									variant="primary"
									busy={ saving }
									disabled={ saving || problems.length > 0 }
									className="flex-1"
								>
									{ saveLabel( saving, isNew ) }
								</Button>
								<Button
									variant="secondary"
									disabled={ saving }
									onClick={ onCancel }
								>
									Cancel
								</Button>
							</div>

							{ ! isNew ? (
								<Button
									variant="ghost"
									icon={ tool }
									className="mt-2 w-full"
									onClick={ () =>
										setShowTest( ( on ) => ! on )
									}
								>
									{ showTest
										? 'Hide test'
										: 'Test against a cart' }
								</Button>
							) : null }
						</CardBody>
					</Card>
				</aside>
			</form>

			{ showTest ? (
				<Card size="large" className="mt-5">
					<CardBody>
						<h3 className="text-sm font-semibold text-ink-900">
							Test against a cart
						</h3>
						<p className="mb-4 mt-0.5 text-sm text-ink-500">
							Runs the real engine over your{ ' ' }
							<strong>saved</strong> rules. Save first if you have
							just changed something.
						</p>

						<SimulatorForm
							storeCurrency={ storeCurrency }
							onSimulate={ async ( payload ) => {
								setResult( await onSimulate( payload ) );
							} }
						/>

						{ result ? (
							<DecisionView
								result={ result }
								connections={ connections }
								highlightRuleUuid={ draft.uuid }
							/>
						) : null }
					</CardBody>
				</Card>
			) : null }
		</div>
	);
}

function saveLabel( saving: boolean, isNew: boolean ): string {
	if ( saving ) {
		return 'Saving…';
	}

	return isNew ? 'Create rule' : 'Save changes';
}

function StepHeading( {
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
function StepDivider() {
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

/**
 * The accounts as cards to pick from, rather than names in a dropdown.
 *
 * Shows which provider account each one is and whether it can take a
 * payment, which a dropdown had room for only as a suffix. Past eight
 * accounts the cards stop scanning well, so it falls back to the picker.
 *
 * @param root0
 * @param root0.connections
 * @param root0.value
 * @param root0.onChange
 */
function AccountChoice( {
	connections,
	value,
	onChange,
}: {
	connections: Connection[];
	value: string;
	onChange: ( next: string ) => void;
} ) {
	if ( connections.length === 0 ) {
		return (
			<p className="m-0 mt-3 rounded-xl bg-surface-50 px-4 py-3 text-[13px] text-ink-500">
				There are no accounts yet. Add one on the Accounts tab, then
				come back to finish this rule.
			</p>
		);
	}

	if ( connections.length > 8 ) {
		return (
			<div className="mt-3 max-w-md">
				<Picker
					label="Account"
					placeholder="Select an account…"
					value={ value }
					searchable
					options={ connections.map( ( connection ) =>
						accountOption( connection )
					) }
					onChange={ onChange }
				/>
			</div>
		);
	}

	return (
		<div
			role="radiogroup"
			aria-label="Send the payment to"
			className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2"
		>
			{ connections.map( ( connection ) => {
				const selected = connection.uuid === value;
				const option = accountOption( connection );
				const identity = activeIdentity( connection );

				return (
					<button
						key={ connection.uuid }
						type="button"
						role="radio"
						aria-checked={ selected }
						onClick={ () => onChange( connection.uuid ) }
						className={ `flex cursor-pointer items-center gap-3 rounded-xl border px-4 py-3 text-left transition-colors ${
							selected
								? 'border-accent-500 bg-accent-50 ring-1 ring-accent-500'
								: 'border-surface-200 bg-surface-0 hover:border-accent-300'
						}` }
					>
						<span
							className={ `flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${
								selected
									? 'bg-accent-500 text-white'
									: 'bg-accent-50 text-accent-600'
							}` }
						>
							<Icon
								icon={
									( selected
										? check
										: credentialsIcon ) as never
								}
								size={ 18 }
							/>
						</span>
						<span className="min-w-0">
							<span className="block break-words text-sm font-semibold leading-snug text-ink-900">
								{ option.label }
							</span>
							{ option.description ? (
								<span className="block text-[12px] text-warning-700">
									{ option.description }
								</span>
							) : (
								<span className="block truncate text-[12px] text-ink-500">
									{ identity !== null &&
									identity.display_name !== ''
										? identity.display_name
										: connection.provider_id }
									{ connection.is_default
										? ' · Default'
										: '' }
								</span>
							) }
						</span>
					</button>
				);
			} ) }
		</div>
	);
}

/**
 * What the rule will do, as the rules list will draw it.
 *
 * @param root0
 * @param root0.rule
 * @param root0.account
 * @param root0.conditions
 * @param root0.labels
 */
function Preview( {
	rule,
	account,
	conditions,
	labels,
}: {
	rule: Rule;
	account: Connection | undefined;
	conditions: ConditionDefinition[];
	labels: Record< string, Record< string, string > >;
} ) {
	const described = rule.conditions.map( ( assignment ) => {
		const definition = conditions.find(
			( candidate ) => candidate.id === assignment.condition_id
		);

		return conditionFilled( assignment, definition )
			? describeCondition( assignment, definition, labels )
			: `${ definition?.label ?? assignment.condition_id } is …`;
	} );

	return (
		<div className="mt-3">
			<PreviewNode icon={ payment } text="An order reaches checkout" />
			<PreviewDrop />
			<PreviewNode
				tag="If"
				text={
					described.length > 0
						? described.join(
								rule.match_type === 'all' ? ' and ' : ' or '
						  )
						: 'choose a condition'
				}
				muted={ described.length === 0 }
			/>
			<PreviewDrop />
			<PreviewNode
				tag="Then"
				text={
					account
						? `send it to ${ account.label || account.uuid }`
						: 'choose an account'
				}
				muted={ ! account }
			/>
		</div>
	);
}

function PreviewNode( {
	icon,
	tag,
	text,
	muted = false,
}: {
	icon?: unknown;
	tag?: string;
	text: string;
	muted?: boolean;
} ) {
	return (
		<div className="flex items-start gap-2 rounded-lg border border-surface-200 bg-surface-0 px-3 py-2">
			{ icon ? (
				<span className="mt-px flex h-5 w-5 shrink-0 items-center justify-center rounded bg-accent-500 text-white">
					<Icon icon={ icon as never } size={ 14 } />
				</span>
			) : (
				<span className="mt-px shrink-0 rounded bg-accent-50 px-1.5 py-px text-[10px] font-bold uppercase text-accent-700">
					{ tag }
				</span>
			) }
			<span
				className={ `min-w-0 break-words text-[13px] leading-snug ${
					muted ? 'italic text-ink-400' : 'text-ink-900'
				}` }
			>
				{ text }
			</span>
		</div>
	);
}

function PreviewDrop() {
	return (
		<span
			aria-hidden="true"
			className="ml-[19px] block h-3 border-l-2 border-dashed border-surface-300"
		/>
	);
}

function CheckItem( { done, text }: { done: boolean; text: string } ) {
	return (
		<li
			className={ `flex items-center gap-2 text-[13px] ${
				done ? 'text-ink-500' : 'text-ink-900'
			}` }
		>
			<span
				className={ `flex h-4 w-4 shrink-0 items-center justify-center rounded-full ${
					done
						? 'bg-success-500 text-white'
						: 'border-2 border-surface-300'
				}` }
			>
				{ done ? <Icon icon={ check as never } size={ 14 } /> : null }
			</span>
			<span className={ done ? 'line-through' : '' }>{ text }</span>
		</li>
	);
}
