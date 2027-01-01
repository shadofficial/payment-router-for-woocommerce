/**
 * The admin application.
 *
 * Routes on the URL hash, so a rule you are editing can be linked to, a
 * refresh keeps you in place, and the back button means what it looks like it
 * means. Tab state in a component gave none of those.
 *
 * Server state is held here and reloaded after every write rather than being
 * patched locally. Writes here change where money goes, and a list that looks
 * right because the client guessed what the server did is the wrong kind of
 * wrong. The data is small and the request is cheap.
 *
 * The shell is a light panel that borrows wp-admin's own palette -- its
 * grays, and the live admin colour scheme for the accent -- so this screen
 * reads as part of WooCommerce rather than as something embedded in it. An
 * earlier version was a dark panel, which stood out for the wrong reasons.
 *
 * The screen owns its page, so it draws its own header rather than deferring
 * to one WooCommerce would have supplied.
 *
 * It also hosts other people's sections. An add-on registers one through
 * assets/admin/src/extend.ts and gets a tab here, on this router, inside this
 * panel -- see that file for why that is worth the seam.
 *
 * Note that assets/admin/src/style.css imports Tailwind unlayered and marked
 * important. That is load-bearing, not sloppiness: see the comment there.
 */

import { useCallback, useEffect, useMemo, useState } from 'react';
import type {
	AdminSettings,
	ConditionDefinition,
	Connection,
	GatewayOption,
	GatewayRule,
	Provider,
	Rule,
	SimulationResult,
} from '@/types';
import { Api, ApiError } from '@/api';
import type { Route } from '@/router';
import { linkProps, navigate, useRoute } from '@/router';
import { useSections } from '@/extend';
import type { AdminSection, HostSection, SectionContext } from '@/extend';
import { SectionBoundary } from './components/SectionBoundary';
import { ConnectionsPanel } from './components/ConnectionsPanel';
import type { AccountIntent } from './components/ConnectionsPanel';
import { markSimulated } from './lib/setup-steps';
import { SetupNotice } from './components/SetupNotice';
import { HomePage } from './pages/HomePage';
import { RulesPage } from './pages/RulesPage';
import { RuleEditPage } from './pages/RuleEditPage';
import { SimulatorPage } from './pages/SimulatorPage';
import { PaymentMethodsPage } from './pages/PaymentMethodsPage';
import { ToastProvider, useToast } from './components/ui/toast';
import { PageSkeleton } from './components/ui/skeleton';
import { TabBar } from './components/ui/tab-bar';
import type { TabItem } from './components/ui/tab-bar';
import { Icon, shuffle } from '@wordpress/icons';

interface Props {
	settings: AdminSettings;
}

const emptyRule: Rule = {
	uuid: '',
	label: '',
	position: 0,
	enabled: true,
	connection_uuid: '',
	match_type: 'all',
	conditions: [],
};

export function App( props: Props ) {
	return (
		<ToastProvider>
			<Screen { ...props } />
		</ToastProvider>
	);
}

function Screen( { settings }: Props ) {
	const [ api ] = useState( () => new Api( settings ) );
	const route = useRoute();
	const sections = useSections();

	const [ connections, setConnections ] = useState< Connection[] >( [] );
	const [ rules, setRules ] = useState< Rule[] >( [] );
	const [ conditions, setConditions ] = useState< ConditionDefinition[] >(
		[]
	);
	const [ providers, setProviders ] = useState< Provider[] >( [] );
	const [ gatewayRules, setGatewayRules ] = useState< GatewayRule[] >( [] );
	const [ gateways, setGateways ] = useState< GatewayOption[] >( [] );
	const [ loading, setLoading ] = useState( true );
	// Only the first-load failure is kept in state. Everything else is a
	// toast: transient feedback about an action, not standing state.
	const [ error, setError ] = useState< string | null >( null );
	const toast = useToast();

	// Which condition a template asked to start from. Held here rather than
	// in the URL because it describes an unsaved draft, not a location: a
	// refresh should land on the empty editor, not silently re-seed it.
	const [ seed, setSeed ] = useState< string | undefined >( undefined );

	// Which form the Accounts screen should open on arrival. Like the seed,
	// a draft intention rather than a location, so it is not put in the URL.
	const [ accountIntent, setAccountIntent ] =
		useState< AccountIntent | null >( null );
	const clearAccountIntent = useCallback(
		() => setAccountIntent( null ),
		[]
	);

	// Stable, so the picker's effect loads once per account and mode rather
	// than on every render of this component.
	const paymentMethods = useMemo(
		() => ( {
			load: ( uuid: string, mode: 'test' | 'live' ) =>
				api.paymentMethods( uuid, mode ),
			choose: ( uuid: string, mode: 'test' | 'live', choice: string ) =>
				api.choosePaymentMethods( uuid, mode, choice ),
		} ),
		[ api ]
	);

	const openAccounts = ( intent: AccountIntent ) => {
		setAccountIntent( intent );
		navigate( { name: 'accounts' } );
	};

	const reload = useCallback( async () => {
		const [
			nextConnections,
			nextRules,
			nextConditions,
			nextProviders,
			nextGatewayRules,
		] = await Promise.all( [
			api.listConnections(),
			api.listRules(),
			api.listConditions(),
			api.listProviders(),
			api.listGatewayRules(),
		] );

		setConnections( nextConnections );
		setRules( nextRules );
		setConditions( nextConditions );
		setProviders( nextProviders );
		setGatewayRules( nextGatewayRules.rules );
		setGateways( nextGatewayRules.gateways );
	}, [ api ] );

	useEffect( () => {
		void ( async () => {
			try {
				await reload();
			} catch ( caught ) {
				setError( describe( caught ) );
			} finally {
				setLoading( false );
			}
		} )();
	}, [ reload ] );

	/**
	 * Run a write, refresh from the server, and report what happened.
	 *
	 * Errors are surfaced, never swallowed: a failed save that looks like a
	 * successful one leaves the merchant believing money is routed somewhere
	 * it is not.
	 *
	 * @param action Work to perform.
	 * @param done   Message on success.
	 * @param after  Where to go afterwards, if anywhere.
	 */
	/**
	 * Returns what the action returned, or null if it failed.
	 *
	 * The result is handed back so a caller can continue with the thing it
	 * just created -- adding an account and then entering its keys needs the
	 * uuid the server assigned, and finding it by searching the reloaded
	 * list for a matching label would break on two accounts named the same.
	 * @param action
	 * @param done
	 * @param after
	 */
	const perform = async < T, >(
		action: () => Promise< T >,
		done: string,
		after?: () => void
	): Promise< T | null > => {
		try {
			const result = await action();

			await reload();
			toast.success( done );

			if ( after ) {
				after();
			}

			return result;
		} catch ( caught ) {
			toast.error( describe( caught ) );

			return null;
		}
	};

	const simulate = async (
		payload: Record< string, unknown >
	): Promise< SimulationResult > => {
		try {
			const result = await api.simulate( payload );

			// For the setup guide's optional step. Not being able to store
			// it only means the guide keeps offering the simulator.
			markSimulated();

			return result;
		} catch ( caught ) {
			toast.error( describe( caught ) );
			throw caught;
		}
	};

	/*
	 * What an add-on's section is handed.
	 *
	 * Memoised on the things it actually carries, because a section is free
	 * to use this as an effect dependency -- and one that changed identity
	 * on every render of this component would turn such an effect into a
	 * refetch loop. `toast` is stable; `reload` is a useCallback.
	 */
	const context = useMemo< SectionContext >(
		() => ( {
			connections,
			storeCurrency: settings.storeCurrency,
			storeCountry: settings.storeCountry,
			notify: {
				success: ( message: string ) => toast.success( message ),
				error: ( message: string ) => toast.error( message ),
			},
			refresh: reload,
			goTo: ( target: HostSection ) => navigate( hostRoute( target ) ),
		} ),
		[
			connections,
			settings.storeCurrency,
			settings.storeCountry,
			toast,
			reload,
		]
	);

	const activeSection: AdminSection | null =
		route.name === 'section'
			? sections.find( ( entry ) => entry.id === route.id ) ?? null
			: null;

	const editingRule = useMemo( () => {
		if ( route.name === 'rule-new' ) {
			return {
				...emptyRule,
				position: rules.length,
				conditions:
					seed === undefined
						? []
						: [ { condition_id: seed, value: {} } ],
			};
		}

		if ( route.name === 'rule-edit' ) {
			return rules.find( ( rule ) => rule.uuid === route.uuid ) ?? null;
		}

		return null;
	}, [ route, rules, seed ] );

	if ( loading ) {
		return (
			<div className="prwc-admin">
				{ /* The section comes from the URL, which is known before any
				     data is. Hardcoding "home" here highlighted the wrong tab
				     for anyone opening Rules or Accounts directly, and then
				     corrected itself once the fetch landed. */ }
				<Shell
					section={ sectionFor( route ) }
					sections={ sections }
					chromeOnly
				>
					<PageSkeleton section={ sectionFor( route ) } />
				</Shell>
			</div>
		);
	}

	const section = sectionFor( route );
	return (
		<div className="prwc-admin">
			<Shell section={ section } sections={ sections }>
				{ /* Kept inline rather than toasted: this is the screen
				     failing to load, which is a standing condition, not
				     feedback on something the reader just did. */ }
				{ error ? (
					<p
						role="alert"
						className="mb-4 rounded-xl border border-danger-500/30 bg-danger-50 px-4 py-3 text-[13px] text-danger-700"
					>
						{ error }
					</p>
				) : null }

				{ /* Not on Home, where the setup guide says it, and not on
				     Accounts, where each card carries its own diagnosis and
				     the banner only repeated it above the form being filled
				     in. */ }
				{ route.name === 'home' || route.name === 'accounts' ? null : (
					<SetupNotice
						connections={ connections }
						rules={ rules }
						storeCurrency={ settings.storeCurrency }
						storeCountry={ settings.storeCountry }
						onGoToConnections={ () =>
							navigate( { name: 'accounts' } )
						}
					/>
				) }

				{ route.name === 'home' ? (
					<HomePage
						userName={ settings.userName }
						docsUrl={ settings.docsUrl }
						extensions={ settings.extensions }
						connections={ connections }
						rules={ rules }
						storeCurrency={ settings.storeCurrency }
						storeCountry={ settings.storeCountry }
						gateway={ settings.gateway }
						reviewPrompt={ settings.reviewPrompt }
						onReviewAnswer={ ( answer ) =>
							api.answerReviewPrompt( answer )
						}
						onAddRule={ () => {
							setSeed( undefined );
							navigate( { name: 'rule-new' } );
						} }
						onGoTo={ ( target ) => navigate( { name: target } ) }
						onAddAccount={ () => openAccounts( { kind: 'add' } ) }
						onAddKeys={ ( uuid ) =>
							openAccounts( { kind: 'credentials', uuid } )
						}
						onEditAccount={ ( uuid ) =>
							openAccounts( { kind: 'edit', uuid } )
						}
					/>
				) : null }

				{ route.name === 'rules' ? (
					<RulesPage
						rules={ rules }
						connections={ connections }
						conditions={ conditions }
						categories={ settings.categories }
						onNew={ ( conditionId ) => {
							setSeed( conditionId );
							navigate( { name: 'rule-new' } );
						} }
						onDuplicate={ ( rule ) =>
							perform(
								() =>
									api.createRule( {
										...rule,
										uuid: '',
										label: `${ rule.label } (copy)`,
										position: rules.length,
									} ),
								'Rule duplicated.'
							)
						}
						onEdit={ ( uuid ) =>
							navigate( { name: 'rule-edit', uuid } )
						}
						onDelete={ ( uuid ) =>
							perform(
								() => api.deleteRule( uuid ),
								'Rule deleted.'
							)
						}
						onReorder={ ( order ) =>
							perform(
								() => api.reorderRules( order ),
								'Order updated.'
							)
						}
						onToggle={ ( rule ) =>
							perform(
								() =>
									api.updateRule( rule.uuid, {
										...rule,
										enabled: ! rule.enabled,
									} ),
								rule.enabled
									? 'Rule disabled.'
									: 'Rule enabled.'
							)
						}
					/>
				) : null }

				{ ( route.name === 'rule-new' || route.name === 'rule-edit' ) &&
				editingRule ? (
					<RuleEditPage
						rule={ editingRule }
						connections={ connections }
						conditions={ conditions }
						storeCurrency={ settings.storeCurrency }
						countries={ settings.countries }
						currencies={ settings.currencies }
						categories={ settings.categories }
						isNew={ route.name === 'rule-new' }
						onSave={ ( rule ) =>
							perform(
								() =>
									rule.uuid === ''
										? api.createRule( rule )
										: api.updateRule( rule.uuid, rule ),
								'Rule saved.',
								() => navigate( { name: 'rules' } )
							)
						}
						onCancel={ () => navigate( { name: 'rules' } ) }
						onSimulate={ simulate }
					/>
				) : null }

				{ route.name === 'rule-edit' && ! editingRule ? (
					<div>
						<p className="text-sm text-ink-700">
							That rule no longer exists.{ ' ' }
							<a
								{ ...linkProps( { name: 'rules' } ) }
								className="text-accent-600 underline"
							>
								Back to rules
							</a>
						</p>
					</div>
				) : null }

				{ section === 'accounts' ? (
					<ConnectionsPanel
						connections={ connections }
						credentialKey={ settings.credentialKey }
						providers={ providers }
						extensions={ settings.extensions }
						storeCurrency={ settings.storeCurrency }
						storeCountry={ settings.storeCountry }
						countries={ settings.countries }
						currencies={ settings.currencies }
						onSave={ ( connection ) =>
							perform(
								() =>
									connection.uuid === ''
										? api.createConnection( connection )
										: api.updateConnection(
												connection.uuid,
												connection
										  ),
								'Account saved.'
							)
						}
						onDelete={ ( uuid ) =>
							perform(
								() => api.deleteConnection( uuid ),
								'Account deleted.'
							)
						}
						onStoreCredentials={ (
							uuid,
							secrets,
							publicConfig,
							mode
						) =>
							perform(
								() =>
									api.storeCredentials(
										uuid,
										secrets,
										publicConfig,
										mode
									),
								'Credentials stored.'
							)
						}
						onForgetCredentials={ ( uuid ) =>
							perform(
								() => api.forgetCredentials( uuid ),
								'Credentials erased.'
							)
						}
						paymentMethods={ paymentMethods }
						intent={ accountIntent }
						onIntentHandled={ clearAccountIntent }
						onRefreshIdentity={ ( uuid ) =>
							perform(
								() => api.refreshIdentity( uuid ),
								'Account details checked.'
							)
						}
					/>
				) : null }

				{ route.name === 'methods' ? (
					<PaymentMethodsPage
						rules={ gatewayRules }
						gateways={ gateways }
						conditions={ conditions }
						storeCurrency={ settings.storeCurrency }
						countries={ settings.countries }
						currencies={ settings.currencies }
						categories={ settings.categories }
						onSave={ ( next ) =>
							perform(
								() => api.saveGatewayRules( next ),
								'Payment method rules saved.'
							)
						}
					/>
				) : null }

				{ route.name === 'simulator' ? (
					<SimulatorPage
						connections={ connections }
						gateways={ gateways }
						storeCurrency={ settings.storeCurrency }
						storeCountry={ settings.storeCountry }
						countries={ settings.countries }
						currencies={ settings.currencies }
						categories={ settings.categories }
						onSimulate={ simulate }
					/>
				) : null }
				{ route.name === 'section' ? (
					<AddOnSection
						section={ activeSection }
						context={ context }
					/>
				) : null }
			</Shell>
		</div>
	);
}

/**
 * An add-on's section, or an explanation of its absence.
 *
 * Absence is a real state, not a bug: the merchant may have bookmarked the
 * tab and then deactivated the add-on, or be loading a page whose add-on
 * script failed. Either way the honest answer is that this section is not
 * here, with a way out -- not a silent bounce to the landing page, which
 * looks like the link was wrong.
 *
 * @param root0
 * @param root0.section The registered section, or null.
 * @param root0.context What to render it with.
 */
function AddOnSection( {
	section,
	context,
}: {
	section: AdminSection | null;
	context: SectionContext;
} ) {
	if ( ! section ) {
		return (
			<p className="text-sm text-ink-700">
				That section is not available. The add-on that provided it may
				have been deactivated.{ ' ' }
				<a
					{ ...linkProps( { name: 'home' } ) }
					className="text-accent-600 underline"
				>
					Back to Home
				</a>
			</p>
		);
	}

	return (
		<SectionBoundary label={ section.label }>
			{ section.render( context ) }
		</SectionBoundary>
	);
}

/**
 * A host section as a route.
 *
 * The switch rather than `{ name: target }`: Route is a discriminated union
 * and a widened `name` is not assignable to it. Written out, the compiler
 * also checks this stays exhaustive if HostSection grows.
 *
 * @param section Where to go.
 */
function hostRoute( section: HostSection ): Route {
	switch ( section ) {
		case 'home':
			return { name: 'home' };
		case 'rules':
			return { name: 'rules' };
		case 'methods':
			return { name: 'methods' };
		case 'accounts':
			return { name: 'accounts' };
		case 'simulator':
			return { name: 'simulator' };
	}
}

interface ShellProps {
	section: string;
	/** Add-on sections, appended to the tab row. */
	sections: readonly AdminSection[];
	chromeOnly?: boolean;
	children: React.ReactNode;
}

/**
 * The section tabs.
 *
 * Each carries a real href so a tab can be opened in a new tab, copied or
 * bookmarked, plus an onClick that keeps an ordinary click inside the page.
 * Without the handler every tab would reload WordPress and re-fetch rules
 * and accounts this screen already has.
 * @param sections
 */
function tabsFor( sections: readonly AdminSection[] ): TabItem[] {
	return [
		{ id: 'home', label: 'Home', ...linkProps( { name: 'home' } ) },
		{ id: 'rules', label: 'Rules', ...linkProps( { name: 'rules' } ) },
		{
			id: 'methods',
			label: 'Payment methods',
			...linkProps( { name: 'methods' } ),
		},
		{
			id: 'accounts',
			label: 'Accounts',
			...linkProps( { name: 'accounts' } ),
		},
		{
			id: 'simulator',
			label: 'Simulator',
			...linkProps( { name: 'simulator' } ),
		},
		/*
		 * Add-ons last, in registration order.
		 *
		 * After the host's own tabs rather than mixed in: the first four are
		 * the same on every install, and a merchant following a support
		 * article should not find Rules in a different place because a
		 * plugin is active. Order within the group is whatever order the
		 * scripts loaded, which is the add-on authors' business, not ours.
		 */
		...sections.map( ( section ) => ( {
			id: section.id,
			label: section.label,
			...linkProps( { name: 'section' as const, id: section.id } ),
		} ) ),
	];
}

/**
 * The panel: header, tabs, and whatever the route renders inside.
 *
 * @param root0
 * @param root0.section
 * @param root0.chromeOnly
 * @param root0.children
 */
/*
 * The panel is capped and centred rather than filling the browser.
 *
 * Unbounded it ran the full width of the window, which put "Add rule" the
 * better part of a metre from the heading it belongs to, wrapped body text at
 * half width with the rest of the row empty, and left the tab row with its
 * tabs and its status pill at opposite ends of the screen. A settings screen
 * reads at a column width; a spreadsheet does not.
 */
function Shell( {
	section,
	sections,
	chromeOnly = false,
	children,
}: ShellProps ) {
	void chromeOnly;

	return (
		/*
		 * No `-ml-5` here, and that matters.
		 *
		 * It was pulling the panel back over `.wrap`'s padding from when this
		 * filled the width. Alongside `mx-auto` the two fight: mx-auto sets
		 * `margin-inline: auto`, then `-ml-5` overrides margin-left only --
		 * so the left margin became -20px while the right stayed auto, and
		 * every pixel of slack collected on the right. The panel looked
		 * shoved into the left edge because it was.
		 */
		<div className="mx-auto mt-4 w-full max-w-7xl overflow-hidden rounded-2xl border border-surface-200 bg-surface-50 shadow-sm">
			{
				<div className="border-b border-surface-200 bg-surface-0 px-5 py-4">
					<div className="flex items-center justify-between gap-4">
						<div className="flex items-center gap-3">
							<span className="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-accent-500 to-accent-700 text-white shadow-[0_2px_8px_0_rgba(108,50,232,0.35)]">
								<Icon icon={ shuffle as never } size={ 20 } />
							</span>
							<div>
								<h1 className="m-0 p-0 text-base font-semibold leading-tight text-ink-900">
									Payment Router
								</h1>
								<p className="m-0 text-xs text-ink-500">
									Route each payment to the right account
								</p>
							</div>
						</div>
					</div>
				</div>
			}

			<TabBar
				tabs={ tabsFor( sections ) }
				active={ section }
				trailing={ null }
			/>

			<div className="p-5 sm:p-6">{ children }</div>
		</div>
	);
}

/**
 * Which tab should look active for a given route.
 *
 * Editing a rule is still the Rules section, so the tab does not jump away
 * while you are working inside it.
 *
 * @param route Current route.
 * @return Section id.
 */
function sectionFor( route: Route ): string {
	// An add-on's tab is its own id, registered or not. Highlighting nothing
	// while the add-on's script is still loading would make the tab appear,
	// then light up a moment later.
	if ( route.name === 'section' ) {
		return route.id;
	}

	if ( 'home' === route.name ) {
		return 'home';
	}

	if ( route.name.startsWith( 'rule' ) ) {
		return 'rules';
	}

	if ( route.name.startsWith( 'account' ) ) {
		return 'accounts';
	}

	if ( route.name === 'methods' ) {
		return 'methods';
	}

	return 'simulator';
}

function describe( caught: unknown ): string {
	if ( caught instanceof ApiError ) {
		return caught.message;
	}

	if ( caught instanceof Error ) {
		return caught.message;
	}

	return 'Something went wrong.';
}
