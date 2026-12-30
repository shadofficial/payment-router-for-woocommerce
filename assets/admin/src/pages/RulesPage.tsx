/**
 * The rule list.
 *
 * Rewritten around the three questions a merchant actually arrives with, none
 * of which the previous table answered:
 *
 *   1. Where does a given rule send money? The destination was buried in the
 *      middle of a prose summary. It is now a column of its own.
 *   2. Why is this rule not firing? A rule pointing at a deleted account
 *      looked exactly like a working one. Each row now carries its own
 *      diagnosis (see lib/diagnostics), because a problem reported only in a
 *      banner at the top of the page does not tell you which row to fix.
 *   3. What happens to a cart that matches nothing? The answer used to be one
 *      clause in an intro paragraph. It is now the last row of the list,
 *      where the eye already ends up.
 *
 * Rendered as an ordered list rather than a table: position is the whole
 * meaning here, and `<ol>` says that to a screen reader without the row of
 * column headers a table would need.
 */

import { useMemo, useState } from 'react';
import type { ConditionDefinition, Connection, Rule } from '@/types';
import { diagnoseRule, worstLevel, activeIdentity } from '@/lib/diagnostics';
import type { RuleIssue } from '@/lib/diagnostics';
import { ConfirmButton } from '../components/ConfirmButton';
import { RuleSummary } from '../components/RuleSummary';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { Card, CardBody } from '@/components/ui/card';
import { credentials as credentialsIcon } from '../components/icons';
import {
	Icon,
	chevronDown,
	chevronUp,
	copy,
	edit,
	payment,
	plus,
	search,
	shuffle,
} from '@wordpress/icons';

export interface Template {
	id: string;
	conditionId: string;
	label: string;
	description: string;
}

/**
 * Starting points offered on an empty list.
 *
 * "Create your first rule" led to a blank form, which asks the merchant to
 * invent the idea of a condition before they can do anything. Each of these
 * opens the same editor with one condition already in place, so the first
 * interaction is filling in a value rather than deciding what a rule is.
 *
 * A template whose condition is not registered is not offered, so this
 * degrades quietly if a condition is removed.
 */
const TEMPLATES: Template[] = [
	{
		id: 'by-currency',
		conditionId: 'currency',
		label: 'Route by currency',
		description: 'Send orders in a given currency to a matching account.',
	},
	{
		id: 'by-country',
		conditionId: 'country',
		label: 'Route by country',
		description: 'Settle orders from a region into a local account.',
	},
	{
		id: 'by-value',
		conditionId: 'order_total',
		label: 'Route high-value orders',
		description: 'Send larger baskets to an account with better rates.',
	},
];

interface Props {
	rules: Rule[];
	connections: Connection[];
	conditions: ConditionDefinition[];
	categories: Record< string, string >;
	onEdit: ( uuid: string ) => void;
	onNew: ( conditionId?: string ) => void;
	onDuplicate: ( rule: Rule ) => Promise< unknown >;
	onDelete: ( uuid: string ) => Promise< unknown >;
	onReorder: ( order: string[] ) => Promise< unknown >;
	onToggle: ( rule: Rule ) => Promise< unknown >;
}

export function RulesPage( {
	rules,
	connections,
	conditions,
	categories,
	onEdit,
	onNew,
	onDuplicate,
	onDelete,
	onReorder,
	onToggle,
}: Props ) {
	const [ query, setQuery ] = useState( '' );

	const defaultAccount = connections.find(
		( connection ) => connection.is_default && connection.enabled
	);

	const diagnosed = useMemo(
		() =>
			rules.map( ( rule ) => ( {
				rule,
				issues: diagnoseRule( rule, connections, conditions ),
			} ) ),
		[ rules, connections, conditions ]
	);

	const brokenCount = diagnosed.filter(
		( entry ) => worstLevel( entry.issues ) === 'error'
	).length;

	// Filtering hides rows but must never renumber them: position is what the
	// engine uses, and a rule labelled "2" while filtered and "5" otherwise
	// would be actively misleading. Indexes come from the unfiltered list.
	const visible = diagnosed.filter( ( entry ) =>
		query.trim() === ''
			? true
			: entry.rule.label.toLowerCase().includes( query.toLowerCase() )
	);

	const move = ( index: number, delta: number ) => {
		const target = index + delta;

		if ( target < 0 || target >= rules.length ) {
			return;
		}

		const order = rules.map( ( rule ) => rule.uuid );
		const moved = order[ index ];
		const displaced = order[ target ];

		if ( moved === undefined || displaced === undefined ) {
			return;
		}

		order[ index ] = displaced;
		order[ target ] = moved;

		void onReorder( order );
	};

	const available = TEMPLATES.filter( ( template ) =>
		conditions.some(
			( condition ) => condition.id === template.conditionId
		)
	);

	return (
		<div>
			{ /* No visible "Rules" heading: the tab directly above already
			     says Rules, and repeating it put the same word twice within
			     forty pixels. Kept for screen readers, which do not read the
			     tab's selected state as a heading. */ }
			<div className="flex flex-wrap items-center justify-between gap-3">
				<div>
					<h2 className="sr-only">Rules</h2>
					<p className="m-0 max-w-2xl text-sm leading-relaxed text-ink-500">
						Checked from the top down. The first rule that matches a
						cart decides where its payment goes.
					</p>
				</div>
				<Button
					variant="primary"
					icon={ plus }
					className="shrink-0"
					onClick={ () => onNew() }
				>
					Add rule
				</Button>
			</div>

			{ brokenCount > 0 ? (
				<p className="mt-3 inline-flex items-center gap-2 rounded-md border border-danger-500/25 bg-danger-50 px-3 py-1.5 text-[13px] text-danger-700">
					{ brokenCount === 1
						? '1 rule cannot route as written.'
						: `${ brokenCount } rules cannot route as written.` }{ ' ' }
					Details are on each rule below.
				</p>
			) : null }

			{ rules.length === 0 ? (
				<EmptyState templates={ available } onNew={ onNew } />
			) : (
				<>
					{ rules.length > 5 ? (
						<div className="relative mt-4 max-w-xs">
							<span className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-ink-400">
								<Icon icon={ search as never } size={ 18 } />
							</span>
							<input
								type="text"
								value={ query }
								onChange={ ( event ) =>
									setQuery( event.target.value )
								}
								placeholder="Filter rules by name"
								aria-label="Filter rules by name"
								className="pl-9"
							/>
						</div>
					) : null }

					{ /* Drawn as a flow, top to bottom: where an order starts,
					     each rule it meets in turn, and where it ends up if
					     none claims it. The order IS the logic, so the shape
					     of the page now says so instead of a sentence above
					     it. */ }
					<div className="mt-5">
						<StartNode />
					</div>

					<ol className="m-0 list-none p-0">
						{ visible.map( ( entry, position ) => {
							const index = rules.indexOf( entry.rule );

							return (
								<RuleRow
									key={ entry.rule.uuid }
									first={ position === 0 }
									rule={ entry.rule }
									issues={ entry.issues }
									index={ index }
									total={ rules.length }
									connections={ connections }
									conditions={ conditions }
									categories={ categories }
									onMove={ move }
									onEdit={ onEdit }
									onToggle={ onToggle }
									onDuplicate={ onDuplicate }
									onDelete={ onDelete }
								/>
							);
						} ) }
					</ol>

					{ visible.length === 0 ? (
						<p className="mt-4 text-sm text-ink-500">
							No rule matches “{ query }”.
						</p>
					) : null }

					<FallbackRow
						account={ defaultAccount }
						onAdd={ () => onNew() }
					/>
				</>
			) }
		</div>
	);
}

interface RowProps {
	/** First in the flow: the connector above it comes from the start. */
	first: boolean;
	rule: Rule;
	issues: RuleIssue[];
	index: number;
	total: number;
	connections: Connection[];
	conditions: ConditionDefinition[];
	categories: Record< string, string >;
	onMove: ( index: number, delta: number ) => void;
	onEdit: ( uuid: string ) => void;
	onToggle: ( rule: Rule ) => Promise< unknown >;
	onDuplicate: ( rule: Rule ) => Promise< unknown >;
	onDelete: ( uuid: string ) => Promise< unknown >;
}

function RuleRow( {
	first,
	rule,
	issues,
	index,
	total,
	connections,
	conditions,
	categories,
	onMove,
	onEdit,
	onToggle,
	onDuplicate,
	onDelete,
}: RowProps ) {
	const [ toggling, setToggling ] = useState( false );

	const level = worstLevel( issues );
	const account = connections.find(
		( connection ) => connection.uuid === rule.connection_uuid
	);

	const BORDERS = {
		error: 'border-danger-500/40',
		warning: 'border-warning-500/50',
	} as const;

	const border = level === null ? 'border-surface-200' : BORDERS[ level ];

	return (
		<li>
			<Connector label={ first ? 'checked in order' : 'otherwise' } />

			<div className={ FLOW_ROW }>
				<div
					className={ `group relative overflow-hidden rounded-xl border bg-surface-0 transition-all hover:border-accent-200 hover:shadow-[0_2px_12px_-2px_rgba(16,24,40,0.08)] ${ border } ${
						rule.enabled ? '' : 'bg-surface-50/60'
					}` }
				>
					{ /* A paused rule is skipped entirely, so it reads as set aside
			     rather than merely greyer than its neighbour. */ }
					{ ! rule.enabled ? (
						<span
							aria-hidden="true"
							className="absolute inset-y-0 left-0 w-1 bg-surface-300"
						/>
					) : null }

					<div className="flex flex-wrap items-center gap-x-4 gap-y-2 p-4 pl-5">
						{ /* Position. The number is the loudest thing here because
				     order is what decides which rule wins; the arrows sit
				     beside it rather than above and below, which previously
				     made this column taller than the content it labelled. */ }
						<div className="flex shrink-0 flex-col items-center gap-1">
							<span
								className={ `flex h-7 w-7 items-center justify-center rounded-lg text-[13px] font-semibold ${
									rule.enabled
										? 'bg-accent-50 text-accent-700'
										: 'bg-surface-200 text-ink-500'
								}` }
							>
								{ index + 1 }
							</span>
							<span className="flex items-center">
								<Button
									variant="ghost"
									icon={ chevronUp }
									className="!h-6 !w-6 !px-0"
									label={ `Move ${
										rule.label || 'this rule'
									} earlier` }
									disabled={ index === 0 }
									onClick={ () => onMove( index, -1 ) }
								/>
								<Button
									variant="ghost"
									icon={ chevronDown }
									className="!h-6 !w-6 !px-0"
									label={ `Move ${
										rule.label || 'this rule'
									} later` }
									disabled={ index === total - 1 }
									onClick={ () => onMove( index, 1 ) }
								/>
							</span>
						</div>

						<div className="min-w-[11rem] flex-1">
							{ /* Only named rules get a title line. An untitled one
					     used to put "(untitled rule)" in the most prominent
					     slot on the row, which spent the reader's attention
					     saying nothing -- the conditions below carry the
					     meaning, so they are promoted into its place. */ }
							{ rule.label ? (
								<div className="mb-0.5 flex flex-wrap items-center gap-2">
									<button
										type="button"
										className="cursor-pointer border-0 bg-transparent p-0 text-[15px] font-semibold text-ink-900 hover:text-accent-600 focus-visible:underline"
										onClick={ () => onEdit( rule.uuid ) }
									>
										{ rule.label }
									</button>
								</div>
							) : null }

							<div className="flex flex-wrap items-center gap-x-2 gap-y-1">
								<button
									type="button"
									className="cursor-pointer border-0 bg-transparent p-0 text-left hover:opacity-80"
									onClick={ () => onEdit( rule.uuid ) }
								>
									<RuleSummary
										rule={ rule }
										conditions={ conditions }
										connections={ connections }
										showDestination={ false }
										labels={ {
											'product-category-id': categories,
										} }
									/>
								</button>
							</div>

							{ issues.length > 0 ? (
								<ul className="mt-2.5 list-none space-y-1 rounded-lg bg-surface-50 p-2.5">
									{ issues.map( ( issue ) => (
										<li
											key={ issue.text }
											className={ `flex items-start gap-2 text-[12.5px] leading-relaxed ${
												issue.level === 'error'
													? 'text-danger-700'
													: 'text-warning-700'
											}` }
										>
											<span
												aria-hidden="true"
												className={ `mt-[6px] h-1.5 w-1.5 shrink-0 rounded-full ${
													issue.level === 'error'
														? 'bg-danger-500'
														: 'bg-warning-500'
												}` }
											/>
											{ issue.text }
										</li>
									) ) }
								</ul>
							) : null }
						</div>

						{ /* One cluster, aligned on a single baseline. These were
				     four separately bordered boxes drifting at the top of a
				     tall row, which read as debris rather than a toolbar. */ }
						<div className="ml-auto flex shrink-0 items-center gap-1">
							{ /* A switch, not a "Pause" / "Resume" button. The button
					     made the reader infer the state from the verb, and a
					     verb reads both ways: "Pause" is equally "this is
					     paused" and "press to pause". It also sat in the same
					     cluster as Edit and Delete, giving an everyday toggle
					     the same weight as deleting a rule. */ }
							<span className="flex items-center gap-2">
								<span className="hidden text-xs text-ink-500 sm:inline">
									{ rule.enabled ? 'Active' : 'Paused' }
								</span>
								<Switch
									size="small"
									checked={ rule.enabled }
									busy={ toggling }
									label={
										rule.enabled
											? `Pause the rule ${
													rule.label ||
													'untitled rule'
											  }`
											: `Resume the rule ${
													rule.label ||
													'untitled rule'
											  }`
									}
									onChange={ () => {
										// Held locally because the row is re-rendered
										// from the server after every write: there is
										// nowhere else for "this one is saving" to
										// live, and without it the switch sits in its
										// old position until the response lands and
										// gets clicked again.
										setToggling( true );
										void Promise.resolve(
											onToggle( rule )
										).finally( () => setToggling( false ) );
									} }
								/>
							</span>
							<span className="mx-1 h-5 w-px bg-surface-200" />
							<Button
								variant="ghost"
								icon={ edit }
								label="Edit rule"
								onClick={ () => onEdit( rule.uuid ) }
							/>
							<Button
								variant="ghost"
								icon={ copy }
								label="Duplicate rule"
								onClick={ () => void onDuplicate( rule ) }
							/>
							<ConfirmButton
								label="Delete rule"
								confirmLabel="Confirm delete"
								subject={ `the rule “${
									rule.label || 'untitled rule'
								}”` }
								consequence="Carts it was matching will fall through to the rules below it, or to the default account. This cannot be undone."
								onConfirm={ () => void onDelete( rule.uuid ) }
							/>
						</div>
					</div>
				</div>

				<Arrow />

				<Destination account={ account } paused={ ! rule.enabled } />
			</div>
		</li>
	);
}

/**
 * The three columns every step of the flow shares: the step, the arrow, and
 * where it sends the payment. Stacked on narrow screens, where the arrow
 * gives way to the destination sitting under its rule.
 */
const FLOW_ROW =
	'grid grid-cols-1 gap-2 lg:grid-cols-[minmax(0,1fr)_3.5rem_minmax(0,18rem)] lg:items-center lg:gap-0';

/**
 * Where every order starts, at the top of the flow.
 *
 * Left padding and marker size match a rule's number badge, so the dashed
 * line below runs straight down through every step's marker.
 */
function StartNode() {
	return (
		<div className="relative inline-flex items-center gap-3 rounded-xl border border-surface-200 bg-surface-0 py-3 pl-[30px] pr-5 shadow-[0_1px_2px_0_rgba(16,24,40,0.04)]">
			<span className="flex h-7 w-7 items-center justify-center rounded-lg bg-accent-500 text-white">
				<Icon icon={ payment as never } size={ 18 } />
			</span>
			<span className="text-[14px] font-medium text-ink-900">
				An order reaches checkout
			</span>
			<span
				aria-hidden="true"
				className="absolute -bottom-[7px] left-[38px] h-3 w-3 rounded-full border-2 border-ink-400 bg-surface-0"
			/>
		</div>
	);
}

/**
 * A dashed drop between two steps, with a word saying what it means.
 *
 * @param root0
 * @param root0.label
 */
function Connector( { label }: { label: string } ) {
	return (
		<div
			aria-hidden="true"
			className="relative ml-[43px] h-10 border-l-2 border-dashed border-surface-300"
		>
			<span className="absolute left-3 top-1/2 -translate-y-1/2 whitespace-nowrap text-[11px] font-medium text-ink-400">
				{ label }
			</span>
			<span className="absolute -bottom-px -left-[6px] h-0 w-0 border-x-[5px] border-t-[6px] border-x-transparent border-t-surface-300" />
		</div>
	);
}

/** "Then send it to", drawn as a dashed arrow on wide screens. */
function Arrow() {
	return (
		<div aria-hidden="true" className="hidden items-center px-2 lg:flex">
			<span className="flex-1 border-t-2 border-dashed border-surface-300" />
			<span className="h-0 w-0 border-y-[5px] border-l-[7px] border-y-transparent border-l-surface-300" />
		</div>
	);
}

/**
 * Where a step sends the payment, as a card of its own.
 *
 * Shows the provider account behind it when known, so "EU account" is backed
 * by which Stripe account that actually is.
 *
 * @param root0
 * @param root0.account
 * @param root0.paused
 * @param root0.fallback
 */
function Destination( {
	account,
	paused = false,
	fallback = false,
}: {
	account: Connection | undefined;
	paused?: boolean;
	fallback?: boolean;
} ) {
	if ( ! account ) {
		return (
			<div className="ml-10 flex items-center gap-3 rounded-xl border border-dashed border-danger-500/40 bg-danger-50 px-4 py-3 lg:ml-0">
				<span className="text-[13px] font-medium text-danger-700">
					{ fallback ? 'No default account' : 'Account was deleted' }
				</span>
			</div>
		);
	}

	const identity = activeIdentity( account );

	return (
		<div
			className={ `ml-10 flex items-center gap-3 rounded-xl border border-surface-200 bg-surface-0 px-4 py-3 shadow-[0_1px_2px_0_rgba(16,24,40,0.04)] lg:ml-0 ${
				paused ? 'opacity-60' : ''
			}` }
		>
			<span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-accent-50 text-accent-600">
				<Icon icon={ credentialsIcon as never } size={ 18 } />
			</span>
			<span className="min-w-0">
				<span className="block text-[11px] text-ink-500">
					{ fallback ? 'Default account' : 'Send to' }
				</span>
				<span className="block break-words text-[14px] font-semibold leading-snug text-ink-900">
					{ account.label || account.uuid }
				</span>
				{ identity !== null && identity.display_name !== '' ? (
					<span className="block truncate text-[11px] text-ink-500">
						{ identity.display_name }
					</span>
				) : null }
			</span>
		</div>
	);
}

/**
 * What happens to a cart no rule claimed.
 *
 * Placed at the end of the list, in the same visual language as the rules,
 * because it is genuinely the last step of the same sequence.
 * @param root0
 * @param root0.account
 * @param root0.onAdd
 */
function FallbackRow( {
	account,
	onAdd,
}: {
	account: Connection | undefined;
	onAdd: () => void;
} ) {
	return (
		<div>
			<Connector label="otherwise" />

			<div className={ FLOW_ROW }>
				<div className="flex flex-wrap items-center gap-4 rounded-xl border border-dashed border-surface-300 bg-surface-50/80 p-4 pl-5">
					<span className="flex w-12 shrink-0 justify-center">
						<span className="flex h-7 w-7 items-center justify-center rounded-lg bg-surface-200 text-[13px] font-semibold text-ink-500">
							↓
						</span>
					</span>
					<p className="m-0 min-w-[11rem] flex-1 text-[13px] leading-relaxed text-ink-500">
						{ account ? (
							'No rule matched, so the default account takes it.'
						) : (
							<span className="font-medium text-warning-700">
								No rule matched and there is no default account,
								so the payment method is hidden at checkout
								rather than guessed at.
							</span>
						) }
					</p>
					<Button
						variant="ghost"
						size="small"
						icon={ plus }
						className="ml-auto"
						onClick={ onAdd }
					>
						Add rule
					</Button>
				</div>

				<Arrow />

				<Destination account={ account } fallback />
			</div>
		</div>
	);
}

interface EmptyProps {
	templates: Template[];
	onNew: ( conditionId?: string ) => void;
}

function EmptyState( { templates, onNew }: EmptyProps ) {
	return (
		<Card className="mt-4 border-dashed">
			<CardBody className="px-6 py-8">
				<div className="flex flex-col items-center text-center">
					<span className="flex h-11 w-11 items-center justify-center rounded-full bg-accent-50 text-accent-600">
						<Icon icon={ shuffle as never } size={ 22 } />
					</span>
					<p className="mt-3 text-[15px] font-semibold text-ink-900">
						Every payment goes to the default account
					</p>
					<p className="mt-1 max-w-md text-sm leading-relaxed text-ink-500">
						Add a rule when some orders should settle somewhere
						else. Pick a starting point:
					</p>
				</div>

				<div className="mx-auto mt-6 grid grid-cols-1 w-full max-w-3xl gap-3 sm:grid-cols-3">
					{ templates.map( ( template ) => (
						<button
							key={ template.id }
							type="button"
							onClick={ () => onNew( template.conditionId ) }
							className="flex cursor-pointer flex-col gap-1 rounded-lg border border-surface-200 bg-surface-0 p-4 text-left transition-colors hover:border-accent-500 hover:bg-accent-50"
						>
							<span className="block text-[13px] font-semibold text-ink-900">
								{ template.label }
							</span>
							<span className="mt-1 block text-xs leading-relaxed text-ink-500">
								{ template.description }
							</span>
						</button>
					) ) }
				</div>

				<div className="mt-6 text-center">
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
