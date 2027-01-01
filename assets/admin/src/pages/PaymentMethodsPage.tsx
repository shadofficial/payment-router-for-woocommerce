/**
 * Payment method rules: which payment methods customers see, and when.
 *
 * "No cash on delivery over $100", "bank transfer only over $1,000", "no
 * cards from these countries". Built from the same conditions as account
 * rules, with a different ending: hide some methods, or keep only some.
 *
 * Unlike account rules, every rule that matches applies, top to bottom. A
 * rule that would leave nothing to pay with is skipped at checkout, and the
 * screen says so up front rather than leaving it to be discovered.
 *
 * The list is saved whole. Order matters, and a whole-list save cannot leave
 * half a reorder behind.
 */

import { useState } from 'react';
import type {
	ConditionAssignment,
	ConditionDefinition,
	GatewayAction,
	GatewayOption,
	GatewayRule,
} from '@/types';
import {
	ConditionList,
	StepDivider,
	StepHeading,
	conditionFilled,
	seedValue,
} from '../components/ConditionBuilder';
import { describeCondition } from '../components/RuleSummary';
import { ConfirmButton } from '../components/ConfirmButton';
import { Button } from '@/components/ui/button';
import { Card, CardBody } from '@/components/ui/card';
import { Notice } from '@/components/ui/notice';
import { Input, Toggle } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';
import {
	Icon,
	arrowLeft,
	check,
	chevronDown,
	chevronUp,
	pencil,
	payment,
	plus,
} from '@wordpress/icons';

interface Props {
	rules: GatewayRule[];
	gateways: GatewayOption[];
	conditions: ConditionDefinition[];
	storeCurrency: string;
	countries: Record< string, string >;
	currencies: Record< string, string >;
	categories: Record< string, string >;
	/** Resolves with the saved list, or null when saving failed. */
	onSave: ( rules: GatewayRule[] ) => Promise< unknown >;
}

interface Editing {
	draft: GatewayRule;
	/** Where it sits in the list; null for a new rule. */
	index: number | null;
}

interface Template {
	id: string;
	label: string;
	description: string;
	build: ( storeCurrency: string, gateways: GatewayOption[] ) => GatewayRule;
}

const blank = (): GatewayRule => ( {
	uuid: '',
	label: '',
	enabled: true,
	match_type: 'all',
	conditions: [],
	action: 'hide',
	gateway_ids: [],
} );

/**
 * Ids of the methods that are installed, from a list of wanted ones.
 *
 * @param wanted   Method ids a template would like to use.
 * @param gateways The methods installed.
 */
function installed( wanted: string[], gateways: GatewayOption[] ): string[] {
	return wanted.filter( ( id ) =>
		gateways.some( ( gateway ) => gateway.id === id )
	);
}

/**
 * The three ideas a merchant most often comes here with, ready to adjust.
 */
const TEMPLATES: Template[] = [
	{
		id: 'cod-limit',
		label: 'No cash on delivery for large orders',
		description:
			'Hide cash on delivery over an amount, so an unpaid return costs less.',
		build: ( storeCurrency, gateways ) => ( {
			...blank(),
			label: 'No cash on delivery for large orders',
			conditions: [
				{
					condition_id: 'order_total',
					value: {
						operator: 'gt',
						currency: storeCurrency,
						amount: '100',
					},
				},
			],
			action: 'hide',
			gateway_ids: installed( [ 'cod' ], gateways ),
		} ),
	},
	{
		id: 'bank-transfer',
		label: 'Bank transfer only for big orders',
		description:
			'Offer only bank transfer over an amount, to avoid card fees on large payments.',
		build: ( storeCurrency, gateways ) => ( {
			...blank(),
			label: 'Bank transfer only for big orders',
			conditions: [
				{
					condition_id: 'order_total',
					value: {
						operator: 'gte',
						currency: storeCurrency,
						amount: '1000',
					},
				},
			],
			action: 'only',
			gateway_ids: installed( [ 'bacs' ], gateways ),
		} ),
	},
	{
		id: 'by-country',
		label: 'Hide a method in some countries',
		description:
			'Turn a method off for customers in the countries you choose.',
		build: () => ( {
			...blank(),
			conditions: [
				{
					condition_id: 'country',
					value: { countries: [], scope: 'billing' },
				},
			],
			action: 'hide',
		} ),
	},
];

/**
 * A method's name as the merchant knows it.
 *
 * @param id       The method id.
 * @param gateways The methods installed.
 */
function gatewayName( id: string, gateways: GatewayOption[] ): string {
	const gateway = gateways.find( ( candidate ) => candidate.id === id );

	return gateway?.title || gateway?.method_title || id;
}

/**
 * What is still missing before a rule can be saved.
 *
 * @param rule        The rule being edited.
 * @param definitions The conditions available.
 */
export function validateGatewayRule(
	rule: GatewayRule,
	definitions: ConditionDefinition[]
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

	if ( rule.gateway_ids.length === 0 ) {
		problems.push( 'Choose a payment method' );
	}

	return problems;
}

export function PaymentMethodsPage( {
	rules,
	gateways,
	conditions,
	storeCurrency,
	countries,
	currencies,
	categories,
	onSave,
}: Props ) {
	const [ editing, setEditing ] = useState< Editing | null >( null );

	const save = ( next: GatewayRule[] ) => onSave( next );

	const labels = { 'product-category-id': categories };
	const describe = ( assignment: ConditionAssignment ) =>
		describeCondition(
			assignment,
			conditions.find(
				( definition ) => definition.id === assignment.condition_id
			),
			labels
		);

	if ( editing ) {
		return (
			<GatewayRuleEditor
				editing={ editing }
				gateways={ gateways }
				conditions={ conditions }
				storeCurrency={ storeCurrency }
				countries={ countries }
				currencies={ currencies }
				categories={ categories }
				describe={ describe }
				onCancel={ () => setEditing( null ) }
				onSave={ async ( draft ) => {
					const next =
						editing.index === null
							? [ ...rules, draft ]
							: rules.map( ( rule, position ) =>
									position === editing.index ? draft : rule
							  );

					const saved = await save( next );

					if ( saved !== null ) {
						setEditing( null );
					}
				} }
			/>
		);
	}

	const startNew = ( template?: Template ) =>
		setEditing( {
			draft: template
				? template.build( storeCurrency, gateways )
				: blank(),
			index: null,
		} );

	const move = ( from: number, to: number ) => {
		const next = [ ...rules ];
		const [ moved ] = next.splice( from, 1 );

		if ( moved ) {
			next.splice( to, 0, moved );
			void save( next );
		}
	};

	const enabledCount = gateways.filter(
		( gateway ) => gateway.enabled
	).length;

	return (
		<div>
			<div className="flex flex-wrap items-center justify-between gap-3">
				<p className="m-0 max-w-2xl text-sm leading-relaxed text-ink-500">
					Choose which payment methods customers see. Every rule that
					matches applies, from the top down. A rule that would leave
					a customer no way to pay is skipped.
				</p>
				{ rules.length > 0 ? (
					<Button
						variant="primary"
						icon={ plus }
						onClick={ () => startNew() }
					>
						Add rule
					</Button>
				) : null }
			</div>

			{ enabledCount < 2 ? (
				<Notice status="info" className="mt-4">
					{ enabledCount === 0
						? 'No payment methods are switched on in WooCommerce yet.'
						: 'Only one payment method is switched on in WooCommerce, so there is nothing to choose between yet.' }{ ' ' }
					<a href="admin.php?page=wc-settings&tab=checkout">
						Open payment settings
					</a>
				</Notice>
			) : null }

			{ rules.length === 0 ? (
				<EmptyState onNew={ startNew } />
			) : (
				<ol className="m-0 mt-4 list-none space-y-2.5 p-0">
					{ rules.map( ( rule, index ) => (
						<li key={ rule.uuid }>
							<RuleCard
								rule={ rule }
								index={ index }
								count={ rules.length }
								gateways={ gateways }
								describe={ describe }
								onEdit={ () =>
									setEditing( { draft: rule, index } )
								}
								onToggle={ ( enabled ) =>
									void save(
										rules.map( ( candidate, position ) =>
											position === index
												? { ...candidate, enabled }
												: candidate
										)
									)
								}
								onMove={ ( to ) => move( index, to ) }
								onDelete={ () =>
									void save(
										rules.filter(
											( _rule, position ) =>
												position !== index
										)
									)
								}
							/>
						</li>
					) ) }
				</ol>
			) }
		</div>
	);
}

function EmptyState( { onNew }: { onNew: ( template?: Template ) => void } ) {
	return (
		<Card className="mt-4 border-dashed">
			<CardBody className="px-6 py-8">
				<div className="flex flex-col items-center text-center">
					<span className="flex h-11 w-11 items-center justify-center rounded-full bg-accent-50 text-accent-600">
						<Icon icon={ payment as never } size={ 22 } />
					</span>
					<p className="m-0 mt-3 text-[15px] font-semibold text-ink-900">
						Every payment method is shown to every customer
					</p>
					<p className="m-0 mt-1 max-w-md text-sm text-ink-500">
						Start from one of these, or build your own.
					</p>
				</div>

				<div className="mx-auto mt-6 grid w-full max-w-3xl grid-cols-1 gap-3 sm:grid-cols-3">
					{ TEMPLATES.map( ( template ) => (
						<button
							key={ template.id }
							type="button"
							onClick={ () => onNew( template ) }
							className="flex cursor-pointer flex-col items-start gap-1 rounded-xl border border-surface-200 bg-surface-0 p-4 text-left transition-colors hover:border-accent-300 hover:bg-accent-50"
						>
							<span className="text-sm font-semibold text-ink-900">
								{ template.label }
							</span>
							<span className="text-[13px] leading-relaxed text-ink-500">
								{ template.description }
							</span>
						</button>
					) ) }
				</div>

				<div className="mt-5 flex justify-center">
					<Button
						variant="secondary"
						icon={ plus }
						onClick={ () => onNew() }
					>
						Start from scratch
					</Button>
				</div>
			</CardBody>
		</Card>
	);
}

/**
 * What a rule does, in one line: "Hide Cash on delivery".
 *
 * @param action   Hide or keep only.
 * @param ids      The methods.
 * @param gateways The methods installed.
 */
function outcomeText(
	action: GatewayAction,
	ids: string[],
	gateways: GatewayOption[]
): string {
	const names = ids.map( ( id ) => gatewayName( id, gateways ) ).join( ', ' );

	if ( names === '' ) {
		return action === 'hide' ? 'Hide…' : 'Show only…';
	}

	return action === 'hide' ? `Hide ${ names }` : `Show only ${ names }`;
}

function RuleCard( {
	rule,
	index,
	count,
	gateways,
	describe,
	onEdit,
	onToggle,
	onMove,
	onDelete,
}: {
	rule: GatewayRule;
	index: number;
	count: number;
	gateways: GatewayOption[];
	describe: ( assignment: ConditionAssignment ) => string;
	onEdit: () => void;
	onToggle: ( enabled: boolean ) => void;
	onMove: ( to: number ) => void;
	onDelete: () => void;
} ) {
	const joiner = rule.match_type === 'all' ? ' and ' : ' or ';
	const when = rule.conditions.map( describe ).join( joiner );
	const missing = rule.gateway_ids.filter(
		( id ) => ! gateways.some( ( gateway ) => gateway.id === id )
	);

	return (
		<div
			className={ `flex flex-wrap items-center gap-x-4 gap-y-3 rounded-xl border bg-surface-0 p-4 pl-5 ${
				rule.enabled
					? 'border-surface-200'
					: 'border-dashed border-surface-300 opacity-75'
			}` }
		>
			<div className="flex shrink-0 flex-col items-center gap-1">
				<span className="flex h-7 w-7 items-center justify-center rounded-lg bg-accent-50 text-[13px] font-semibold text-accent-700">
					{ index + 1 }
				</span>
				<span className="flex items-center">
					<Button
						variant="ghost"
						size="small"
						icon={ chevronUp }
						label="Move up"
						className="!h-6 !w-6 !px-0"
						disabled={ index === 0 }
						onClick={ () => onMove( index - 1 ) }
					/>
					<Button
						variant="ghost"
						size="small"
						icon={ chevronDown }
						label="Move down"
						className="!h-6 !w-6 !px-0"
						disabled={ index === count - 1 }
						onClick={ () => onMove( index + 1 ) }
					/>
				</span>
			</div>

			<div className="min-w-[11rem] flex-1">
				<button
					type="button"
					onClick={ onEdit }
					className="cursor-pointer border-0 bg-transparent p-0 text-left text-[15px] font-semibold text-ink-900 hover:text-accent-600 focus-visible:underline"
				>
					{ rule.label ||
						outcomeText( rule.action, rule.gateway_ids, gateways ) }
				</button>
				<p className="m-0 mt-0.5 text-[13px] leading-relaxed text-ink-500">
					<span className="font-medium text-ink-700">When</span>{ ' ' }
					{ when }
				</p>
				<p className="m-0 mt-1.5 flex flex-wrap items-center gap-1.5">
					<span
						className={ `rounded-md px-1.5 py-0.5 text-[11px] font-bold uppercase tracking-wide ${
							rule.action === 'hide'
								? 'bg-danger-500/10 text-danger-700'
								: 'bg-accent-50 text-accent-700'
						}` }
					>
						{ rule.action === 'hide' ? 'Hide' : 'Show only' }
					</span>
					{ rule.gateway_ids.map( ( id ) => (
						<span
							key={ id }
							className="rounded-md bg-surface-100 px-1.5 py-0.5 text-[12px] text-ink-700"
						>
							{ gatewayName( id, gateways ) }
						</span>
					) ) }
				</p>
				{ missing.length > 0 ? (
					<p className="m-0 mt-1.5 text-[12.5px] text-warning-700">
						{ missing.join( ', ' ) }{ ' ' }
						{ missing.length === 1 ? 'is' : 'are' } no longer
						installed. This rule ignores{ ' ' }
						{ missing.length === 1 ? 'it' : 'them' }.
					</p>
				) : null }
			</div>

			<div className="ml-auto flex shrink-0 items-center gap-1">
				<span className="flex items-center gap-2">
					<span className="hidden text-xs text-ink-500 sm:inline">
						{ rule.enabled ? 'Active' : 'Paused' }
					</span>
					<Switch
						checked={ rule.enabled }
						label={ rule.enabled ? 'Pause rule' : 'Turn rule on' }
						onChange={ onToggle }
					/>
				</span>
				<span className="mx-1 h-5 w-px bg-surface-200" />
				<Button
					variant="ghost"
					icon={ pencil }
					label="Edit rule"
					onClick={ onEdit }
				/>
				<ConfirmButton
					label="Delete rule"
					confirmLabel="Delete rule"
					subject={
						rule.label ? `the rule “${ rule.label }”` : 'this rule'
					}
					consequence="Payment methods it hides will be shown again."
					onConfirm={ onDelete }
				/>
			</div>
		</div>
	);
}

function GatewayRuleEditor( {
	editing,
	gateways,
	conditions,
	storeCurrency,
	countries,
	currencies,
	categories,
	describe,
	onCancel,
	onSave,
}: {
	editing: Editing;
	gateways: GatewayOption[];
	conditions: ConditionDefinition[];
	storeCurrency: string;
	countries: Record< string, string >;
	currencies: Record< string, string >;
	categories: Record< string, string >;
	describe: ( assignment: ConditionAssignment ) => string;
	onCancel: () => void;
	onSave: ( draft: GatewayRule ) => Promise< void >;
} ) {
	const [ draft, setDraft ] = useState< GatewayRule >( () => ( {
		...editing.draft,
		// A template's conditions get the defaults their forms show.
		conditions: editing.draft.conditions.map( ( assignment ) => {
			const definition = conditions.find(
				( candidate ) => candidate.id === assignment.condition_id
			);

			return definition
				? {
						...assignment,
						value: {
							...seedValue( definition.schema, storeCurrency ),
							...( ( assignment.value ?? {} ) as Record<
								string,
								unknown
							> ),
						},
				  }
				: assignment;
		} ),
	} ) );
	const [ saving, setSaving ] = useState( false );

	const isNew = editing.index === null;
	const problems = validateGatewayRule( draft, conditions );

	const toggleGateway = ( id: string ) =>
		setDraft( ( current ) => ( {
			...current,
			gateway_ids: current.gateway_ids.includes( id )
				? current.gateway_ids.filter(
						( candidate ) => candidate !== id
				  )
				: [ ...current.gateway_ids, id ],
		} ) );

	const when = draft.conditions
		.map( describe )
		.join( draft.match_type === 'all' ? ' and ' : ' or ' );

	return (
		<div>
			<button
				type="button"
				onClick={ onCancel }
				className="inline-flex cursor-pointer items-center gap-1 border-0 bg-transparent p-0 text-[13px] font-medium text-ink-500 hover:text-accent-700"
			>
				<Icon icon={ arrowLeft as never } size={ 16 } />
				All payment method rules
			</button>

			<h2 className="m-0 mt-2 text-xl font-semibold text-ink-900">
				{ isNew
					? 'New payment method rule'
					: draft.label || 'Edit rule' }
			</h2>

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
							<StepHeading
								tag="If"
								title="An order matches"
								hint={
									draft.conditions.length > 1
										? undefined
										: 'Choose what to look at in the order.'
								}
							/>
							<ConditionList
								matchType={ draft.match_type }
								value={ draft.conditions }
								conditions={ conditions }
								storeCurrency={ storeCurrency }
								countries={ countries }
								currencies={ currencies }
								categories={ categories }
								onChange={ ( next ) =>
									setDraft( ( current ) => ( {
										...current,
										...next,
									} ) )
								}
							/>

							<StepDivider />

							<StepHeading
								tag="Then"
								title="Change the payment methods"
							/>
							<ActionChoice
								value={ draft.action }
								onChange={ ( action ) =>
									setDraft( ( current ) => ( {
										...current,
										action,
									} ) )
								}
							/>
							<GatewayChoice
								gateways={ gateways }
								selected={ draft.gateway_ids }
								onToggle={ toggleGateway }
							/>

							<div className="mt-7 grid grid-cols-1 gap-4 border-t border-surface-200 pt-6 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-start">
								<Input
									label="Rule name (optional)"
									placeholder="e.g. No cash on delivery over $100"
									help="Only for you. Without one, the rule is shown by what it does."
									value={ draft.label }
									onChange={ ( label ) =>
										setDraft( ( current ) => ( {
											...current,
											label,
										} ) )
									}
								/>
								<div className="sm:pt-7">
									<Toggle
										label="Active"
										checked={ draft.enabled }
										onChange={ ( enabled ) =>
											setDraft( ( current ) => ( {
												...current,
												enabled,
											} ) )
										}
									/>
								</div>
							</div>
						</CardBody>
					</Card>
				</div>

				<aside className="lg:sticky lg:top-12">
					<Card>
						<CardBody>
							<p className="m-0 text-[11px] font-semibold uppercase tracking-wide text-ink-500">
								Preview
							</p>
							<p className="m-0 mt-2 text-sm leading-relaxed text-ink-700">
								<span className="font-semibold text-ink-900">
									When
								</span>{ ' ' }
								{ when || '…' }
								{ ', ' }
								<span className="font-semibold text-ink-900">
									{ outcomeText(
										draft.action,
										draft.gateway_ids,
										gateways
									) }
								</span>
								.
							</p>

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
									done={ draft.gateway_ids.length > 0 }
									text="Choose a payment method"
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
						</CardBody>
					</Card>
				</aside>
			</form>
		</div>
	);
}

function saveLabel( saving: boolean, isNew: boolean ): string {
	if ( saving ) {
		return 'Saving…';
	}

	return isNew ? 'Create rule' : 'Save changes';
}

function ActionChoice( {
	value,
	onChange,
}: {
	value: GatewayAction;
	onChange: ( next: GatewayAction ) => void;
} ) {
	const options: Array< {
		value: GatewayAction;
		label: string;
		hint: string;
	} > = [
		{
			value: 'hide',
			label: 'Hide these methods',
			hint: 'Everything else stays as it is.',
		},
		{
			value: 'only',
			label: 'Show only these methods',
			hint: 'Every other method is hidden.',
		},
	];

	return (
		<div
			role="radiogroup"
			aria-label="What the rule does"
			className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2"
		>
			{ options.map( ( option ) => {
				const selected = option.value === value;

				return (
					<button
						key={ option.value }
						type="button"
						role="radio"
						aria-checked={ selected }
						onClick={ () => onChange( option.value ) }
						className={ `flex cursor-pointer flex-col items-start gap-0.5 rounded-xl border px-4 py-3 text-left transition-colors ${
							selected
								? 'border-accent-500 bg-accent-50 ring-1 ring-accent-500'
								: 'border-surface-200 bg-surface-0 hover:border-accent-300'
						}` }
					>
						<span className="text-sm font-semibold text-ink-900">
							{ option.label }
						</span>
						<span className="text-[12.5px] text-ink-500">
							{ option.hint }
						</span>
					</button>
				);
			} ) }
		</div>
	);
}

function GatewayChoice( {
	gateways,
	selected,
	onToggle,
}: {
	gateways: GatewayOption[];
	selected: string[];
	onToggle: ( id: string ) => void;
} ) {
	if ( gateways.length === 0 ) {
		return (
			<Notice status="warning" className="mt-4">
				No payment methods are installed in WooCommerce.
			</Notice>
		);
	}

	return (
		<div className="mt-4">
			<span className="prwc-label">Payment methods</span>
			<div
				role="group"
				aria-label="Payment methods"
				className="grid grid-cols-1 gap-2 sm:grid-cols-2"
			>
				{ gateways.map( ( gateway ) => {
					const on = selected.includes( gateway.id );

					return (
						<button
							key={ gateway.id }
							type="button"
							aria-pressed={ on }
							onClick={ () => onToggle( gateway.id ) }
							className={ `flex cursor-pointer items-start gap-3 rounded-xl border px-3.5 py-2.5 text-left transition-colors ${
								on
									? 'border-accent-500 bg-accent-50'
									: 'border-surface-200 bg-surface-0 hover:border-accent-300'
							}` }
						>
							<span
								className={ `mt-0.5 flex h-[18px] w-[18px] shrink-0 items-center justify-center rounded-[5px] border ${
									on
										? 'border-accent-500 bg-accent-500 text-white'
										: 'border-surface-300 bg-surface-0'
								}` }
							>
								{ on ? (
									<Icon icon={ check as never } size={ 16 } />
								) : null }
							</span>
							<span className="min-w-0">
								<span className="block truncate text-sm font-medium text-ink-900">
									{ gateway.title || gateway.method_title }
								</span>
								<span className="flex flex-wrap items-center gap-1.5 text-[12px] text-ink-500">
									{ gateway.method_title &&
									gateway.method_title !== gateway.title
										? gateway.method_title
										: gateway.id }
									{ gateway.enabled ? null : (
										<span className="prwc-badge prwc-badge-neutral">
											Off in WooCommerce
										</span>
									) }
								</span>
							</span>
						</button>
					);
				} ) }
			</div>
		</div>
	);
}

function CheckItem( { done, text }: { done: boolean; text: string } ) {
	return (
		<li className="flex items-center gap-2 text-[13px]">
			<span
				className={ `flex h-4 w-4 shrink-0 items-center justify-center rounded-full ${
					done
						? 'bg-success-500 text-white'
						: 'border border-surface-300'
				}` }
			>
				{ done ? <Icon icon={ check as never } size={ 12 } /> : null }
			</span>
			<span
				className={
					done ? 'text-ink-500 line-through' : 'text-ink-700'
				}
			>
				{ text }
			</span>
		</li>
	);
}
