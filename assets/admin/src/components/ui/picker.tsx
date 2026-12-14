/**
 * The single-select dropdown, used everywhere one is needed.
 *
 * There were three kinds on this screen at once: native selects in the
 * condition builder and the simulator, a hand-built one for providers, and
 * the searchable CodeSelect for countries and currencies. They had different
 * heights, corners, focus rings and open-states, so a form could show two
 * dropdowns side by side that plainly came from different places.
 *
 * This matches CodeSelect deliberately -- same control box, same popover,
 * same highlight -- so a single-choice field and a multiple-choice field
 * look like relatives rather than strangers. CodeSelect keeps its own file
 * because its behaviour is genuinely different: chips, and a search that
 * never goes away.
 *
 * Search appears only past a threshold. A field with three options does not
 * need a box to filter them, and showing one implies the list is longer than
 * it is.
 */

import { useEffect, useMemo, useRef, useState } from 'react';
import { Icon, check, chevronDown, search } from '@wordpress/icons';
import { cn } from '@/lib/utils';

export interface PickerOption {
	value: string;
	label: string;
	/** A second line, for options that need explaining. */
	description?: string;
	disabled?: boolean;
}

interface Props {
	id?: string;
	label?: string;
	help?: React.ReactNode;
	value: string;
	options: PickerOption[];
	placeholder?: string;
	/** Defaults to appearing once the list is long enough to need it. */
	searchable?: boolean;
	/** Rendered inside the popover, below the list. */
	footer?: React.ReactNode;
	/** Replaces the default row rendering. */
	renderOption?: (
		option: PickerOption,
		selected: boolean
	) => React.ReactNode;
	onChange: ( value: string ) => void;
}

const SEARCH_THRESHOLD = 8;

export function Picker( {
	id,
	label,
	help,
	value,
	options,
	placeholder = 'Choose…',
	searchable,
	footer,
	renderOption,
	onChange,
}: Props ) {
	const [ open, setOpen ] = useState( false );
	const [ query, setQuery ] = useState( '' );
	const [ cursor, setCursor ] = useState( 0 );

	const wrapper = useRef< HTMLDivElement >( null );
	const field = useRef< HTMLInputElement >( null );

	const showSearch = searchable ?? options.length > SEARCH_THRESHOLD;

	const matches = useMemo( () => {
		const needle = query.trim().toLowerCase();

		if ( needle === '' ) {
			return options;
		}

		return options.filter(
			( option ) =>
				option.label.toLowerCase().includes( needle ) ||
				option.value.toLowerCase().includes( needle )
		);
	}, [ options, query ] );

	const selected = options.find( ( option ) => option.value === value );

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

	// Opening puts the highlight on what is already chosen. Starting at the
	// top would mean the first arrow press moves away from the current
	// selection rather than along from it.
	const openList = () => {
		const index = options.findIndex( ( option ) => option.value === value );

		setCursor( index === -1 ? 0 : index );
		setQuery( '' );
		setOpen( true );
		window.setTimeout( () => field.current?.focus(), 0 );
	};

	const choose = ( option: PickerOption ) => {
		if ( option.disabled ) {
			return;
		}

		onChange( option.value );
		setOpen( false );
	};

	const onKeyDown = ( event: React.KeyboardEvent ) => {
		if ( event.key === 'Escape' ) {
			setOpen( false );

			return;
		}

		if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
			event.preventDefault();

			if ( ! open ) {
				openList();

				return;
			}

			if ( matches.length === 0 ) {
				return;
			}

			const step = event.key === 'ArrowDown' ? 1 : -1;

			// Skips disabled rows rather than landing on one and doing
			// nothing when it is chosen.
			setCursor( ( current ) => {
				let next = current;

				for ( let i = 0; i < matches.length; i++ ) {
					next = ( next + step + matches.length ) % matches.length;

					if ( ! matches[ next ]?.disabled ) {
						return next;
					}
				}

				return current;
			} );

			return;
		}

		if ( event.key === 'Enter' ) {
			event.preventDefault();

			if ( ! open ) {
				openList();

				return;
			}

			const picked = matches[ cursor ];

			if ( picked ) {
				choose( picked );
			}
		}
	};

	const listId = id ? `${ id }-listbox` : undefined;

	return (
		<div>
			{ label ? (
				<span
					className="prwc-label"
					id={ id ? `${ id }-label` : undefined }
				>
					{ label }
				</span>
			) : null }

			<div ref={ wrapper } className="relative">
				<button
					type="button"
					id={ id }
					role="combobox"
					aria-expanded={ open }
					aria-haspopup="listbox"
					aria-controls={ listId }
					onClick={ () => ( open ? setOpen( false ) : openList() ) }
					onKeyDown={ onKeyDown }
					className={ cn(
						'flex w-full cursor-pointer items-center gap-2 rounded-lg border bg-surface-0 px-3 py-2.5 text-left transition-shadow',
						open
							? 'border-accent-500 shadow-[0_0_0_3px_color-mix(in_oklab,var(--color-ring)_30%,transparent)]'
							: 'border-surface-300 hover:border-accent-200'
					) }
				>
					<span className="min-w-0 flex-1">
						<span
							className={ cn(
								'block truncate text-sm',
								selected
									? 'font-medium text-ink-900'
									: 'text-ink-400'
							) }
						>
							{ selected?.label ?? placeholder }
						</span>
						{ selected?.description ? (
							<span className="mt-0.5 block truncate text-xs text-ink-500">
								{ selected.description }
							</span>
						) : null }
					</span>
					<Icon
						icon={ chevronDown as never }
						size={ 18 }
						className="shrink-0 text-ink-400"
					/>
				</button>

				{ /* The menu is sized to its contents, never narrower than
				     the trigger. It was w-full, so a picker in a narrow
				     column produced a narrow menu and truncated the options
				     inside it -- "Currency" arrived as "Curre...", which is
				     not a label anyone can choose from. Capped against the
				     viewport so a long option cannot push it off-screen. */ }
				{ open ? (
					<div className="absolute z-20 mt-1 w-max min-w-full max-w-[min(26rem,calc(100vw-3rem))] overflow-hidden rounded-xl border border-surface-200 bg-surface-0 shadow-[0_12px_32px_-8px_rgba(16,24,40,0.18)]">
						{ showSearch ? (
							<div className="flex items-center gap-2 border-b border-surface-200 px-3">
								<span className="shrink-0 text-ink-400">
									<Icon
										icon={ search as never }
										size={ 16 }
									/>
								</span>
								<input
									ref={ field }
									type="text"
									value={ query }
									placeholder="Search…"
									aria-label="Filter options"
									onChange={ ( event ) => {
										setQuery( event.target.value );
										setCursor( 0 );
									} }
									onKeyDown={ onKeyDown }
									className="!min-h-0 !border-0 !bg-transparent !px-0 !py-2.5 !shadow-none focus:!shadow-none"
								/>
							</div>
						) : null }

						<ul
							id={ listId }
							role="listbox"
							className="m-0 max-h-64 list-none overflow-auto p-1"
						>
							{ matches.length === 0 ? (
								<li className="px-3 py-2 text-[13px] text-ink-500">
									Nothing matches that.
								</li>
							) : (
								matches.map( ( option, index ) => {
									const isSelected = option.value === value;

									return (
										<li key={ option.value }>
											<button
												type="button"
												role="option"
												aria-selected={ isSelected }
												aria-disabled={
													option.disabled
												}
												onMouseEnter={ () =>
													setCursor( index )
												}
												onClick={ () =>
													choose( option )
												}
												className={ cn(
													'flex w-full items-center justify-between gap-3 rounded-lg px-3 py-2 text-left text-[13px]',
													option.disabled
														? 'cursor-not-allowed text-ink-400'
														: 'cursor-pointer',
													index === cursor &&
														! option.disabled
														? 'bg-accent-50 text-accent-700'
														: ''
												) }
											>
												{ renderOption ? (
													renderOption(
														option,
														isSelected
													)
												) : (
													<span className="min-w-0 flex-1">
														<span className="block truncate font-medium">
															{ option.label }
														</span>
														{ option.description ? (
															<span className="mt-0.5 block text-xs text-ink-500">
																{
																	option.description
																}
															</span>
														) : null }
													</span>
												) }

												{ isSelected ? (
													<Icon
														icon={ check as never }
														size={ 16 }
														className="shrink-0 text-accent-600"
													/>
												) : null }
											</button>
										</li>
									);
								} )
							) }
						</ul>

						{ footer }
					</div>
				) : null }
			</div>

			{ help ? <span className="prwc-hint">{ help }</span> : null }
		</div>
	);
}
