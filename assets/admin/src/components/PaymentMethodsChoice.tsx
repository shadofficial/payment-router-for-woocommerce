/**
 * Which payment methods one key set offers at checkout.
 *
 * Stripe keeps named sets of payment methods per account ("payment method
 * configurations"): cards only, cards and Klarna, and so on. Here a merchant
 * picks one per key set, so two accounts on the same store can offer
 * different methods.
 *
 * Saved on its own, as soon as a set is picked, rather than with the keys
 * above: the server checks the choice against what Stripe lists right now,
 * and that needs keys that are already stored.
 */

import { useEffect, useState } from 'react';
import { Icon, check } from '@wordpress/icons';
import type { PaymentMethodChoice, PaymentMethodOptions } from '@/types';
import { Notice } from '@/components/ui/notice';
import { Skeleton } from '@/components/ui/skeleton';

type KeyMode = 'test' | 'live';

interface Props {
	uuid: string;
	mode: KeyMode;
	load: ( uuid: string, mode: KeyMode ) => Promise< PaymentMethodOptions >;
	choose: (
		uuid: string,
		mode: KeyMode,
		choice: string
	) => Promise< unknown >;
}

const NAMES: Record< string, string > = {
	card: 'Cards',
	apple_pay: 'Apple Pay',
	google_pay: 'Google Pay',
	link: 'Link',
	klarna: 'Klarna',
	afterpay_clearpay: 'Afterpay / Clearpay',
	affirm: 'Affirm',
	paypal: 'PayPal',
	ideal: 'iDEAL',
	bancontact: 'Bancontact',
	eps: 'EPS',
	p24: 'Przelewy24',
	sepa_debit: 'SEPA Direct Debit',
	us_bank_account: 'US bank account',
	cashapp: 'Cash App Pay',
	revolut_pay: 'Revolut Pay',
	amazon_pay: 'Amazon Pay',
	mobilepay: 'MobilePay',
	twint: 'TWINT',
};

/**
 * A method id as a merchant would write it: apple_pay → Apple pay, unless a
 * better name is known.
 * @param id
 */
export function methodName( id: string ): string {
	const known = NAMES[ id ];

	if ( known ) {
		return known;
	}

	const words = id.replace( /_/g, ' ' );

	return words.charAt( 0 ).toUpperCase() + words.slice( 1 );
}

function reasonText( reason: string ): string {
	if ( reason === 'no_keys' ) {
		return 'Save keys for this mode first, then choose which payment methods it offers.';
	}

	if ( reason === 'unavailable' ) {
		return 'Stripe did not list this account’s payment methods just now. Check the keys, or try again in a moment.';
	}

	return '';
}

export function PaymentMethodsChoice( { uuid, mode, load, choose }: Props ) {
	const [ options, setOptions ] = useState< PaymentMethodOptions | null >(
		null
	);
	const [ failed, setFailed ] = useState( false );
	const [ selected, setSelected ] = useState( '' );
	const [ saving, setSaving ] = useState< string | null >( null );
	const [ error, setError ] = useState( '' );
	const [ saved, setSaved ] = useState( false );

	useEffect( () => {
		let live = true;

		setOptions( null );
		setFailed( false );
		setError( '' );
		setSaved( false );

		load( uuid, mode ).then(
			( result ) => {
				if ( ! live ) {
					return;
				}

				setOptions( result );
				setSelected( result.available ? result.selected : '' );
			},
			() => {
				if ( live ) {
					setFailed( true );
				}
			}
		);

		return () => {
			live = false;
		};
	}, [ uuid, mode, load ] );

	if ( options?.available === false && options.reason === 'unsupported' ) {
		return null;
	}

	const dashboard =
		mode === 'live'
			? 'https://dashboard.stripe.com/settings/payment_methods'
			: 'https://dashboard.stripe.com/test/settings/payment_methods';

	const pick = async ( choice: PaymentMethodChoice ) => {
		// The account's default set is stored as "no choice", so it keeps
		// following the default if the merchant changes it in Stripe later.
		const value = choice.default ? '' : choice.id;

		if ( value === selected || saving !== null ) {
			return;
		}

		setSaving( choice.id );
		setError( '' );
		setSaved( false );

		try {
			await choose( uuid, mode, value );
			setSelected( value );
			setSaved( true );
		} catch ( reason ) {
			setError(
				reason instanceof Error && reason.message !== ''
					? reason.message
					: 'The choice could not be saved. Try again.'
			);
		} finally {
			setSaving( null );
		}
	};

	return (
		<section className="mt-5 border-t border-surface-200 pt-5">
			<div className="flex flex-wrap items-baseline justify-between gap-2">
				<h3 className="m-0 text-sm font-semibold text-ink-900">
					Payment methods at checkout
				</h3>
				<a
					href={ dashboard }
					target="_blank"
					rel="noreferrer"
					className="text-[13px]"
				>
					Manage in Stripe
				</a>
			</div>
			<p className="m-0 mt-1 text-[13px] leading-relaxed text-ink-500">
				Which methods customers see when an order goes to this account
				with its { mode } keys. Stripe still shows only the ones that
				suit each order&rsquo;s currency and country.
			</p>

			{ failed ? (
				<Notice status="warning" className="mt-3">
					The payment methods could not be loaded. Reload the page to
					try again.
				</Notice>
			) : null }

			{ options === null && ! failed ? (
				<div className="mt-3 space-y-2">
					<Skeleton className="h-16 w-full" />
					<Skeleton className="h-16 w-full" />
				</div>
			) : null }

			{ options?.available === false ? (
				<p className="m-0 mt-3 rounded-lg bg-surface-50 px-3.5 py-2.5 text-[13px] text-ink-700">
					{ reasonText( options.reason ) }
				</p>
			) : null }

			{ options?.available ? (
				<div
					role="radiogroup"
					aria-label="Payment methods at checkout"
					className="mt-3 space-y-2"
				>
					{ options.choices.map( ( choice ) => {
						const value = choice.default ? '' : choice.id;
						const isSelected = value === selected;

						return (
							<button
								key={ choice.id }
								type="button"
								role="radio"
								aria-checked={ isSelected }
								disabled={ saving !== null }
								onClick={ () => void pick( choice ) }
								className={ `flex w-full cursor-pointer items-start gap-3 rounded-xl border px-4 py-3 text-left transition-colors disabled:cursor-wait ${
									isSelected
										? 'border-accent-500 bg-accent-50 ring-1 ring-accent-500'
										: 'border-surface-200 bg-surface-0 hover:border-accent-300'
								}` }
							>
								<span
									className={ `mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border ${
										isSelected
											? 'border-accent-500 bg-accent-500 text-white'
											: 'border-surface-300 bg-surface-0'
									}` }
								>
									{ isSelected ? (
										<Icon icon={ check } size={ 16 } />
									) : null }
								</span>
								<span className="min-w-0 flex-1">
									<span className="flex flex-wrap items-center gap-2 text-sm font-medium text-ink-900">
										{ choice.name || choice.id }
										{ choice.default ? (
											<span className="prwc-badge prwc-badge-neutral">
												Account default
											</span>
										) : null }
										{ saving === choice.id ? (
											<span className="text-[12px] font-normal text-ink-500">
												Saving…
											</span>
										) : null }
									</span>
									<span className="mt-1.5 flex flex-wrap gap-1">
										{ choice.methods.length === 0 ? (
											<span className="text-[12px] text-ink-500">
												No methods turned on
											</span>
										) : (
											choice.methods.map( ( method ) => (
												<span
													key={ method }
													className="rounded-md bg-surface-100 px-1.5 py-0.5 text-[12px] text-ink-700"
												>
													{ methodName( method ) }
												</span>
											) )
										) }
									</span>
								</span>
							</button>
						);
					} ) }
				</div>
			) : null }

			{ error !== '' ? (
				<Notice status="error" className="mt-3">
					{ error }
				</Notice>
			) : null }

			{ saved ? (
				<p
					className="m-0 mt-2 text-[13px] text-success-700"
					role="status"
				>
					Saved. Checkout uses these methods from the next order.
				</p>
			) : null }
		</section>
	);
}
