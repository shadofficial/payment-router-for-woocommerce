/**
 * "Get started": the first-run checklist on the Home screen.
 *
 * Adding an account used to mean finding the Accounts tab, then the Add
 * button, then -- on a different screen -- Credentials, then remembering that
 * the payment method also has to be switched on in WooCommerce's own
 * settings. Each step was findable; the order was not. This lays them out in
 * order, ticks off what is already done, and opens the exact form each step
 * needs instead of the tab it lives on.
 */

import type { Connection } from '@/types';
import type { SetupStep, StepId } from '@/lib/setup-steps';
import { Button } from '@/components/ui/button';
import { Icon, check, external } from '@wordpress/icons';

export interface GuideActions {
	onAddAccount: () => void;
	onAddKeys: ( uuid: string ) => void;
	onEditAccount: ( uuid: string ) => void;
	onAddRule: () => void;
	onSimulate: () => void;
}

interface Props extends GuideActions {
	steps: SetupStep[];
	connections: Connection[];
	gatewaySettingsUrl: string;
}

const COPY: Record< StepId, { title: string; detail: string } > = {
	account: {
		title: 'Add a payment account',
		detail: 'An account is somewhere payments settle, such as one of your Stripe accounts. Give it a name you will recognise in rules and on orders.',
	},
	keys: {
		title: 'Add its API keys',
		detail: 'Paste the keys from your provider’s dashboard. Start with test keys: nothing real is charged until you switch to live.',
	},
	route: {
		title: 'Choose where payments go',
		detail: 'Mark one account as the default for every order, then add rules for the orders that should go somewhere else.',
	},
	simulate: {
		title: 'Try a cart in the simulator',
		detail: 'Describe a cart and see which account would take the payment, and why, before a customer does.',
	},
	checkout: {
		title: 'Turn on Payment Router at checkout',
		detail: 'Enable it under WooCommerce → Settings → Payments, so customers can pay with it.',
	},
};

export function SetupGuide( {
	steps,
	connections,
	gatewaySettingsUrl,
	...actions
}: Props ) {
	const required = steps.filter( ( step ) => ! step.optional );
	const doneCount = required.filter( ( step ) => step.done ).length;
	const current = steps.find( ( step ) => ! step.done );

	return (
		<section className="prwc-card p-6 sm:p-7">
			<div className="flex flex-wrap items-baseline justify-between gap-2">
				<h3 className="m-0 text-base font-semibold text-ink-900">
					Get started
				</h3>
				<span className="text-[13px] text-ink-500">
					{ doneCount } of { required.length } done
				</span>
			</div>

			<div
				className="mt-3 h-1.5 overflow-hidden rounded-full bg-surface-100"
				role="progressbar"
				aria-label="Setup progress"
				aria-valuemin={ 0 }
				aria-valuemax={ required.length }
				aria-valuenow={ doneCount }
			>
				<div
					className="h-full rounded-full bg-accent-500 transition-[width] duration-500"
					style={ {
						width: `${ ( doneCount / required.length ) * 100 }%`,
					} }
				/>
			</div>

			<ol className="m-0 mt-5 list-none p-0">
				{ steps.map( ( step, index ) => {
					const isCurrent = step.id === current?.id;
					const last = index === steps.length - 1;

					return (
						<li key={ step.id } className="relative flex gap-4">
							{ /* The rail: a marker per step joined by a line,
							     so the list reads as a sequence rather than
							     five unrelated tasks. */ }
							<div className="flex flex-col items-center">
								<Marker
									done={ step.done }
									current={ isCurrent }
									index={ index + 1 }
								/>
								{ ! last ? (
									<span
										aria-hidden="true"
										className={ `w-0.5 flex-1 ${
											step.done
												? 'bg-accent-200'
												: 'bg-surface-200'
										}` }
									/>
								) : null }
							</div>

							<div
								className={ `min-w-0 flex-1 ${
									last ? '' : 'pb-5'
								}` }
							>
								<p
									className={ `m-0 flex min-h-7 flex-wrap items-center gap-x-2 gap-y-1 py-0.5 text-sm font-semibold leading-snug ${
										step.done
											? 'text-ink-500'
											: 'text-ink-900'
									}` }
								>
									{ COPY[ step.id ].title }
									{ step.optional ? (
										<span className="prwc-badge prwc-badge-neutral">
											Optional
										</span>
									) : null }
								</p>

								{ /* Only the step to do next is opened up.
								     Five expanded steps is a wall of text;
								     one is an instruction. */ }
								{ isCurrent ? (
									<div className="mt-1">
										<p className="m-0 max-w-lg text-[13px] leading-relaxed text-ink-500">
											{ COPY[ step.id ].detail }
										</p>
										<div className="mt-3 flex flex-wrap items-center gap-3">
											<StepAction
												id={ step.id }
												connections={ connections }
												gatewaySettingsUrl={
													gatewaySettingsUrl
												}
												{ ...actions }
											/>
										</div>
									</div>
								) : null }
							</div>
						</li>
					);
				} ) }
			</ol>
		</section>
	);
}

function Marker( {
	done,
	current,
	index,
}: {
	done: boolean;
	current: boolean;
	index: number;
} ) {
	if ( done ) {
		return (
			<span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-accent-500 text-white">
				<Icon icon={ check as never } size={ 20 } />
				<span className="sr-only">Done:</span>
			</span>
		);
	}

	return (
		<span
			className={ `flex h-7 w-7 shrink-0 items-center justify-center rounded-full border-2 text-[12px] font-semibold ${
				current
					? 'border-accent-500 bg-accent-50 text-accent-700'
					: 'border-surface-300 bg-surface-0 text-ink-500'
			}` }
		>
			{ index }
		</span>
	);
}

/**
 * The one button that does the step, pointed at the exact form it needs.
 *
 * @param root0
 * @param root0.id
 * @param root0.connections
 * @param root0.gatewaySettingsUrl
 * @param root0.onAddAccount
 * @param root0.onAddKeys
 * @param root0.onEditAccount
 * @param root0.onAddRule
 * @param root0.onSimulate
 */
function StepAction( {
	id,
	connections,
	gatewaySettingsUrl,
	onAddAccount,
	onAddKeys,
	onEditAccount,
	onAddRule,
	onSimulate,
}: GuideActions & {
	id: StepId;
	connections: Connection[];
	gatewaySettingsUrl: string;
} ) {
	switch ( id ) {
		case 'account':
			return (
				<Button variant="primary" onClick={ onAddAccount }>
					Add account
				</Button>
			);

		case 'keys': {
			// The account most likely to be the one just added: enabled and
			// still without keys. Falls back to the first account so the
			// button always leads somewhere.
			const target =
				connections.find(
					( connection ) =>
						connection.enabled && ! connection.has_credentials
				) ?? connections[ 0 ];

			return target ? (
				<Button
					variant="primary"
					onClick={ () => onAddKeys( target.uuid ) }
				>
					{ `Add keys to “${ target.label || 'untitled' }”` }
				</Button>
			) : null;
		}

		case 'route': {
			const usable = connections.find(
				( connection ) =>
					connection.enabled && connection.has_credentials
			);

			return (
				<>
					{ usable ? (
						<Button
							variant="primary"
							onClick={ () => onEditAccount( usable.uuid ) }
						>
							Choose a default account
						</Button>
					) : null }
					<Button
						variant={ usable ? 'secondary' : 'primary' }
						onClick={ onAddRule }
					>
						Add a rule
					</Button>
				</>
			);
		}

		case 'simulate':
			return (
				<Button variant="primary" onClick={ onSimulate }>
					Open the simulator
				</Button>
			);

		case 'checkout':
			// A real link: this leaves the app for WooCommerce's own settings
			// screen, and the browser should treat it as navigation.
			return (
				<a
					href={ gatewaySettingsUrl }
					className="prwc-btn prwc-btn-primary inline-flex items-center gap-1.5 text-white no-underline hover:text-white focus:text-white"
				>
					Open payment settings
					<Icon icon={ external as never } size={ 16 } />
				</a>
			);
	}
}
