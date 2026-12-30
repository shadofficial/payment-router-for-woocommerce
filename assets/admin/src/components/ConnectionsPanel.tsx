/**
 * Provider accounts, and the write-only credential form.
 */

import { useEffect, useState } from 'react';
import type {
	Connection,
	CredentialKeyInfo,
	PromotedExtension,
	Provider,
} from '@/types';
import { CredentialsForm } from './CredentialsForm';
import type { PaymentMethodsApi } from './CredentialsForm';
import { CredentialKeyNotice } from './CredentialKeyNotice';
import { ConfirmButton } from './ConfirmButton';
import { ProviderPicker } from './ProviderPicker';
import { CodeSelect } from '@/components/ui/code-select';
import { Button } from '@/components/ui/button';
import { Card, CardBody } from '@/components/ui/card';
import { Input, Toggle } from '@/components/ui/field';
import { Icon, chevronDown, chevronUp, edit, plus } from '@wordpress/icons';
import { credentials as credentialsIcon } from './icons';
import { AccountIdentity } from './AccountIdentity';
import {
	diagnoseConnection,
	diagnoseIdentity,
	worstLevel,
} from '@/lib/diagnostics';

interface Props {
	connections: Connection[];
	credentialKey: CredentialKeyInfo;
	providers: Provider[];
	extensions: PromotedExtension[];
	storeCurrency: string;
	storeCountry: string;
	countries: Record< string, string >;
	currencies: Record< string, string >;
	/** Resolves with the saved account, or null when the save failed. */
	onSave: ( connection: Connection ) => Promise< Connection | null >;
	onDelete: ( uuid: string ) => Promise< unknown >;
	onStoreCredentials: (
		uuid: string,
		secrets: Record< string, string >,
		publicConfig: Record< string, string >,
		mode: 'test' | 'live'
	) => Promise< unknown >;
	onForgetCredentials: ( uuid: string ) => Promise< unknown >;
	onRefreshIdentity: ( uuid: string ) => Promise< unknown >;
	/** Reads and saves each key set's payment methods. */
	paymentMethods?: PaymentMethodsApi;
	/** A form to open on arrival, e.g. from a setup guide step. */
	intent?: AccountIntent | null;
	/** Called once the intent has been acted on, so it is not reapplied. */
	onIntentHandled?: () => void;
}

/**
 * Where another screen wants this one to start: on the add form, or on one
 * account's credentials or settings.
 */
export type AccountIntent =
	| { kind: 'add' }
	| { kind: 'credentials'; uuid: string }
	| { kind: 'edit'; uuid: string };

const emptyConnection: Connection = {
	uuid: '',
	provider_id: '',
	label: '',
	enabled: true,
	is_default: false,
	supported_currencies: [],
	supported_countries: [],
	has_credentials: false,
	// A new account starts in test mode. The safe default: if the merchant
	// never thinks about it, nothing real is charged.
	mode: 'test',
	stored_modes: [],
	public_config: {},
	account_identities: {},
	// Assigned by the server once the connection exists and its provider is
	// known to send webhooks; a new connection has no endpoint yet.
	webhook_url: '',
};

export function ConnectionsPanel( {
	connections,
	credentialKey,
	providers,
	extensions,
	storeCurrency,
	storeCountry,
	countries,
	currencies,
	onSave,
	onDelete,
	onStoreCredentials,
	onForgetCredentials,
	onRefreshIdentity,
	paymentMethods,
	intent,
	onIntentHandled,
}: Props ) {
	const blankAccount = (): Connection => ( {
		...emptyConnection,
		// Preselect the only sensible default rather than opening the form
		// on an empty required field.
		provider_id: providers[ 0 ]?.id ?? '',
		// The first account a store adds is almost always the one
		// everything should fall back to.
		is_default: connections.length === 0,
	} );

	const find = ( uuid: string ) =>
		connections.find( ( connection ) => connection.uuid === uuid ) ?? null;

	// Read once, on arrival. Later changes to the list must not reopen a form
	// the merchant has since closed.
	const [ editing, setEditing ] = useState< Connection | null >( () => {
		if ( intent?.kind === 'add' ) {
			return blankAccount();
		}

		return intent?.kind === 'edit' ? find( intent.uuid ) : null;
	} );
	const [ refreshing, setRefreshing ] = useState< string | null >( null );
	const [ credentialing, setCredentialing ] = useState< Connection | null >(
		() => ( intent?.kind === 'credentials' ? find( intent.uuid ) : null )
	);

	useEffect( () => {
		if ( intent ) {
			onIntentHandled?.();
		}
	}, [ intent, onIntentHandled ] );

	if ( credentialing ) {
		return (
			<div className="space-y-4">
				{ /* Above the fields, not below them: this changes whether
				     someone should type a live key here at all. */ }
				<CredentialKeyNotice info={ credentialKey } />

				<CredentialsForm
					connection={ credentialing }
					provider={ providers.find(
						( candidate ) =>
							candidate.id === credentialing.provider_id
					) }
					onSubmit={ async ( secrets, publicConfig, mode ) => {
						await onStoreCredentials(
							credentialing.uuid,
							secrets,
							publicConfig,
							mode
						);
						setCredentialing( null );
					} }
					onForget={ async () => {
						await onForgetCredentials( credentialing.uuid );
						setCredentialing( null );
					} }
					onCancel={ () => setCredentialing( null ) }
					paymentMethods={ paymentMethods }
				/>
			</div>
		);
	}

	if ( editing ) {
		return (
			<ConnectionForm
				connection={ editing }
				providers={ providers }
				extensions={ extensions }
				storeCurrency={ storeCurrency }
				storeCountry={ storeCountry }
				countries={ countries }
				currencies={ currencies }
				onSubmit={ async ( connection ) => {
					const isNew = connection.uuid === '';
					const saved = await onSave( connection );

					if ( saved === null ) {
						// The save failed and a toast already said so. Stay
						// on the form rather than discarding what was typed.
						return;
					}

					// A new account cannot take a payment until it has keys,
					// and the list gives no sign of that beyond a badge. Go
					// straight to the step that finishes the job rather than
					// returning to a screen where the next action has to be
					// hunted for.
					if ( isNew ) {
						setEditing( null );
						setCredentialing( saved );

						return;
					}

					setEditing( null );
				} }
				onCancel={ () => setEditing( null ) }
			/>
		);
	}

	return (
		<div>
			{ /* No visible "Accounts" heading: the tab above already says it. */ }
			<div className="flex flex-wrap items-center justify-between gap-3">
				<div>
					<h2 className="sr-only">Accounts</h2>
					<p className="m-0 max-w-2xl text-sm leading-relaxed text-ink-500">
						Each account is somewhere a payment can settle. One that
						cannot serve a cart is skipped, and any rule pointing at
						it is skipped with it.
					</p>
				</div>
				<Button
					variant="primary"
					icon={ plus }
					className="shrink-0"
					onClick={ () => setEditing( blankAccount() ) }
				>
					Add account
				</Button>
			</div>

			{ connections.length === 0 ? (
				<Card className="mt-5">
					<CardBody className="flex flex-col items-center gap-3 px-6 py-14 text-center">
						<span className="flex h-14 w-14 items-center justify-center rounded-2xl bg-accent-50 text-accent-600">
							<Icon
								icon={ credentialsIcon as never }
								size={ 28 }
							/>
						</span>
						<p className="mt-1 text-lg font-semibold text-ink-900">
							No accounts yet
						</p>
						<p className="max-w-sm text-sm leading-relaxed text-ink-500">
							An account is somewhere a payment can settle. Add
							one, give it credentials, then either make it the
							default or point a rule at it.
						</p>
						<Button
							variant="primary"
							icon={ plus }
							className="mt-2"
							onClick={ () => setEditing( blankAccount() ) }
						>
							Add your first account
						</Button>
					</CardBody>
				</Card>
			) : (
				/* A grid of cards rather than a table. A table was the right
				   shape when a row was five short cells, but an account now
				   carries a status, its restrictions and its own diagnosis --
				   and those read as a card and squeeze as a row. */
				<div className="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
					{ connections.map( ( connection ) => {
						const issues = [
							...diagnoseConnection(
								connection,
								storeCurrency,
								storeCountry
							),
							...diagnoseIdentity( connection, connections ),
						];
						const identifies =
							providers.find(
								( candidate ) =>
									candidate.id === connection.provider_id
							)?.identifies_accounts ?? false;
						const level = worstLevel( issues );

						const RINGS = {
							error: 'ring-1 ring-danger-500/30',
							warning: 'ring-1 ring-warning-500/40',
						} as const;

						const ring = level === null ? '' : RINGS[ level ];

						return (
							<div
								key={ connection.uuid }
								className={ `prwc-card flex flex-col p-5 transition-shadow hover:shadow-[0_4px_16px_0_rgba(16,24,40,0.08)] ${ ring }` }
							>
								<div className="flex items-start gap-3">
									<span className="prwc-icon-tile">
										<Icon
											icon={ credentialsIcon as never }
											size={ 20 }
										/>
									</span>

									<div className="min-w-0 flex-1">
										<div className="flex flex-wrap items-center gap-2">
											<h3 className="m-0 truncate text-[15px] font-semibold text-ink-900">
												{ connection.label ||
													'(untitled)' }
											</h3>
											{ connection.is_default ? (
												<span className="prwc-badge prwc-badge-accent">
													Default
												</span>
											) : null }
										</div>
										<p className="m-0 mt-0.5 flex items-center gap-2 text-[13px] text-ink-500">
											{ connection.provider_id }
											{ /* Live or test, on the card.
											     Whether an account is taking
											     real money is the fact a
											     merchant most needs at a
											     glance, and it was only
											     visible by opening the
											     credentials form. */ }
											<span
												className={ `prwc-badge ${
													connection.mode === 'live'
														? 'prwc-badge-warning'
														: 'prwc-badge-neutral'
												}` }
											>
												{ connection.mode === 'live'
													? 'Live'
													: 'Test' }
											</span>
										</p>
									</div>
								</div>

								{ /* Which provider account the live keys
								     actually open, as the provider said. The
								     name above is only what the merchant
								     typed; this is how a key pasted into the
								     wrong account gets noticed. */ }
								{ identifies && connection.has_credentials ? (
									<div className="mt-3 flex items-center gap-2 rounded-lg bg-surface-50 px-3 py-2">
										<span className="min-w-0 flex-1">
											<AccountIdentity
												record={
													connection
														.account_identities?.[
														connection.mode
													]
												}
												emptyLabel={ `No ${ connection.mode } keys stored` }
											/>
										</span>
										<button
											type="button"
											className="shrink-0 cursor-pointer border-0 bg-transparent p-0 text-[12px] font-medium text-accent-700 hover:underline disabled:cursor-default disabled:opacity-60"
											disabled={
												refreshing === connection.uuid
											}
											onClick={ async () => {
												setRefreshing(
													connection.uuid
												);

												try {
													await onRefreshIdentity(
														connection.uuid
													);
												} finally {
													setRefreshing( null );
												}
											} }
										>
											{ refreshing === connection.uuid
												? 'Checking…'
												: 'Refresh' }
										</button>
									</div>
								) : null }

								<dl className="mt-4 space-y-2.5 text-[13px]">
									<Detail label="Status">
										<span
											className={ `prwc-badge ${
												connection.enabled
													? 'prwc-badge-success'
													: 'prwc-badge-neutral'
											}` }
										>
											{ connection.enabled
												? 'Enabled'
												: 'Disabled' }
										</span>
									</Detail>

									<Detail label="Credentials">
										<span
											className={ `prwc-badge ${
												connection.has_credentials
													? 'prwc-badge-success'
													: 'prwc-badge-danger'
											}` }
										>
											{ connection.has_credentials
												? 'Stored'
												: 'Needed' }
										</span>
									</Detail>

									<Detail label="Accepts">
										{ connection.supported_currencies
											.length === 0 &&
										connection.supported_countries
											.length === 0 ? (
											<span className="text-ink-500">
												Anything
											</span>
										) : (
											<span className="flex flex-wrap justify-end gap-1">
												{ [
													...connection.supported_currencies,
													...connection.supported_countries,
												].map( ( code ) => (
													<span
														key={ code }
														className="prwc-badge prwc-badge-neutral"
													>
														{ code }
													</span>
												) ) }
											</span>
										) }
									</Detail>
								</dl>

								{ /* The diagnosis sits on the card, not only
								     in the banner at the top: a banner does
								     not tell you which account to open. */ }
								{ issues.length > 0 ? (
									<ul className="mt-3 list-none space-y-1.5 rounded-xl bg-surface-50 p-3">
										{ issues.map( ( issue ) => (
											<li
												key={ issue.text }
												className={ `text-[12px] leading-relaxed ${
													issue.level === 'error'
														? 'text-danger-700'
														: 'text-warning-700'
												}` }
											>
												{ issue.text }
											</li>
										) ) }
									</ul>
								) : null }

								<div className="mt-auto flex items-center gap-2 border-t border-surface-200 pt-4 [margin-top:1.25rem]">
									<Button
										variant="secondary"
										size="small"
										icon={ edit }
										onClick={ () =>
											setEditing( connection )
										}
									>
										Edit
									</Button>
									{ /* A soft tint rather than a solid fill, so
									     it stands apart from the outlined Edit
									     without shouting on every card. */ }
									<Button
										variant="secondary"
										size="small"
										className="border-transparent bg-accent-50 text-accent-700 shadow-none hover:border-transparent hover:bg-accent-100 hover:text-accent-700"
										icon={ credentialsIcon }
										onClick={ () =>
											setCredentialing( connection )
										}
									>
										Credentials
									</Button>
									<span className="ml-auto">
										<ConfirmButton
											label="Delete account"
											confirmLabel="Confirm delete"
											subject={ `the account “${
												connection.label || 'untitled'
											}”` }
											// Worth stating plainly: refunds
											// read the account recorded on
											// the order, so deleting it means
											// past orders can only be
											// refunded in the provider's own
											// dashboard.
											consequence="Its stored credentials are erased, any rule pointing at it stops routing, and past orders paid through it can no longer be refunded from WooCommerce. This cannot be undone."
											onConfirm={ () =>
												void onDelete( connection.uuid )
											}
										/>
									</span>
								</div>
							</div>
						);
					} ) }
				</div>
			) }
		</div>
	);
}

/**
 * One label/value row on an account card.
 *
 * @param root0
 * @param root0.label
 * @param root0.children
 */
function Detail( {
	label,
	children,
}: {
	label: string;
	children: React.ReactNode;
} ) {
	return (
		<div className="flex items-center justify-between gap-3">
			<dt className="text-ink-500">{ label }</dt>
			<dd className="m-0 text-right font-medium text-ink-900">
				{ children }
			</dd>
		</div>
	);
}

interface FormProps {
	connection: Connection;
	providers: Provider[];
	extensions: PromotedExtension[];
	storeCurrency: string;
	storeCountry: string;
	countries: Record< string, string >;
	currencies: Record< string, string >;
	onSubmit: ( connection: Connection ) => Promise< void >;
	onCancel: () => void;
}

/**
 * A restriction that would stop this account ever being used.
 *
 * Shown under the field, while it is being edited, rather than discovered at
 * a dead checkout. The list is a restriction, not a capability: empty means
 * "anything", and an entry that excludes the store's own currency means the
 * account can never take an ordinary cart.
 *
 * @param values   Codes the merchant has entered.
 * @param storeHas The store's own code.
 * @param fatal    Whether excluding the store's code kills every payment.
 */
function restrictionWarning(
	values: string[],
	storeHas: string,
	fatal: boolean
): string | null {
	if (
		storeHas === '' ||
		values.length === 0 ||
		values.includes( storeHas )
	) {
		return null;
	}

	return fatal
		? `Your store charges in ${ storeHas }, which is not in this list. This account will never be able to take a payment. Remove the restriction, or add ${ storeHas }.`
		: `Your store is based in ${ storeHas }, which is not in this list. Orders billed there will not use this account.`;
}

function ConnectionForm( {
	connection,
	providers,
	extensions,
	storeCurrency,
	storeCountry,
	countries,
	currencies,
	onSubmit,
	onCancel,
}: FormProps ) {
	const [ draft, setDraft ] = useState< Connection >( connection );
	const [ saving, setSaving ] = useState( false );

	// Restrictions start collapsed, and open themselves when the account
	// being edited already has some. They are the two fields on this form
	// that should almost always stay empty, and they were taking the most
	// space and the longest help text -- which reads as an instruction to
	// fill them in. The one time that happened here it emptied a checkout.
	const [ showLimits, setShowLimits ] = useState(
		connection.supported_currencies.length > 0 ||
			connection.supported_countries.length > 0
	);

	const limitCount =
		draft.supported_currencies.length + draft.supported_countries.length;

	const nameMissing = draft.label.trim() === '';

	const update = < K extends keyof Connection >(
		key: K,
		value: Connection[ K ]
	) => {
		setDraft( ( current ) => ( { ...current, [ key ]: value } ) );
	};

	const currencyWarning = restrictionWarning(
		draft.supported_currencies,
		storeCurrency,
		true
	);

	const countryWarning = restrictionWarning(
		draft.supported_countries,
		storeCountry,
		false
	);

	return (
		<form
			className="mx-auto mt-4 max-w-2xl"
			onSubmit={ async ( event ) => {
				event.preventDefault();
				setSaving( true );

				try {
					await onSubmit( draft );
				} finally {
					setSaving( false );
				}
			} }
		>
			<Card size="large">
				<CardBody>
					<h2 className="m-0 text-lg font-semibold text-ink-900">
						{ connection.uuid === ''
							? 'New account'
							: 'Edit account' }
					</h2>

					{ connection.uuid === '' ? (
						<p className="mb-5 mt-1 text-sm leading-relaxed text-ink-500">
							Next you will add its keys. Until then the account
							is saved but cannot take a payment.
						</p>
					) : (
						<div className="mb-5" />
					) }

					<div className="space-y-4">
						<Input
							label="Name *"
							placeholder="Main Stripe account"
							help="Only you see this. It is how the account is named in rules and on orders."
							value={ draft.label }
							onChange={ ( next ) => update( 'label', next ) }
						/>

						<ProviderPicker
							providers={ providers }
							extensions={ extensions }
							value={ draft.provider_id }
							onChange={ ( next ) =>
								update( 'provider_id', next )
							}
						/>

						<div className="rounded-xl border border-surface-200">
							<button
								type="button"
								onClick={ () => setShowLimits( ! showLimits ) }
								className="flex w-full cursor-pointer items-center justify-between gap-3 px-4 py-3 text-left"
								aria-expanded={ showLimits }
							>
								<span>
									<span className="block text-sm font-medium text-ink-900">
										Limit what this account can take
									</span>
									<span className="mt-0.5 block text-xs text-ink-500">
										{ limitCount === 0
											? 'Accepts any currency, from any country'
											: `Restricted to ${ limitCount } ${
													limitCount === 1
														? 'code'
														: 'codes'
											  }` }
									</span>
								</span>
								<Icon
									icon={
										( showLimits
											? chevronUp
											: chevronDown ) as never
									}
									size={ 20 }
									className="shrink-0 text-ink-500"
								/>
							</button>

							{ showLimits ? (
								<div className="space-y-4 border-t border-surface-200 p-4">
									{ /* Said once, here, rather than twice in
									     the help text under each field. */ }
									<p className="m-0 text-[13px] leading-relaxed text-ink-500">
										Only for an account a provider has
										genuinely limited. To send particular
										orders somewhere, write a rule instead —
										a restriction here also hides this
										account from carts whose country is not
										known yet, which early in checkout is
										most of them.
									</p>
									<div>
										<label
											htmlFor="prwc-connection-currencies"
											className="prwc-label"
										>
											Restrict to certain currencies
										</label>
										<CodeSelect
											id="prwc-connection-currencies"
											options={ currencies }
											values={
												draft.supported_currencies
											}
											placeholder="Search currencies — empty accepts any"
											emptyLabel="WooCommerce is not available, so no currency list could be loaded."
											onChange={ ( values ) =>
												update(
													'supported_currencies',
													values
												)
											}
										/>
										<span className="prwc-hint">
											Leave this empty unless the account
											genuinely cannot settle some
											currencies. Anything listed here
											becomes the <em>only</em> currencies
											it will accept.
										</span>
										{ currencyWarning !== null ? (
											<span className="mt-1.5 block text-xs leading-relaxed text-danger-700">
												{ currencyWarning }
											</span>
										) : null }
									</div>

									<div>
										<label
											htmlFor="prwc-connection-countries"
											className="prwc-label"
										>
											Restrict to certain countries
										</label>
										<CodeSelect
											id="prwc-connection-countries"
											options={ countries }
											values={ draft.supported_countries }
											placeholder="Search countries — empty serves any"
											emptyLabel="WooCommerce is not available, so no country list could be loaded."
											onChange={ ( values ) =>
												update(
													'supported_countries',
													values
												)
											}
										/>
										<span className="prwc-hint">
											Leave empty unless the account is
											genuinely limited. A
											country-restricted account also
											refuses carts whose country is not
											known yet, which early in checkout
											is most of them.
										</span>
										{ countryWarning !== null ? (
											<span className="mt-1.5 block text-xs leading-relaxed text-warning-700">
												{ countryWarning }
											</span>
										) : null }
									</div>
								</div>
							) : null }
						</div>

						<Toggle
							label="Use as the default account"
							help="Used when no rule matches. Only one account can be the default; setting this unsets any other."
							checked={ draft.is_default }
							onChange={ ( next ) =>
								update( 'is_default', next )
							}
						/>

						<Toggle
							label="Enabled"
							help="Turn off to stop this account taking payments without deleting it or its keys. Rules pointing at it are skipped."
							checked={ draft.enabled }
							onChange={ ( next ) => update( 'enabled', next ) }
						/>
					</div>

					<div className="mt-6 flex items-center gap-2 border-t border-surface-200 pt-5">
						<Button
							type="submit"
							variant="primary"
							busy={ saving }
							disabled={ saving || nameMissing }
						>
							{ saving ? 'Saving…' : 'Save account' }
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
		</form>
	);
}
