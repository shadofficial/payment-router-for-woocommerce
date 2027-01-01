/**
 * The landing screen.
 *
 * Exists for two reasons that happen to want the same layout. The first is
 * that opening straight onto the Rules table answers a question nobody asked
 * yet -- a merchant arriving here wants to know whether routing is working,
 * not to edit rule three. The second is that there is nowhere to mention the
 * rest of the range without putting an advert in the middle of a payment
 * screen, which is how merchants learn to scroll past the warnings too.
 *
 * So: status and next steps on the left, where the eye starts; the range on
 * the right, where it is available without being in the way.
 *
 * Nothing here is hardcoded marketing. The list comes from the
 * prwc_promoted_extensions filter via PRWC\Admin\PromotedExtensions, so adding
 * one is a PHP callback rather than a change to this bundle.
 */

import type {
	AdminSettings,
	Connection,
	PromotedExtension,
	ReviewAnswer,
	Rule,
} from '@/types';
import { problemsWith } from '@/lib/setup-problems';
import { hasSimulated, setupComplete, setupSteps } from '@/lib/setup-steps';
import { SetupGuide } from '@/components/SetupGuide';
import { ReviewPrompt } from '@/components/ReviewPrompt';
import { Button } from '@/components/ui/button';
import { Icon, external, plus, shuffle, tool } from '@wordpress/icons';

interface Props {
	userName: string;
	docsUrl: string;
	extensions: PromotedExtension[];
	connections: Connection[];
	rules: Rule[];
	storeCurrency: string;
	storeCountry: string;
	gateway: AdminSettings[ 'gateway' ];
	reviewPrompt: AdminSettings[ 'reviewPrompt' ];
	onReviewAnswer: ( answer: ReviewAnswer ) => Promise< unknown >;
	onAddRule: () => void;
	onGoTo: ( section: 'rules' | 'accounts' | 'simulator' ) => void;
	onAddAccount: () => void;
	onAddKeys: ( uuid: string ) => void;
	onEditAccount: ( uuid: string ) => void;
}

export function HomePage( {
	userName,
	docsUrl,
	extensions,
	connections,
	rules,
	storeCurrency,
	storeCountry,
	gateway,
	reviewPrompt,
	onReviewAnswer,
	onAddRule,
	onGoTo,
	onAddAccount,
	onAddKeys,
	onEditAccount,
}: Props ) {
	const steps = setupSteps(
		connections,
		rules,
		gateway.enabled,
		hasSimulated()
	);
	const guiding = ! setupComplete( steps );

	// While the guide is showing, the problems it already walks through as
	// steps are left out here, so nothing is said twice.
	const problems = problemsWith(
		connections,
		rules,
		storeCurrency,
		storeCountry
	).filter( ( problem ) => ! guiding || problem.step === undefined );

	const blocking = problems.filter(
		( problem ) => problem.severity === 'error'
	).length;

	return (
		<div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
			<div className="space-y-5">
				{ /* Never while something needs fixing: a merchant with a
				     problem to solve should not be asked for a rating. */ }
				{ reviewPrompt.show && blocking === 0 && ! guiding ? (
					<ReviewPrompt
						url={ reviewPrompt.url }
						onAnswer={ onReviewAnswer }
					/>
				) : null }

				<section className="prwc-card p-6 sm:p-8">
					{ userName !== '' ? (
						<p className="m-0 text-sm text-ink-500">
							Hello { userName }
						</p>
					) : null }

					<div className="mt-1 flex flex-wrap items-center gap-3">
						<h2 className="m-0 text-2xl font-semibold tracking-tight text-ink-900">
							Payment Router
						</h2>
						<span
							className={ `prwc-badge ${ statusBadge(
								blocking,
								guiding
							) }` }
						>
							{ blocking === 0 && ! guiding
								? 'Routing'
								: 'Needs setup' }
						</span>
					</div>

					<p className="mt-3 max-w-xl text-sm leading-relaxed text-ink-500">
						Every payment your store takes is sent to the account
						your rules select — by currency, country, order value or
						product category — and refunds go back to whichever
						account was charged.
					</p>

					<div className="mt-6 flex flex-wrap items-center gap-3">
						{ /* While setting up, the guide below carries the
						     next action; a second primary button here would
						     compete with it. */ }
						{ guiding ? null : (
							<Button
								variant="primary"
								icon={ plus }
								onClick={ onAddRule }
							>
								Add a rule
							</Button>
						) }
						<a
							href={ docsUrl }
							target="_blank"
							rel="noreferrer"
							className="inline-flex items-center gap-1.5 text-sm font-medium text-accent-700 hover:text-accent-600"
						>
							Read the guide
							<Icon icon={ external as never } size={ 16 } />
						</a>
					</div>
				</section>

				{ guiding ? (
					<SetupGuide
						steps={ steps }
						connections={ connections }
						gatewaySettingsUrl={ gateway.settingsUrl }
						onAddAccount={ onAddAccount }
						onAddKeys={ onAddKeys }
						onEditAccount={ onEditAccount }
						onAddRule={ onAddRule }
						onSimulate={ () => onGoTo( 'simulator' ) }
					/>
				) : null }

				{ /* The setup verdict, stated here rather than only as a
				     banner above a table the merchant has not asked for.
				     During setup it only appears for problems the guide
				     does not already cover. */ }
				{ guiding && problems.length === 0 ? null : (
					<section className="prwc-card p-6">
						<h3 className="m-0 text-base font-semibold text-ink-900">
							{ problems.length === 0
								? 'Everything is ready'
								: 'Before this can take payments' }
						</h3>

						{ problems.length === 0 ? (
							<p className="mt-2 text-sm leading-relaxed text-ink-500">
								Carts route to one of your accounts, and
								anything no rule matches goes to the default.
							</p>
						) : (
							<ul className="mt-3 list-none space-y-2 p-0">
								{ problems.map( ( problem ) => (
									<li
										key={ problem.text }
										className="flex items-start gap-2.5 text-sm leading-relaxed text-ink-700"
									>
										<span
											aria-hidden="true"
											className={ `mt-[7px] h-1.5 w-1.5 shrink-0 rounded-full ${
												problem.severity === 'error'
													? 'bg-danger-500'
													: 'bg-warning-500'
											}` }
										/>
										{ problem.text }
									</li>
								) ) }
							</ul>
						) }
					</section>
				) }

				<section className="prwc-card p-6">
					<h3 className="m-0 text-base font-semibold text-ink-900">
						Where to go next
					</h3>

					<div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
						{ (
							[
								{
									id: 'rules',
									icon: shuffle,
									title: 'Rules',
									detail: `${ rules.length } configured`,
								},
								{
									id: 'accounts',
									icon: plus,
									title: 'Accounts',
									detail: `${ connections.length } connected`,
								},
								{
									id: 'simulator',
									icon: tool,
									title: 'Simulator',
									detail: 'Test a cart',
								},
							] as const
						 ).map( ( card ) => (
							<button
								key={ card.id }
								type="button"
								onClick={ () => onGoTo( card.id ) }
								className="flex cursor-pointer flex-col gap-2 rounded-xl border border-surface-200 bg-surface-0 p-4 text-left transition-colors hover:border-accent-200 hover:bg-accent-50"
							>
								<span className="prwc-icon-tile">
									<Icon
										icon={ card.icon as never }
										size={ 20 }
									/>
								</span>
								<span className="text-sm font-semibold text-ink-900">
									{ card.title }
								</span>
								<span className="text-xs text-ink-500">
									{ card.detail }
								</span>
							</button>
						) ) }
					</div>
				</section>
			</div>

			<ExtensionsSidebar extensions={ extensions } />
		</div>
	);
}

/**
 * The status badge's colour: red for something blocking payments, amber
 * while setup is unfinished, green once it is routing.
 *
 * @param blocking How many blocking problems there are.
 * @param guiding  Whether the setup guide is still showing.
 */
function statusBadge( blocking: number, guiding: boolean ): string {
	if ( blocking > 0 ) {
		return 'prwc-badge-danger';
	}

	return guiding ? 'prwc-badge-warning' : 'prwc-badge-success';
}

/**
 * The range, offered rather than advertised.
 *
 * Each entry describes what it does for routing instead of selling it. An
 * extension already installed says so and stops being a link, because
 * offering someone something they have is how a promo panel loses the little
 * credibility it has.
 * @param root0
 * @param root0.extensions
 */
function ExtensionsSidebar( {
	extensions,
}: {
	extensions: PromotedExtension[];
} ) {
	if ( extensions.length === 0 ) {
		return null;
	}

	return (
		<aside className="space-y-5">
			<section className="prwc-card overflow-hidden">
				<div className="bg-gradient-to-br from-accent-600 to-accent-700 px-6 py-7 text-center">
					<span className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-white/15 text-white">
						<Icon icon={ shuffle as never } size={ 24 } />
					</span>
					<h3 className="m-0 mt-3 text-lg font-semibold text-white">
						Route more, everywhere
					</h3>
					<p className="m-0 mt-2 text-[13px] leading-relaxed text-white/80">
						Add providers and conditions without changing how your
						rules work.
					</p>
				</div>

				<ul className="list-none space-y-1 p-3">
					{ extensions.map( ( extension ) => (
						<li key={ extension.id }>
							<ExtensionRow extension={ extension } />
						</li>
					) ) }
				</ul>
			</section>
		</aside>
	);
}

function ExtensionRow( { extension }: { extension: PromotedExtension } ) {
	let badge = null;

	if ( extension.active ) {
		badge = (
			<span className="prwc-badge prwc-badge-success">Installed</span>
		);
	} else if ( extension.badge !== '' ) {
		badge = (
			<span className="prwc-badge prwc-badge-neutral">
				{ extension.badge }
			</span>
		);
	}

	const body = (
		<>
			<span className="flex items-center gap-2">
				<span className="text-sm font-semibold text-ink-900">
					{ extension.title }
				</span>
				{ badge }
			</span>
			{ extension.description !== '' ? (
				<span className="mt-1 block text-xs leading-relaxed text-ink-500">
					{ extension.description }
				</span>
			) : null }
		</>
	);

	if ( extension.active ) {
		return <span className="block rounded-xl p-3">{ body }</span>;
	}

	return (
		<a
			href={ extension.url }
			target="_blank"
			rel="noreferrer"
			className="block rounded-xl p-3 transition-colors hover:bg-accent-50"
		>
			{ body }
		</a>
	);
}
