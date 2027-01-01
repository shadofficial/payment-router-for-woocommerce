/**
 * Renders a condition's value form from its schema alone.
 *
 * This is the component that makes the builder generic. It has no knowledge of
 * currencies, countries or order totals -- it reads the `fields` map that
 * GET /conditions returned and renders an input per field. An add-on that
 * registers a condition gets a working editor here without shipping any UI.
 *
 * The consequence worth stating: this file must never grow a special case
 * keyed on a condition id. The moment it does, built-in conditions and add-on
 * conditions stop being the same thing, and add-ons become second class.
 *
 * It may, and does, branch on the schema's own `format` -- `currency-code`
 * renders as validated chips rather than free text. That is different in kind:
 * an add-on declaring `format: 'currency-code'` gets the same treatment, so
 * the behaviour is still earned by declaration rather than granted by name.
 *
 * Form controls are this plugin's own (Picker, Input, CodeSelect),
 * the same ones every other settings screen in wp-admin and WooCommerce is
 * built from -- there is no bespoke input styling left to drift out of sync
 * with them.
 */

import { Input } from '@/components/ui/field';
import { Picker } from '@/components/ui/picker';
import type { ConditionSchema, SchemaField } from '@/types';
import { TokenInput } from './TokenInput';
import { CodeSelect } from '@/components/ui/code-select';

interface Props {
	schema: ConditionSchema;
	value: Record< string, unknown >;
	onChange: ( value: Record< string, unknown > ) => void;
	storeCurrency: string;
	countries: Record< string, string >;
	currencies: Record< string, string >;
	categories: Record< string, string >;
}

/**
 * Whether a field applies, given what the rest of the form currently says.
 *
 * Drives `appliesTo` -- the upper bound of an amount range is irrelevant
 * unless the operator is "between", and showing it anyway invites someone to
 * fill in a value that will be ignored.
 *
 * @param field Schema for the field.
 * @param value Current value of the whole condition.
 * @return Whether to render it.
 */
function applies(
	field: SchemaField,
	value: Record< string, unknown >
): boolean {
	if ( ! field.appliesTo ) {
		return true;
	}

	return Object.entries( field.appliesTo ).every(
		( [ key, expected ] ) => value[ key ] === expected
	);
}

/**
 * An example of what the field wants, rather than an empty box.
 *
 * @param field         Schema for the field.
 * @param storeCurrency The store's own currency.
 * @return Placeholder text.
 */
function placeholderFor( field: SchemaField, storeCurrency: string ): string {
	if ( field.format === 'decimal' ) {
		return '100.00';
	}

	if ( field.format === 'currency-code' ) {
		return storeCurrency;
	}

	return '';
}

function asStrings( value: unknown ): string[] {
	return Array.isArray( value )
		? value.map( ( item ) => String( item ) )
		: [];
}

/**
 * Turn a schema enum value into something a merchant can act on.
 *
 * These are stored values -- `billing`, `either`, `any` -- and were rendered
 * raw. "Address to test: either" asks the reader to work out either *what*,
 * which is the exact confusion this field causes: a rule about countries
 * says nothing about whose address it means.
 *
 * Unknown values fall back to the raw string with its first letter raised,
 * so an add-on contributing its own enum still reads tolerably without this
 * file knowing about it.
 *
 * @param value The stored enum value.
 */
function humanise( value: string ): string {
	const known: Record< string, string > = {
		billing: 'Billing address',
		shipping: 'Shipping address',
		either: 'Billing or shipping address',
		any: 'Any of them',
		all: 'All of them',
		none: 'None of them',
		// Order total comparisons, which arrived as their codes ("Gte").
		gt: 'More than',
		gte: 'At least',
		lt: 'Less than',
		lte: 'At most',
		eq: 'Exactly',
		between: 'Between',
	};

	return known[ value ] ?? value.charAt( 0 ).toUpperCase() + value.slice( 1 );
}

export function ConditionFields( {
	schema,
	value,
	onChange,
	storeCurrency,
	countries,
	currencies,
	categories,
}: Props ) {
	const set = ( key: string, next: unknown ) => {
		onChange( { ...value, [ key ]: next } );
	};

	const entries = Object.entries( schema.fields );

	// An amount comparison is one thought -- "at least 100 USD" -- and reading
	// it as three stacked fields makes it feel like three. Grouped onto one
	// row when the schema shows that shape, which it does by declaring an
	// operator alongside a decimal amount.
	const isAmountShape =
		schema.fields.operator?.enum !== undefined &&
		schema.fields.amount?.format === 'decimal';

	return (
		<div
			className={
				isAmountShape ? 'flex flex-wrap items-start gap-3' : 'space-y-3'
			}
		>
			{ entries.map( ( [ key, field ] ) => {
				if ( ! applies( field, value ) ) {
					return null;
				}

				const id = `prwc-field-${ key }`;
				const label = `${ field.label ?? key }${
					field.required ? ' *' : ''
				}`;
				const current = value[ key ];
				const wrapperClass = isAmountShape ? 'w-36 shrink-0' : '';

				if (
					field.type === 'array' &&
					field.items?.format === 'currency-code'
				) {
					return (
						<div key={ key } className={ wrapperClass }>
							<label htmlFor={ id } className="prwc-label">
								{ label }
							</label>
							<CodeSelect
								id={ id }
								options={ currencies }
								values={ asStrings( current ) }
								placeholder="Search currencies"
								onChange={ ( next ) => set( key, next ) }
							/>
							{ field.help ? (
								<span className="prwc-hint">
									{ field.help }
								</span>
							) : null }
						</div>
					);
				}

				if (
					field.type === 'array' &&
					field.items?.format === 'country-code'
				) {
					return (
						<div key={ key } className={ wrapperClass }>
							<label htmlFor={ id } className="prwc-label">
								{ label }
							</label>
							<CodeSelect
								id={ id }
								options={ countries }
								values={ asStrings( current ) }
								placeholder="Search countries"
								onChange={ ( next ) => set( key, next ) }
							/>
							{ field.help ? (
								<span className="prwc-hint">
									{ field.help }
								</span>
							) : null }
						</div>
					);
				}

				// Driven by the format the condition declares, exactly as the
				// country and currency fields are -- so an add-on that says
				// its field holds category ids gets the picker too, without
				// this file knowing the add-on exists.
				if (
					field.type === 'array' &&
					field.items?.format === 'product-category-id'
				) {
					return (
						<div key={ key } className={ wrapperClass }>
							<label htmlFor={ id } className="prwc-label">
								{ label }
							</label>
							<CodeSelect
								id={ id }
								options={ categories }
								values={ asStrings( current ) }
								placeholder="Search categories"
								emptyLabel="This store has no product categories yet."
								// Stored as numbers. The id is what the engine
								// matches on, so a renamed category keeps
								// routing exactly as it did.
								onChange={ ( next ) =>
									set(
										key,
										next.map( ( item ) => Number( item ) )
									)
								}
							/>
							{ field.help ? (
								<span className="prwc-hint">
									{ field.help }
								</span>
							) : null }
						</div>
					);
				}

				if ( field.type === 'array' ) {
					return (
						<div key={ key } className={ wrapperClass }>
							<label htmlFor={ id } className="prwc-label">
								{ label }
							</label>
							<TokenInput
								id={ id }
								values={ asStrings( current ) }
								placeholder="Add, then Enter"
								onChange={ ( next ) =>
									set(
										key,
										field.items?.type === 'integer'
											? next.map( ( item ) =>
													Number( item )
											  )
											: next
									)
								}
							/>
							{ field.help ? (
								<span className="prwc-hint">
									{ field.help }
								</span>
							) : null }
						</div>
					);
				}

				if ( field.type === 'string' && field.enum ) {
					return (
						<div key={ key } className={ wrapperClass }>
							<Picker
								id={ id }
								label={ label }
								help={ field.help }
								value={
									typeof current === 'string'
										? current
										: field.default ?? ''
								}
								options={ field.enum.map( ( option ) => ( {
									label: humanise( option ),
									value: option,
								} ) ) }
								onChange={ ( next ) => set( key, next ) }
							/>
						</div>
					);
				}

				if ( field.type === 'string' ) {
					return (
						<div key={ key } className={ wrapperClass }>
							<Input
								label={ label }
								help={ field.help }
								value={
									typeof current === 'string' ? current : ''
								}
								placeholder={ placeholderFor(
									field,
									storeCurrency
								) }
								onChange={ ( next ) => set( key, next ) }
							/>
						</div>
					);
				}

				if ( field.type === 'integer' ) {
					return (
						<div key={ key } className={ wrapperClass }>
							<Input
								type="number"
								label={ label }
								help={ field.help }
								value={
									typeof current === 'number'
										? String( current )
										: ''
								}
								onChange={ ( next ) =>
									set( key, Number( next ) )
								}
							/>
						</div>
					);
				}

				return null;
			} ) }
		</div>
	);
}
