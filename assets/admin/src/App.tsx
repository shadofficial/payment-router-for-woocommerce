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
 * Note that assets/admin/src/style.css imports Tailwind unlayered and marked
 * important. That is load-bearing, not sloppiness: see the comment there.
 */

import { useCallback, useEffect, useMemo, useState } from 'react';
import type {
	AdminSettings,
	ConditionDefinition,
	Connection,
	Provider,
	Rule,
	SimulationResult,
} from '@/types';
import { Api, ApiError } from '@/api';
import { linkProps, navigate, useRoute } from '@/router';
import { ConnectionsPanel } from './components/ConnectionsPanel';
import { SetupNotice } from './components/SetupNotice';
import { HomePage } from './pages/HomePage';
import { RulesPage } from './pages/RulesPage';
import { RuleEditPage } from './pages/RuleEditPage';
import { SimulatorPage } from './pages/SimulatorPage';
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

	const [ connections, setConnections ] = useState< Connection[] >( [] );
	const [ rules, setRules ] = useState< Rule[] >( [] );
	const [ conditions, setConditions ] = useState< ConditionDefinition[] >(
		[]
	);
	const [ providers, setProviders ] = useState< Provider[] >( [] );
	const [ loading, setLoading ] = useState( true );
	// Only the first-load failure is kept in state. Everything else is a
	// toast: transient feedback about an action, not standing state.
	const [ error, setError ] = useState< string | null >( null );
	const toast = useToast();

	// Which condition a template asked to start from. Held here rather than
	// in the URL because it describes an unsaved draft, not a location: a
	// refresh should land on the empty editor, not silently re-seed it.
	const [ seed, setSeed ] = useState< string | undefined >( undefined );

	const reload = useCallback( async () => {
		const [ nextConnections, nextRules, nextConditions, nextProviders ] =
			await Promise.all( [
				api.listConnections(),
				api.listRules(),
				api.listConditions(),
				api.listProviders(),
			] );

		setConnections( nextConnections );
		setRules( nextRules );
		setConditions( nextConditions );
		setProviders( nextProviders );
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
			return await api.simulate( payload );
		} catch ( caught ) {
			toast.error( describe( caught ) );
			throw caught;
		}
	};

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
			<div className="prwc-admin wrap">
				{ /* The section comes from the URL, which is known before any
				     data is. Hardcoding "home" here highlighted the wrong tab
				     for anyone opening Rules or Accounts directly, and then
				     corrected itself once the fetch landed. */ }
				<Shell section={ sectionFor( route.name ) } chromeOnly>
					<PageSkeleton section={ sectionFor( route.name ) } />
				</Shell>
			</div>
		);
	}

	const section = sectionFor( route.name );
	return (
		<div className="prwc-admin wrap">
			<Shell section={ section }>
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

				{ route.name === 'home' ? null : (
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
						onAddRule={ () => {
							setSeed( undefined );
							navigate( { name: 'rule-new' } );
						} }
						onGoTo={ ( target ) => navigate( { name: target } ) }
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
					/>
				) : null }

				{ route.name === 'simulator' ? (
					<SimulatorPage
						connections={ connections }
						storeCurrency={ settings.storeCurrency }
						storeCountry={ settings.storeCountry }
						countries={ settings.countries }
						currencies={ settings.currencies }
						categories={ settings.categories }
						onSimulate={ simulate }
					/>
				) : null }
			</Shell>
		</div>
	);
}

interface ShellProps {
	section: string;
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
 */
function tabsFor(): TabItem[] {
	return [
		{ id: 'home', label: 'Home', ...linkProps( { name: 'home' } ) },
		{ id: 'rules', label: 'Rules', ...linkProps( { name: 'rules' } ) },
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
function Shell( { section, chromeOnly = false, children }: ShellProps ) {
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

						{ status }
					</div>
				</div>
			}

			<TabBar tabs={ tabsFor() } active={ section } trailing={ null } />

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
 * @param name Current route name.
 * @return Section id.
 */
function sectionFor( name: string ): string {
	if ( 'home' === name ) {
		return 'home';
	}

	if ( name.startsWith( 'rule' ) ) {
		return 'rules';
	}

	if ( name.startsWith( 'account' ) ) {
		return 'accounts';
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
