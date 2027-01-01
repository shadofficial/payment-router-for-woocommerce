/**
 * Which payment methods a simulated cart would be offered, and why.
 */

import type { GatewayOption, GatewaySimulation } from '@/types';
import { Card, CardBody } from '@/components/ui/card';

interface Props {
	result: GatewaySimulation;
	gateways: GatewayOption[];
}

function name( id: string, gateways: GatewayOption[] ): string {
	const gateway = gateways.find( ( candidate ) => candidate.id === id );

	return gateway?.title || gateway?.method_title || id;
}

export function GatewayOutcome( { result, gateways }: Props ) {
	const hidden = result.enabled.filter(
		( id ) => ! result.visible.includes( id )
	);
	const acted = result.steps.filter(
		( step ) => step.outcome === 'matched' || step.outcome === 'skipped'
	);

	return (
		<Card className="mt-4">
			<CardBody>
				<h3 className="m-0 text-sm font-semibold text-ink-900">
					Payment methods offered
				</h3>
				<p className="m-0 mt-0.5 text-[13px] text-ink-500">
					From the methods switched on in WooCommerce. A method can
					still hide itself at checkout for reasons of its own, such
					as a currency it does not take.
				</p>

				<div className="mt-3 flex flex-wrap gap-1.5">
					{ result.visible.length === 0 ? (
						<span className="text-[13px] text-ink-500">
							No payment methods are switched on.
						</span>
					) : (
						result.visible.map( ( id ) => (
							<span
								key={ id }
								className="rounded-md bg-success-500/10 px-2 py-0.5 text-[13px] font-medium text-success-700"
							>
								{ name( id, gateways ) }
							</span>
						) )
					) }
					{ hidden.map( ( id ) => (
						<span
							key={ id }
							className="rounded-md bg-surface-100 px-2 py-0.5 text-[13px] text-ink-500 line-through"
						>
							{ name( id, gateways ) }
						</span>
					) ) }
				</div>

				{ acted.length > 0 ? (
					<ul className="m-0 mt-3 list-none space-y-1 p-0">
						{ acted.map( ( step ) => (
							<li
								key={ step.rule_uuid }
								className="text-[13px] leading-relaxed text-ink-700"
							>
								<span className="font-medium">
									{ step.label || 'A rule' }
								</span>
								{ step.outcome === 'skipped'
									? ' matched, but was skipped: it would have left no way to pay.'
									: ` hid ${
											step.removed
												.map( ( id ) =>
													name( id, gateways )
												)
												.join( ', ' ) || 'nothing new'
									  }.` }
							</li>
						) ) }
					</ul>
				) : (
					<p className="m-0 mt-3 text-[13px] text-ink-500">
						No payment method rule matched this cart.
					</p>
				) }
			</CardBody>
		</Card>
	);
}
