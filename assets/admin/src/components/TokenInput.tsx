/**
 * A list of short codes, entered one at a time.
 *
 * Replaces the comma-separated text box the rule builder used to have, which
 * had three problems worth naming: you could not tell whether a trailing comma
 * mattered, a typo looked identical to a valid entry until the rule silently
 * failed to match, and nothing told you what a valid entry looked like.
 *
 * Each token is validated as it is committed, so "USDD" is refused at the
 * point of typing rather than at the point of a payment not routing. Enter and
 * comma both commit; Backspace on an empty field removes the last token, which
 * is the behaviour people expect from anything shaped like this.
 */

import { useState } from 'react';
import { Icon, closeSmall } from '@wordpress/icons';

interface Props {
	id: string;
	values: string[];
	onChange: ( values: string[] ) => void;
	placeholder?: string;
	/** Expected length, used for both validation and the hint. */
	codeLength?: number;
	suggestions?: string[];
}

export function TokenInput( {
	id,
	values,
	onChange,
	placeholder,
	codeLength,
	suggestions = [],
}: Props ) {
	const [ draft, setDraft ] = useState( '' );
	const [ error, setError ] = useState< string | null >( null );

	const commit = ( raw: string ) => {
		const token = raw.trim().toUpperCase();

		if ( token === '' ) {
			return;
		}

		if ( codeLength !== undefined ) {
			if ( ! new RegExp( `^[A-Z]{${ codeLength }}$` ).test( token ) ) {
				setError(
					`"${ token }" is not a ${ codeLength }-letter code.`
				);

				return;
			}
		}

		if ( values.includes( token ) ) {
			// Silently ignored rather than an error: adding something twice is
			// a slip, not a mistake worth a message.
			setDraft( '' );

			return;
		}

		setError( null );
		setDraft( '' );
		onChange( [ ...values, token ] );
	};

	const remove = ( token: string ) => {
		setError( null );
		onChange( values.filter( ( value ) => value !== token ) );
	};

	return (
		<div>
			<div className="flex min-h-[2.375rem] flex-wrap items-center gap-1.5 rounded-md border border-surface-300 bg-white px-2 py-1.5 shadow-sm focus-within:border-accent-500 focus-within:ring-1 focus-within:ring-brand-500">
				{ values.map( ( token ) => (
					<span className="prwc-chip" key={ token }>
						{ token }
						<button
							type="button"
							className="prwc-chip-remove"
							aria-label={ `Remove ${ token }` }
							onClick={ () => remove( token ) }
						>
							<Icon icon={ closeSmall } size={ 14 } />
						</button>
					</span>
				) ) }

				<input
					id={ id }
					type="text"
					className="min-w-[6rem] flex-1 border-0 p-0.5 text-sm text-ink-900 placeholder:text-ink-500 focus:outline-none focus:ring-0"
					value={ draft }
					placeholder={ values.length === 0 ? placeholder : '' }
					list={ suggestions.length > 0 ? `${ id }-list` : undefined }
					onChange={ ( event ) => {
						const next = event.target.value;

						// A comma is a commit rather than a character, so
						// pasting "USD, EUR" does the obvious thing.
						if ( next.includes( ',' ) ) {
							next.split( ',' ).forEach( ( part ) =>
								commit( part )
							);

							return;
						}

						setDraft( next );
						setError( null );
					} }
					onKeyDown={ ( event ) => {
						if ( event.key === 'Enter' ) {
							// Otherwise Enter submits the form with the token
							// still sitting uncommitted in the box.
							event.preventDefault();
							commit( draft );

							return;
						}

						if (
							event.key === 'Backspace' &&
							draft === '' &&
							values.length > 0
						) {
							remove( values[ values.length - 1 ] as string );
						}
					} }
					onBlur={ () => commit( draft ) }
				/>
			</div>

			{ suggestions.length > 0 ? (
				<datalist id={ `${ id }-list` }>
					{ suggestions.map( ( suggestion ) => (
						<option key={ suggestion } value={ suggestion } />
					) ) }
				</datalist>
			) : null }

			{ error ? (
				<p className="mt-1 text-xs text-danger-500">{ error }</p>
			) : null }
		</div>
	);
}
