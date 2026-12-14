/**
 * Form controls.
 *
 * The bare <input>/<select> styling lives in style.css's base layer rather
 * than here, because wp-admin styles those elements globally and the scoped
 * base rules are what win. These wrappers add the label, hint and spacing.
 *
 * `onChange` hands over the value, not the event. That is the shape every
 * call site here was already written against, and the event is almost never
 * what the caller wanted.
 */

import { forwardRef } from 'react';
import { cn } from '@/lib/utils';
import { Switch } from '@/components/ui/switch';

interface FieldProps {
	label?: string;
	hint?: React.ReactNode;
	required?: boolean;
	htmlFor?: string;
	className?: string;
	children: React.ReactNode;
}

export function Field( {
	label,
	hint,
	required,
	htmlFor,
	className,
	children,
}: FieldProps ) {
	return (
		<div className={ className }>
			{ label ? (
				<label className="prwc-label" htmlFor={ htmlFor }>
					{ label }
					{ required ? (
						<span className="ml-0.5 text-danger-700">*</span>
					) : null }
				</label>
			) : null }
			{ children }
			{ hint ? <span className="prwc-hint">{ hint }</span> : null }
		</div>
	);
}

type InputProps = Omit<
	React.InputHTMLAttributes< HTMLInputElement >,
	'onChange'
> & {
	label?: string;
	/** Alias of `hint`, for parity with the control this replaced. */
	help?: React.ReactNode;
	hint?: React.ReactNode;
	required?: boolean;
	onChange?: ( value: string ) => void;
};

export const Input = forwardRef< HTMLInputElement, InputProps >( function Input(
	{ label, help, hint, required, id, className, onChange, ...rest },
	ref
) {
	return (
		<Field
			label={ label }
			hint={ hint ?? help }
			required={ required }
			htmlFor={ id }
		>
			<input
				ref={ ref }
				id={ id }
				// Explicit, though it is the default, so the element carries
				// the attribute a stylesheet can select on. Callers passing
				// their own type still win, because rest spreads after this.
				type="text"
				className={ cn( className ) }
				onChange={ ( event ) => onChange?.( event.target.value ) }
				{ ...rest }
			/>
		</Field>
	);
} );

interface ToggleProps {
	label: string;
	help?: React.ReactNode;
	hint?: React.ReactNode;
	checked: boolean;
	onChange: ( checked: boolean ) => void;
}

/**
 * A switch rather than a checkbox.
 *
 * Built rather than imported: wp-admin's own checkbox styling is light-themed
 * and fights the panel, and the registry has no plain toggle.
 * @param root0
 * @param root0.label
 * @param root0.help
 * @param root0.hint
 * @param root0.checked
 * @param root0.onChange
 */
export function Toggle( {
	label,
	help,
	hint,
	checked,
	onChange,
}: ToggleProps ) {
	const description = hint ?? help;

	/*
	 * The whole row is one control.
	 *
	 * Previously the switch was a button beside a plain text label, so only
	 * the 36px track was clickable -- and wrapping it in a <label> to fix
	 * that is invalid, because a label must point at a real form control,
	 * which a role="switch" button is not. Making the row itself the button
	 * gives one focusable thing, named by the text inside it, clickable
	 * across its full width.
	 *
	 * The knob is a flex child that translates, not an absolutely positioned
	 * one. Absolute positioning made it depend on the track actually being a
	 * containing block, and when that did not hold the knob escaped and
	 * landed on the label, eating its first letter.
	 */

	return (
		<button
			type="button"
			role="switch"
			aria-checked={ checked }
			onClick={ () => onChange( ! checked ) }
			className="flex w-full cursor-pointer items-start gap-3 rounded-xl border border-surface-200 bg-surface-50/60 p-4 text-left transition-colors hover:border-accent-200"
		>
			<span className="mt-0.5 shrink-0">
				<Switch
					checked={ checked }
					label={ label }
					onChange={ onChange }
				/>
			</span>
			<span className="min-w-0 flex-1">
				<span className="block text-sm font-medium text-ink-900">
					{ label }
				</span>
				{ description ? (
					<span className="prwc-hint">{ description }</span>
				) : null }
			</span>
		</button>
	);
}
