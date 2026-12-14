/**
 * Shows where a cart routed, and why it did not route anywhere else.
 *
 * The trace is the product. A simulator that answered only "Account B" cannot
 * answer the question merchants actually ask, which is why it was not
 * Account A.
 *
 * `highlightRuleUuid` marks the rule being edited, so the test panel answers
 * "did MY rule fire?" without the reader scanning a list of uuids.
 */

import type { Connection, SimulationResult } from '@/types';
import { Card } from '@/components/ui/card';
import { Icon, check, warning } from '@wordpress/icons';

interface Props {
	result: SimulationResult;
	connections: Connection[];
	highlightRuleUuid?: string;
}

const outcomeLabels: Record< string, string > = {
	matched: 'Matched',
	not_matched: 'Did not match',
	disabled: 'Disabled',
	connection_unusable: 'Account unusable',
	unevaluatable: 'Could not evaluate',
};

const outcomeBadge: Record< string, string > = {
	matched: 'prwc-badge-success',
	not_matched: 'prwc-badge-neutral',
	disabled: 'prwc-badge-neutral',
	connection_unusable: 'prwc-badge-warning',
	unevaluatable: 'prwc-badge-danger',
};

const reasonLabels: Record< string, string > = {
	rule_matched: 'A rule matched.',
	default_connection: 'No rule matched, so the default account was used.',
	no_rule_matched:
		'No rule matched and there is no usable default account, so this cart cannot be paid for.',
	no_eligible_connection:
		'Rules matched, but no account could serve this cart.',
};

export function DecisionView( {
	result,
	connections,
	highlightRuleUuid,
}: Props ) {
	const { decision } = result;

	const routedTo = decision.connection_uuid
		? connections.find(
				( connection ) => connection.uuid === decision.connection_uuid
		  )
		: undefined;

	const mineFired =
		highlightRuleUuid !== undefined &&
		highlightRuleUuid !== '' &&
		decision.rule_uuid === highlightRuleUuid;

	return (
		<div className="mt-4 space-y-4">
			<div
				className={ `flex items-start gap-3 rounded border px-4 py-3 ${
					decision.routed
						? 'border-success-500/30 bg-success-500/10'
						: 'border-danger-500/30 bg-danger-500/10'
				}` }
			>
				<Icon
					icon={ decision.routed ? check : warning }
					size={ 20 }
					className={
						decision.routed ? 'text-success-700' : 'text-danger-700'
					}
				/>
				<div>
					<p
						className={ `font-semibold ${
							decision.routed
								? 'text-success-700'
								: 'text-danger-700'
						}` }
					>
						{ decision.routed
							? `Routes to ${
									routedTo
										? routedTo.label || routedTo.uuid
										: decision.connection_uuid
							  }`
							: 'Does not route' }
					</p>
					<p className="text-sm text-ink-700">
						{ reasonLabels[ decision.reason ] ?? decision.reason }
					</p>
					{ highlightRuleUuid ? (
						<p className="mt-1 text-sm italic text-ink-500">
							{ mineFired
								? 'This rule is the one that matched.'
								: 'This rule did not decide the outcome — see the trace below.' }
						</p>
					) : null }
				</div>
			</div>

			<Card className="overflow-hidden">
				<table className="w-full text-left text-sm">
					<thead>
						<tr className="border-b border-surface-200 bg-surface-50 text-xs font-medium uppercase tracking-wide text-ink-500">
							<th className="px-4 py-2.5">Rule</th>
							<th className="px-4 py-2.5">Outcome</th>
							<th className="px-4 py-2.5">Detail</th>
						</tr>
					</thead>
					<tbody className="divide-y divide-neutral-200">
						{ decision.trace.length === 0 ? (
							<tr>
								<td
									colSpan={ 3 }
									className="px-4 py-3 text-ink-500"
								>
									No rules were considered.
								</td>
							</tr>
						) : null }
						{ decision.trace.map( ( entry, index ) => (
							<tr
								key={ `${ entry.rule_uuid }-${ index }` }
								className={
									highlightRuleUuid &&
									entry.rule_uuid === highlightRuleUuid
										? 'bg-accent-500/10'
										: undefined
								}
							>
								<td className="px-4 py-2.5 font-medium text-ink-900">
									{ entry.rule_label }
								</td>
								<td className="px-4 py-2.5">
									<span
										className={ `prwc-badge ${
											outcomeBadge[ entry.outcome ] ??
											'prwc-badge-neutral'
										}` }
									>
										{ outcomeLabels[ entry.outcome ] ??
											entry.outcome }
									</span>
								</td>
								<td className="px-4 py-2.5 text-ink-700">
									{ entry.detail }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</Card>
		</div>
	);
}
