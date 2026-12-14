/**
 * Pick codes by name, from a list.
 *
 * Replaces a free-text token field for countries and currencies. That field
 * validated shape but not existence: "ZZ" is two letters and was accepted,
 * and the first sign of trouble was a rule that never matched. It also asked
 * the merchant to know that India is IN and that the Emirates are AE, which
 * is knowledge the store already has and should not be asking for.
 *
 * Behaves like the enhanced selects WooCommerce uses elsewhere, built here
 * rather than taken from Select2: this bundle would otherwise carry a jQuery
 * plugin and its stylesheet to render two fields.
 *
 * Search matches name or code, so "ind", "IN" and "India" all find the same
 * row. Keyboard throughout -- arrows move, Enter picks, Escape closes,
 * Backspace on an empty box removes the last chip.
 */

import { useEffect, useMemo, useRef, useState } from 'react';
import { Icon, chevronDown, closeSmall, search } from '@wordpress/icons';
import { cn } from '@/lib/utils';

interface Props {
	id: string;
	/** Everything selectable, as code => name. */
	options: Record< string, string >;
	values: string[];
	onChange: ( values: string[] ) => void;
	placeholder?: string;
	/** Shown when the list is empty, e.g. WooCommerce is not loaded. */
	emptyLabel?: string;
}

export function CodeSelect( {
	id,
	options,
	values,
	onChange,
	placeholder,
	emptyLabel = 'No options available.',
}: Props ) {
	const [ query, setQuery ] = useState( '' );
	const [ open, setOpen ] = useState( false );
	const [ cursor, setCursor ] = useState( 0 );

	const wrapper = useRef< HTMLDivElement >( null );
	const field = useRef< HTMLInputElement >( null );

	const matches = useMemo( () => {
		const needle = query.trim().toLowerCase();

		return Object.entries( options )
			.filter( ( [ code ] ) => ! values.includes( code ) )
			.filter(
				( [ code, name ] ) =>
					needle === '' ||
					code.toLowerCase().includes( needle ) ||
					name.toLowerCase().includes( needle )
			);
	}, [ options, values, query ] );

	// Keep the highlight inside the list as it is filtered down.
	useEffect( () => {
		setCursor( 0 );
	}, [ query ] );

	// Close when the pointer goes elsewhere. Listening on the document is
	// what makes this behave like a real menu rather than one that lingers.
	useEffect( () => {
		if ( ! open ) {
			return;
		}

		const doc = wrapper.current?.ownerDocument ?? document;

		const onPointerDown = ( event: Event ) => {
			const target = event.target;

			if (
				target instanceof Node &&
				wrapper.current &&
				! wrapper.current.contains( target )
			) {
				setOpen( false );
			}
		};

		doc.addEventListener( 'pointerdown', onPointerDown );

		return () => doc.removeEventListener( 'pointerdown', onPointerDown );
	}, [ open ] );

	const add = ( code: string ) => {
		if ( ! values.includes( code ) ) {
			onChange( [ ...values, code ] );
		}

		setQuery( '' );
		field.current?.focus();
	};

	const remove = ( code: string ) =>
		onChange( values.filter( ( value ) => value !== code ) );

	const onKeyDown = ( event: React.KeyboardEvent< HTMLInputElement > ) => {
		if ( event.key === 'Backspace' && query === '' && values.length > 0 ) {
			const last = values[ values.length - 1 ];

			if ( last !== undefined ) {
				remove( last );
			}

			return;
		}

		if ( event.key === 'Escape' ) {
			setOpen( false );

			return;
		}

		if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
			event.preventDefault();
			setOpen( true );

			const step = event.key === 'ArrowDown' ? 1 : -1;

			setCursor( ( current ) => {
				if ( matches.length === 0 ) {
					return 0;
				}

				return ( current + step + matches.length ) % matches.length;
			} );

			return;
		}

		if ( event.key === 'Enter' ) {
			// Never let this submit the form it sits in: the reader is
			// choosing a country, not saving the account.
			event.preventDefault();

			const picked = matches[ cursor ];

			if ( picked ) {
				add( picked[ 0 ] );
			}
		}
	};

	const listId = `${ id }-listbox`;

	return (
		<div ref={ wrapper } className="relative">
			<div
				className={ cn(
					'flex flex-wrap items-center gap-1.5 rounded-lg border bg-surface-0 p-2 transition-shadow',
					open
						? 'border-accent-500 shadow-[0_0_0_3px_color-mix(in_oklab,var(--color-ring)_30%,transparent)]'
						: 'border-surface-300'
				) }
			>
				{ values.map( ( code ) => (
					<span key={ code } className="prwc-chip">
						{ options[ code ] ?? code }
						<span className="opacity-60">{ code }</span>
						<button
							type="button"
							className="prwc-chip-remove"
							onClick={ () => remove( code ) }
						>
							<span className="sr-only">
								Remove { options[ code ] ?? code }
							</span>
							<Icon icon={ closeSmall as never } size={ 16 } />
						</button>
					</span>
				) ) }

				<span className="flex min-w-[9rem] flex-1 items-center gap-1.5 px-1">
					<span className="shrink-0 text-ink-400">
						<Icon icon={ search as never } size={ 16 } />
					</span>
					<input
						ref={ field }
						id={ id }
						type="text"
						role="combobox"
						aria-expanded={ open }
						aria-controls={ listId }
						aria-autocomplete="list"
						autoComplete="off"
						value={ query }
						placeholder={
							values.length === 0 ? placeholder : 'Add another…'
						}
						onFocus={ () => setOpen( true ) }
						onChange={ ( event ) => {
							setQuery( event.target.value );
							setOpen( true );
						} }
						onKeyDown={ onKeyDown }
						// The box around it is the control; this is just the
						// text cursor inside it.
						className="!min-h-0 !border-0 !bg-transparent !p-0 !shadow-none focus:!shadow-none"
					/>
					<Icon
						icon={ chevronDown as never }
						size={ 18 }
						className="shrink-0 text-ink-400"
					/>
				</span>
			</div>

			{ open ? (
				<ul
					id={ listId }
					role="listbox"
					className="absolute z-20 mt-1 max-h-64 w-max min-w-full max-w-[min(26rem,calc(100vw-3rem))] list-none overflow-auto rounded-xl border border-surface-200 bg-surface-0 p-1 shadow-[0_12px_32px_-8px_rgba(16,24,40,0.18)]"
				>
					{ matches.length === 0 ? (
						<li className="px-3 py-2 text-[13px] text-ink-500">
							{ Object.keys( options ).length === 0
								? emptyLabel
								: 'Nothing matches that.' }
						</li>
					) : (
						matches.map( ( [ code, name ], index ) => (
							<li key={ code }>
								<button
									type="button"
									role="option"
									aria-selected={ index === cursor }
									onMouseEnter={ () => setCursor( index ) }
									onClick={ () => add( code ) }
									className={ cn(
										'flex w-full cursor-pointer items-center justify-between gap-3 rounded-lg px-3 py-2 text-left text-[13px]',
										index === cursor
											? 'bg-accent-50 text-accent-700'
											: 'text-ink-900'
									) }
								>
									<span className="truncate">{ name }</span>
									<span className="shrink-0 font-mono text-xs text-ink-500">
										{ code }
									</span>
								</button>
							</li>
						) )
					) }
				</ul>
			) : null }
		</div>
	);
}
