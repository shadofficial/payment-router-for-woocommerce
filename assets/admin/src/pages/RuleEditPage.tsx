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
	ConditionAssignment,
	ConditionDefinition,
	Connection,
	MatchType,
	Rule,
	SimulationResult,
} from '@/types';
import { ConditionFields } from '../components/ConditionFields';
import { RuleSummary } from '../components/RuleSummary';
import { SimulatorForm } from '../components/SimulatorForm';
import { DecisionView } from '../components/DecisionView';
import { Button } from '@/components/ui/button';
import { Card, CardBody } from '@/components/ui/card';
import { Notice } from '@/components/ui/notice';
import { Input, Toggle } from '@/components/ui/field';
import { Picker } from '@/components/ui/picker';
import { plus, tool, trash } from '@wordpress/icons';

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

export function validate( rule: Rule ): string[] {
	const problems: string[] = [];

	if ( rule.connection_uuid === '' ) {
		problems.push( 'Choose the account this rule should route to.' );
	}

	if ( rule.conditions.length === 0 ) {
		problems.push(
			'Add at least one condition. A rule with no conditions never matches.'
		);
	}

	rule.conditions.forEach( ( assignment, index ) => {
		const value = assignment.value;

		if (
			value === null ||
			typeof value !== 'object' ||
			Object.keys( value as Record< string, unknown > ).length === 0
		) {
			problems.push(
				`Condition ${ index + 1 } (${
					assignment.condition_id
				}) has nothing configured, so it will never hold.`
			);
		}
	} );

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
	const [ draft, setDraft ] = useState< Rule >( rule );
	const [ saving, setSaving ] = useState( false );
	const [ showTest, setShowTest ] = useState( false );
	const [ result, setResult ] = useState< SimulationResult | null >( null );

	const problems = validate( draft );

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

	const addCondition = () => {
		const first = conditions[ 0 ];

		if ( ! first ) {
			return;
		}

		setDraft( ( current ) => ( {
			...current,
			conditions: [
				...current.conditions,
				{ condition_id: first.id, value: {} },
			],
		} ) );
	};

	return (
		<div>
			<h2 className="text-lg font-semibold text-ink-900">
				{ isNew ? 'New rule' : `Edit: ${ rule.label || 'rule' }` }
			</h2>

			<div className="mt-3 rounded border-l-4 border-accent-500 bg-accent-500/10 px-4 py-3">
				<RuleSummary
					rule={ draft }
					conditions={ conditions }
					connections={ connections }
				/>
			</div>

			<form
				className="mt-4"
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
				<Card size="large">
					<CardBody>
						<div className="grid gap-4 sm:grid-cols-2">
							<Input
								label="Name"
								placeholder="High-value EU orders"
								help="Only for you — it appears in the rule list and in routing traces."
								value={ draft.label }
								onChange={ ( next ) => update( 'label', next ) }
							/>

							<Picker
								label="Route to"
								placeholder="Select an account…"
								value={ draft.connection_uuid }
								options={ connections.map( ( connection ) =>
									accountOption( connection )
								) }
								onChange={ ( next ) =>
									update( 'connection_uuid', next )
								}
							/>
						</div>

						<fieldset className="mt-5 rounded border border-surface-200 p-4">
							<legend className="-ml-1 px-1 text-sm font-semibold text-ink-900">
								Conditions
							</legend>

							<div className="mb-4 max-w-xs">
								<Picker
									label="This rule matches"
									value={ draft.match_type }
									options={ [
										{
											label: 'when ALL of these are true',
											value: 'all',
										},
										{
											label: 'when ANY of these is true',
											value: 'any',
										},
									] }
									onChange={ ( next ) =>
										update(
											'match_type',
											next as MatchType
										)
									}
								/>
							</div>

							{ draft.conditions.length === 0 ? (
								<p className="rounded bg-surface-50 px-3 py-2 text-sm text-ink-500">
									No conditions yet. Add one below — a rule
									with none never matches anything.
								</p>
							) : null }

							<div className="space-y-3">
								{ draft.conditions.map(
									( assignment, index ) => {
										const definition = conditions.find(
											( candidate ) =>
												candidate.id ===
												assignment.condition_id
										);

										return (
											<div
												className="rounded border border-surface-200 bg-surface-50/50 p-3"
												key={ `${ assignment.condition_id }-${ index }` }
											>
												<div className="mb-3 flex items-center justify-between gap-2">
													<Picker
														id={ `prwc-condition-${ index }` }
														label={ `Condition ${
															index + 1
														} type` }
														value={
															assignment.condition_id
														}
														options={ [
															...conditions.map(
																(
																	candidate
																) => ( {
																	label: candidate.label,
																	value: candidate.id,
																} )
															),
															...( definition
																? []
																: [
																		{
																			label: `${ assignment.condition_id } (unavailable)`,
																			value: assignment.condition_id,
																		},
																  ] ),
														] }
														onChange={ ( next ) =>
															updateCondition(
																index,
																{
																	condition_id:
																		next,
																	// The new condition has
																	// its own value shape;
																	// carrying the old one
																	// over would store
																	// something it cannot
																	// read.
																	value: {},
																}
															)
														}
													/>

													<Button
														icon={ trash }
														label="Remove condition"
														onClick={ () =>
															setDraft(
																(
																	current
																) => ( {
																	...current,
																	conditions:
																		current.conditions.filter(
																			(
																				_c,
																				position
																			) =>
																				position !==
																				index
																		),
																} )
															)
														}
													/>
												</div>

												{ definition ? (
													<ConditionFields
														categories={
															categories
														}
														countries={ countries }
														currencies={
															currencies
														}
														schema={
															definition.schema
														}
														storeCurrency={
															storeCurrency
														}
														value={
															( assignment.value ??
																{} ) as Record<
																string,
																unknown
															>
														}
														onChange={ ( value ) =>
															updateCondition(
																index,
																{
																	value,
																}
															)
														}
													/>
												) : (
													<Notice status="warning">
														No plugin currently
														provides this condition,
														so it cannot be edited
														here. It is kept as
														saved, and the rule will
														not match while it stays
														unavailable.
													</Notice>
												) }
											</div>
										);
									}
								) }
							</div>

							<Button
								variant="secondary"
								icon={ plus }
								className="mt-3"
								disabled={ conditions.length === 0 }
								onClick={ addCondition }
							>
								Add condition
							</Button>
						</fieldset>

						<div className="mt-5">
							<Toggle
								label="Enabled"
								checked={ draft.enabled }
								onChange={ ( next ) =>
									update( 'enabled', next )
								}
							/>
						</div>

						{ problems.length > 0 ? (
							<Notice status="warning" className="mt-5">
								<ul className="mb-0 list-disc pl-4">
									{ problems.map( ( problem ) => (
										<li key={ problem }>{ problem }</li>
									) ) }
								</ul>
							</Notice>
						) : null }

						<div className="mt-6 flex items-center gap-2 border-t border-surface-200 pt-5">
							<Button
								type="submit"
								variant="primary"
								busy={ saving }
								disabled={ saving || problems.length > 0 }
							>
								{ saving ? 'Saving…' : 'Save rule' }
							</Button>
							<Button
								variant="secondary"
								disabled={ saving }
								onClick={ onCancel }
							>
								Cancel
							</Button>
							{ ! isNew ? (
								<Button
									variant="ghost"
									icon={ tool }
									className="ml-auto"
									onClick={ () =>
										setShowTest( ( on ) => ! on )
									}
								>
									{ showTest
										? 'Hide test'
										: 'Test this rule' }
								</Button>
							) : null }
						</div>
					</CardBody>
				</Card>
			</form>

			{ showTest ? (
				<Card size="large" className="mt-4">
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
