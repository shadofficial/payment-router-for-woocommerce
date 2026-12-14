/**
 * Which payment service an account belongs to.
 *
 * Uses the shared Picker so this looks like every other dropdown on the
 * screen. What it adds is the part a plain list cannot carry: each provider's
 * capabilities, and a section for the providers the store does *not* have.
 *
 * Seeing that PayPal and Mollie exist at the moment a provider is being
 * chosen is useful; the same information in a marketing panel elsewhere is
 * not. They sit outside the listbox on purpose -- they are not choices, and
 * announcing them as options a reader could pick would be a lie told by the
 * markup.
 *
 * Add-ons come from the same prwc_promoted_extensions filter the home screen
 * reads, so a shop that adds one gets it here without this file knowing.
 */

import type { Provider, PromotedExtension } from '@/types';
import { Picker } from '@/components/ui/picker';
import { Icon, check, closeSmall, external } from '@wordpress/icons';
import { cn } from '@/lib/utils';

interface Props {
	providers: Provider[];
	extensions?: PromotedExtension[];
	value: string;
	onChange: ( providerId: string ) => void;
}

export function ProviderPicker( {
	providers,
	extensions = [],
	value,
	onChange,
}: Props ) {
	const selected = providers.find( ( provider ) => provider.id === value );

	// A connection saved against a provider whose add-on is now deactivated.
	// Its id is kept rather than silently reassigned to whichever provider
	// happens to be first -- that would quietly move an account, and its
	// stored credentials, to a different payment service.
	const orphaned = value !== '' && selected === undefined;

	// Providers only. "Advanced conditions" is an add-on but not a payment
	// service, and offering it where a payment service is chosen would be
	// worse than not mentioning it.
	const available = extensions.filter(
		( extension ) =>
			extension.kind === 'provider' &&
			! extension.active &&
			! providers.some( ( provider ) => provider.id === extension.id )
	);

	const options = providers.map( ( provider ) => ( {
		label: provider.label,
		value: provider.id,
	} ) );

	if ( orphaned ) {
		options.push( {
			label: `${ value } — add-on not active`,
			value,
		} );
	}

	return (
		<div>
			<Picker
				id="prwc-provider"
				label="Provider"
				help="Which payment service this account belongs to."
				placeholder="Choose a provider…"
				value={ value }
				options={ options }
				onChange={ onChange }
				renderOption={ ( option ) => {
					const provider = providers.find(
						( candidate ) => candidate.id === option.value
					);

					return (
						<span className="min-w-0 flex-1">
							<span className="block truncate font-medium">
								{ option.label }
							</span>
							{ provider ? (
								<span className="mt-0.5 flex flex-wrap gap-x-3">
									<Capability
										supported={ provider.supports_refunds }
										label="Refunds"
									/>
									<Capability
										supported={ provider.supports_webhooks }
										label="Webhooks"
									/>
								</span>
							) : null }
						</span>
					);
				} }
				footer={
					available.length > 0 ? (
						<div className="border-t border-surface-200 bg-surface-50 p-1.5">
							<p className="m-0 px-2.5 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-ink-500">
								Available as add-ons
							</p>
							{ available.map( ( extension ) => (
								<a
									key={ extension.id }
									href={ extension.url }
									target="_blank"
									rel="noreferrer"
									className="flex items-center gap-3 rounded-lg px-2.5 py-2 hover:bg-surface-100"
								>
									<span className="min-w-0 flex-1">
										<span className="block text-sm font-medium text-ink-700">
											{ extension.title }
										</span>
										<span className="block text-xs text-ink-500">
											Not installed
										</span>
									</span>
									<Icon
										icon={ external as never }
										size={ 14 }
										className="shrink-0 text-ink-400"
									/>
								</a>
							) ) }
						</div>
					) : null
				}
			/>

			{ selected ? (
				<p className="m-0 mt-2 flex flex-wrap items-center gap-x-4 gap-y-1">
					<Capability
						supported={ selected.supports_refunds }
						label="Refunds from WooCommerce"
					/>
					<Capability
						supported={ selected.supports_webhooks }
						label="Automatic order updates"
					/>
				</p>
			) : null }

			{ orphaned ? (
				<p className="mt-3 rounded-xl border border-warning-500/40 bg-warning-50 p-3 text-[13px] leading-relaxed text-warning-700">
					This account is set to <strong>{ value }</strong>, whose
					add-on is not active. Its credentials are kept, but it
					cannot take a payment until the add-on is reactivated.
					Choosing another provider here does not move them.
				</p>
			) : null }
		</div>
	);
}

function Capability( {
	supported,
	label,
}: {
	supported: boolean;
	label: string;
} ) {
	return (
		<span
			className={ cn(
				'inline-flex items-center gap-1 text-xs',
				supported ? 'text-success-700' : 'text-ink-400'
			) }
		>
			<Icon
				icon={ ( supported ? check : closeSmall ) as never }
				size={ 14 }
			/>
			{ label }
		</span>
	);
}
