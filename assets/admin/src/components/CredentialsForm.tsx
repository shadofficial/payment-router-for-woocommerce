/**
 * Credential entry, driven by what the provider says it needs.
 *
 * Previously this form hardcoded "Secret key" and "Publishable key", which
 * made two assumptions that were both wrong: that every provider is Stripe,
 * and that Stripe needs only those two. The webhook signing secret had no
 * field at all, so there was no way to complete the setup the webhook endpoint
 * requires.
 *
 * Fields now come from GET /providers. A provider that does not describe its
 * credentials still gets a usable single-secret form.
 *
 * Secret fields start empty even when credentials are stored, because nothing
 * can prefill them: no API route returns a secret. That is the design, not a
 * limitation -- a key a compromised admin session cannot read is a key it
 * cannot exfiltrate.
 *
 * Two small additions earn their place here without making the form itself
 * provider-specific:
 *
 *   - Mode detection reads the live/test prefix any Stripe-style key carries
 *     (sk_live_, pk_test_...) and warns when two fields disagree. It is keyed
 *     on the VALUE's shape, not on the provider id, so it works for anything
 *     using the same convention, not just Stripe.
 *   - The "where do I find this" panel IS gated on provider id, because it is
 *     additive help text rather than a behavioural branch -- every other
 *     provider still gets the full, correctly working generic form.
 */

import { useState } from 'react';
import type {
	Connection,
	CredentialField,
	PaymentMethodOptions,
	Provider,
} from '@/types';
import { ConfirmButton } from './ConfirmButton';
import { CopyField } from './CopyField';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardFooter, CardHeader } from '@/components/ui/card';
import { Notice } from '@/components/ui/notice';
import { Input, Toggle } from '@/components/ui/field';
import { Icon, warning } from '@wordpress/icons';
import { credentials as credentialsIcon } from './icons';
import { AccountIdentity } from './AccountIdentity';
import { PaymentMethodsChoice } from './PaymentMethodsChoice';

interface Props {
	connection: Connection;
	provider: Provider | undefined;
	onSubmit: (
		secrets: Record< string, string >,
		publicConfig: Record< string, string >,
		mode: KeyMode
	) => Promise< void >;
	onForget: () => Promise< void >;
	onCancel: () => void;
	/** Reads and saves each key set's payment methods, where supported. */
	paymentMethods?: PaymentMethodsApi;
}

export interface PaymentMethodsApi {
	load: ( uuid: string, mode: KeyMode ) => Promise< PaymentMethodOptions >;
	choose: (
		uuid: string,
		mode: KeyMode,
		choice: string
	) => Promise< unknown >;
}

type KeyMode = 'test' | 'live';

/**
 * Read the live/test mode off a Stripe-style key prefix.
 *
 * Shape-based rather than provider-based: any credential using the same
 * sk_/pk_/rk_ convention is covered, Stripe or not.
 * @param value
 */
function detectMode( value: string ): KeyMode | null {
	if ( /^(sk|pk|rk)_test_/.test( value ) ) {
		return 'test';
	}

	if ( /^(sk|pk|rk)_live_/.test( value ) ) {
		return 'live';
	}

	return null;
}

export function CredentialsForm( {
	connection,
	provider,
	onSubmit,
	onForget,
	onCancel,
	paymentMethods,
}: Props ) {
	const [ values, setValues ] = useState< Record< string, string > >( {} );
	const [ saving, setSaving ] = useState( false );

	// Which key set is being edited. Opens on whichever one is taking
	// payments, because that is the one a merchant arriving here is usually
	// fixing.
	const [ editing, setEditing ] = useState< KeyMode >( connection.mode );

	// Whether that set should start taking payments on save. Separate from
	// which set is being edited: pasting live keys to have them ready is a
	// different act from switching real money over to them.
	const [ activate, setActivate ] = useState( false );

	const storedModes = connection.stored_modes ?? [];
	const editingStored = storedModes.includes( editing );
	const isActive = connection.mode === editing;

	const fields: Record< string, CredentialField > =
		provider?.credential_fields ?? {};

	const entries = Object.entries( fields );

	// Only when nothing is stored. Once credentials exist, a blank box means
	// "leave this one alone" -- the server merges rather than replaces -- so
	// demanding every field again to change one would be asking the merchant
	// to re-type secrets they cannot see.
	// Per mode, not per account: having test keys does not mean the live set
	// is filled in, and requiring nothing because "credentials exist" would
	// let an empty live set be saved as though it were complete.
	const stored = editingStored;

	const missingRequired =
		! stored &&
		entries.some(
			( [ name, field ] ) =>
				field.required && ( values[ name ] ?? '' ).trim() === ''
		);

	// Collected across whichever fields carry a recognisable prefix. Two
	// fields disagreeing -- a live secret key paired with a test publishable
	// key -- is one of the most common real Stripe setup mistakes, and it
	// fails in a way that is hard to notice until a real card is declined.
	const modes = entries
		.map( ( [ name ] ) => detectMode( ( values[ name ] ?? '' ).trim() ) )
		.filter( ( mode ): mode is KeyMode => mode !== null );
	const modeMismatch = new Set( modes ).size > 1;

	const submit = async ( event: React.FormEvent ) => {
		event.preventDefault();
		setSaving( true );

		// Split by the provider's own `secret` flag. A value marked public is
		// stored in the clear and may reach the browser; one marked secret is
		// encrypted and never returned. Getting this split wrong in either
		// direction is a real problem, so it follows the provider's
		// declaration rather than a guess about the field name.
		const secrets: Record< string, string > = {};
		const publicConfig: Record< string, string > = {};

		entries.forEach( ( [ name, field ] ) => {
			const value = ( values[ name ] ?? '' ).trim();

			if ( value === '' ) {
				return;
			}

			if ( field.secret ) {
				secrets[ name ] = value;
			} else {
				publicConfig[ name ] = value;
			}
		} );

		// public_config carries the active mode, so saving live keys while
		// leaving "take payments with these" unticked stores them without
		// switching real money over. Only an explicit tick, or editing the
		// set that is already live, changes which one pays.
		if ( activate || isActive ) {
			publicConfig.mode = editing;
		} else {
			publicConfig.mode = connection.mode;
		}

		try {
			await onSubmit( secrets, publicConfig, editing );
		} finally {
			setSaving( false );
		}
	};

	return (
		<form onSubmit={ submit } className="mx-auto max-w-2xl">
			<Card size="large">
				<CardHeader>
					<div className="flex items-center gap-3">
						<Icon
							icon={ credentialsIcon }
							size={ 24 }
							className="text-accent-600"
						/>
						<div>
							<h2 className="text-base font-semibold text-ink-900">
								Credentials
							</h2>
							<p className="text-sm text-ink-500">
								{ connection.label || connection.uuid }
							</p>
						</div>
					</div>
				</CardHeader>

				<CardBody>
					{ /* Which key set is being edited. A segmented control
					     rather than a checkbox, because these are two sets
					     of credentials rather than one set with a flag --
					     and because it has to show which already exist. */ }
					<div className="mb-5">
						<span className="prwc-label">Key set</span>
						<div className="flex gap-1 rounded-xl bg-surface-100 p-1">
							{ ( [ 'test', 'live' ] as const ).map( ( mode ) => {
								const selected = editing === mode;
								const has = storedModes.includes( mode );

								return (
									<button
										key={ mode }
										type="button"
										onClick={ () => {
											setEditing( mode );
											setValues( {} );
											setActivate( false );
										} }
										className={ `flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition-colors ${
											selected
												? 'bg-surface-0 text-ink-900 shadow-sm'
												: 'text-ink-500 hover:text-ink-900'
										}` }
									>
										{ mode === 'test'
											? 'Test keys'
											: 'Live keys' }
										{ has ? (
											<span className="prwc-badge prwc-badge-success">
												Saved
											</span>
										) : null }
										{ connection.mode === mode ? (
											<span className="prwc-badge prwc-badge-accent">
												Active
											</span>
										) : null }
									</button>
								);
							} ) }
						</div>
						<span className="prwc-hint">
							{ connection.mode === 'live'
								? 'This account is taking real payments with its live keys.'
								: 'This account is in test mode. No real money moves.' }
						</span>
					</div>

					{ /* Says what saving will actually do. The wording used
					     to promise a replacement, which stopped being true
					     when the server started merging -- and a form that
					     describes the wrong write is worse than one that
					     describes none. */ }
					<p className="mb-4 rounded-lg bg-surface-50 px-3.5 py-2.5 text-[13px] leading-relaxed text-ink-700">
						{ stored
							? 'Credentials are stored. They cannot be displayed, so fill in only what you want to change — anything left blank stays as it is.'
							: 'No credentials stored yet. This account cannot take a payment until they are.' }
					</p>

					{ /* Whose account the stored keys for this mode open, so
					     replacing them is done knowing what they are now. */ }
					{ provider?.identifies_accounts &&
					connection.account_identities?.[ editing ] ? (
						<div className="-mt-2 mb-4 px-3.5">
							<AccountIdentity
								record={
									connection.account_identities[ editing ]
								}
							/>
						</div>
					) : null }

					{ provider?.id === 'stripe' ? (
						<div className="mb-5 rounded-xl border border-accent-200 bg-accent-50 p-4">
							<p className="m-0 text-[13px] font-semibold text-accent-700">
								{ editing === 'live'
									? 'Setting up live keys'
									: 'Setting up test keys' }
							</p>

							{ /* Numbered, and each step links to the page for
							     the mode being edited. Stripe's test and live
							     dashboards are separate URLs, and sending
							     someone to the wrong one is exactly how a
							     live secret ends up beside a test
							     publishable key. */ }
							<ol className="m-0 mt-3 list-none space-y-2.5 p-0">
								{ [
									{
										text: 'Copy your secret and publishable keys',
										link: {
											label: 'Open API keys',
											href:
												editing === 'live'
													? 'https://dashboard.stripe.com/apikeys'
													: 'https://dashboard.stripe.com/test/apikeys',
										},
									},
									{
										text: 'Add the webhook endpoint below, selecting the payment_intent and charge events',
										link: {
											label: 'Open Webhooks',
											href:
												editing === 'live'
													? 'https://dashboard.stripe.com/webhooks'
													: 'https://dashboard.stripe.com/test/webhooks',
										},
									},
									{
										text: 'Paste the signing secret Stripe shows you into the webhook field',
										link: null,
									},
								].map( ( step, index ) => (
									<li
										key={ step.text }
										className="flex items-start gap-2.5 text-[13px] leading-relaxed text-ink-700"
									>
										<span className="mt-px flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-accent-500 text-[11px] font-semibold text-white">
											{ index + 1 }
										</span>
										<span>
											{ step.text }
											{ step.link ? (
												<>
													{ ' — ' }
													<a
														href={ step.link.href }
														target="_blank"
														rel="noreferrer"
														className="font-medium text-accent-700 underline"
													>
														{ step.link.label }
													</a>
												</>
											) : null }
										</span>
									</li>
								) ) }
							</ol>
						</div>
					) : null }

					{ entries.length === 0 ? (
						<Notice status="warning" className="mb-4">
							No provider is registered under{ ' ' }
							<code>{ connection.provider_id }</code>, so there is
							nothing to configure. Check the provider on the
							account first.
						</Notice>
					) : null }

					<div className="space-y-4">
						{ entries.map( ( [ name, field ] ) => {
							const mode = detectMode(
								( values[ name ] ?? '' ).trim()
							);

							return (
								<Input
									key={ name }
									type={ field.secret ? 'password' : 'text' }
									autoComplete="off"
									spellCheck={ false }
									label={
										field.required && ! stored
											? `${ field.label } *`
											: field.label
									}
									// A stored secret cannot be shown -- it is
									// write-only by design -- but an empty box
									// with no explanation reads as "nothing is
									// set here", which is the opposite of the
									// truth. The placeholder says which it is.
									placeholder={
										stored
											? '•••••••• stored — leave blank to keep'
											: ''
									}
									value={ values[ name ] ?? '' }
									help={
										<>
											{ field.help }{ ' ' }
											{ mode ? (
												<span
													className={ `prwc-badge ${
														mode === 'live'
															? 'prwc-badge-warning'
															: 'prwc-badge-neutral'
													}` }
												>
													{ mode } mode
												</span>
											) : null }
										</>
									}
									onChange={ ( next ) =>
										setValues( ( current ) => ( {
											...current,
											[ name ]: next,
										} ) )
									}
								/>
							);
						} ) }
					</div>

					{ modeMismatch ? (
						<Notice status="warning" className="mt-4">
							<Icon
								icon={ warning }
								size={ 16 }
								className="mr-1"
							/>
							These keys don&rsquo;t match: some look like test
							keys and others look like live keys. A connection
							usually needs all of its keys from the same mode.
						</Notice>
					) : null }

					{ connection.webhook_url ? (
						<div className="mt-5 border-t border-surface-200 pt-5">
							<CopyField
								label="Webhook endpoint"
								value={ connection.webhook_url }
								help={
									provider?.id === 'stripe'
										? "Add this under Stripe's Webhooks page, then paste the signing secret it gives you into the field above."
										: "Add this URL in your provider's dashboard, then paste the signing secret it gives you into the field above."
								}
							/>
							{ provider?.id === 'stripe' ? (
								<a
									target="_blank"
									rel="noreferrer"
									href="https://dashboard.stripe.com/webhooks"
									className="mt-1 inline-block text-sm"
								>
									Open Stripe&rsquo;s webhook settings
								</a>
							) : null }
						</div>
					) : null }
					{ provider?.chooses_payment_methods &&
					paymentMethods &&
					editingStored ? (
						<PaymentMethodsChoice
							uuid={ connection.uuid }
							mode={ editing }
							load={ paymentMethods.load }
							choose={ paymentMethods.choose }
						/>
					) : null }

					{ /* Saving and switching are deliberately separate.
					     Pasting live keys to have them ready is a different
					     decision from sending real money through them, and a
					     form that conflates the two makes the second one by
					     accident.

					     The shared Toggle rather than a bare checkbox: it is
					     the control used everywhere else on this screen, and
					     the whole row is clickable and keyboard-reachable. */ }
					{ ! isActive ? (
						<div className="mt-5">
							<Toggle
								label={
									editing === 'live'
										? 'Take payments with these live keys'
										: 'Take payments with these test keys'
								}
								help={
									editing === 'live'
										? 'Real cards will be charged. Leave off to store them and switch over later.'
										: 'This account will stop taking real payments and use test keys instead.'
								}
								checked={ activate }
								onChange={ setActivate }
							/>
						</div>
					) : null }
				</CardBody>

				<CardFooter className="flex items-center gap-2">
					<Button
						type="submit"
						variant="primary"
						busy={ saving }
						disabled={ saving || missingRequired }
					>
						{ saving ? 'Saving…' : 'Save credentials' }
					</Button>
					<Button
						variant="secondary"
						disabled={ saving }
						onClick={ onCancel }
					>
						Cancel
					</Button>
					{ connection.has_credentials ? (
						<span className="ml-auto">
							<ConfirmButton
								label="Erase credentials"
								confirmLabel="Erase credentials"
								icon={ false }
								subject="the stored credentials"
								consequence="This account will stop taking payments until new credentials are saved. The account itself and its rules are kept."
								onConfirm={ () => void onForget() }
							/>
						</span>
					) : null }
				</CardFooter>
			</Card>
		</form>
	);
}
