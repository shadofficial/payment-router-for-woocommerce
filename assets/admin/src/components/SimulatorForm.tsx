/**
 * Describe a cart to route.
 *
 * Shared by the Simulator page and the rule editor's test panel, so "what
 * would this cart do" is asked the same way in both places and cannot drift.
 *
 * Laid out in three columns rather than six: at six, every field was a
 * three-character box under a label wider than itself. The inputs also
 * carried `components-text-control__input`, left over from a version of this
 * screen built on @wordpress/components — a class this bundle does not
 * define, so they were styled only by whatever wp-admin happened to apply.
 */

import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardBody } from '@/components/ui/card';
import { CodeSelect } from '@/components/ui/code-select';
import { Picker } from '@/components/ui/picker';
import { tool } from '@wordpress/icons';

interface Props {
	storeCurrency: string;
	/** code => name, for the pickers. Empty renders a plain text box. */
	countries?: Record< string, string >;
	currencies?: Record< string, string >;
	categories?: Record< string, string >;
	/** Used by the "typical cart" preset. Optional: the rule editor has none. */
	storeCountry?: string;
	onSimulate: ( payload: Record< string, unknown > ) => Promise< void >;
}

export function SimulatorForm( {
	storeCurrency,
	countries = {},
	currencies = {},
	categories = {},
	storeCountry = '',
	onSimulate,
}: Props ) {
	const [ currency, setCurrency ] = useState( storeCurrency );
	const [ total, setTotal ] = useState( '100.00' );
	const [ billingCountry, setBillingCountry ] = useState( '' );
	const [ shippingCountry, setShippingCountry ] = useState( '' );
	const [ categoryIds, setCategoryIds ] = useState< string[] >( [] );
	const [ itemCount, setItemCount ] = useState( '1' );
	const [ running, setRunning ] = useState( false );

	const field =
		'w-full rounded-md border border-surface-300 bg-surface-0 px-3 text-sm';

	return (
		<Card>
			<CardBody>
				<form
					onSubmit={ async ( event ) => {
						event.preventDefault();
						setRunning( true );

						try {
							await onSimulate( {
								currency,
								total,
								billing_country: billingCountry,
								shipping_country: shippingCountry,
								product_category_ids: categoryIds.map(
									( item ) => Number( item )
								),
								item_count: Number( itemCount ),
							} );
						} finally {
							setRunning( false );
						}
					} }
				>
					<div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
						<div>
							<label
								htmlFor="prwc-sim-currency"
								className="prwc-label"
							>
								Currency
							</label>
							<Picker
								id="prwc-sim-currency"
								value={ currency }
								options={ Object.entries( currencies ).map(
									( [ code, name ] ) => ( {
										label: code,
										value: code,
										description: name,
									} )
								) }
								onChange={ setCurrency }
							/>
						</div>

						<div>
							<label
								htmlFor="prwc-sim-total"
								className="prwc-label"
							>
								Cart total
							</label>
							<input
								id="prwc-sim-total"
								type="text"
								className={ field }
								value={ total }
								onChange={ ( event ) =>
									setTotal( event.target.value )
								}
							/>
						</div>

						<div>
							<label
								htmlFor="prwc-sim-items"
								className="prwc-label"
							>
								Items
							</label>
							<input
								id="prwc-sim-items"
								type="number"
								min="0"
								className={ field }
								value={ itemCount }
								onChange={ ( event ) =>
									setItemCount( event.target.value )
								}
							/>
						</div>

						<div>
							<label
								htmlFor="prwc-sim-billing"
								className="prwc-label"
							>
								Billing country
							</label>
							<Picker
								id="prwc-sim-billing"
								value={ billingCountry }
								placeholder="Not known yet"
								options={ [
									{
										label: 'Not known yet',
										value: '',
										description:
											'Tests an early checkout, before an address is entered',
									},
									...Object.entries( countries ).map(
										( [ code, name ] ) => ( {
											label: name,
											value: code,
										} )
									),
								] }
								onChange={ setBillingCountry }
							/>
							{ /* Worth saying, because it is a real routing
							     case rather than a gap in the form: an account
							     restricted by country refuses a cart whose
							     country is still unknown. */ }
							<span className="prwc-hint">
								Leave empty to test an early checkout, before
								the customer has entered an address.
							</span>
						</div>

						<div>
							<label
								htmlFor="prwc-sim-shipping"
								className="prwc-label"
							>
								Shipping country
							</label>
							<Picker
								id="prwc-sim-shipping"
								value={ shippingCountry }
								placeholder="Not known yet"
								options={ [
									{
										label: 'Not known yet',
										value: '',
										description:
											'Tests an early checkout, before an address is entered',
									},
									...Object.entries( countries ).map(
										( [ code, name ] ) => ( {
											label: name,
											value: code,
										} )
									),
								] }
								onChange={ setShippingCountry }
							/>
						</div>

						<div>
							<label
								htmlFor="prwc-sim-categories"
								className="prwc-label"
							>
								Product categories
							</label>
							<CodeSelect
								id="prwc-sim-categories"
								options={ categories }
								values={ categoryIds }
								placeholder="Search categories"
								emptyLabel="This store has no product categories yet."
								onChange={ setCategoryIds }
							/>
							<span className="prwc-hint">
								Pick the categories a cart would contain.
							</span>
						</div>
					</div>

					<div className="mt-5 flex flex-wrap items-center gap-3 border-t border-surface-200 pt-4">
						<Button
							type="submit"
							variant="primary"
							icon={ tool }
							busy={ running }
							disabled={ running }
						>
							{ running ? 'Simulating…' : 'Simulate' }
						</Button>

						{ /* The one-click version of the question merchants
						     actually arrive with: "why does my own checkout
						     show no payment method?" Fills the form with a
						     cart this store would really receive. */ }
						{ storeCountry !== '' || storeCurrency !== '' ? (
							<Button
								variant="secondary"
								onClick={ () => {
									setCurrency( storeCurrency );
									setBillingCountry( storeCountry );
									setShippingCountry( storeCountry );
								} }
							>
								Use a typical cart for this store
							</Button>
						) : null }

						<span className="prwc-hint !mt-0">
							Nothing is saved and no order is created.
						</span>
					</div>
				</form>
			</CardBody>
		</Card>
	);
}
