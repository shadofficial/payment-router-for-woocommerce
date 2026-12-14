/**
 * An on/off control, as the thing itself rather than a row around it.
 *
 * Extracted so a list row and a labelled form field use one control. Toggle
 * (in field.tsx) is this plus a label and description, sized for a form; this
 * is the switch alone, for places where the surrounding row already says what
 * it governs.
 *
 * Why a switch and not a button reading "Pause" / "Resume": a button labelled
 * with a verb makes the reader infer the current state from the action, and
 * "Pause" is equally readable as "this is paused" and "press to pause". A
 * switch shows the state and implies the action, which is the way round that
 * needs no thinking about. It is also what WooCommerce uses to enable and
 * disable payment methods, so the gesture is already familiar.
 *
 * `busy` matters more here than it looks. Flipping a rule is a server round
 * trip; without it the switch sits in its old position until the response
 * lands, which reads as "the click did nothing" and gets clicked again.
 */

import { cn } from '@/lib/utils';

interface Props {
	checked: boolean;
	/** Names the switch for screen readers, e.g. "Enable the rule EU orders". */
	label: string;
	busy?: boolean;
	disabled?: boolean;
	size?: 'small' | 'default';
	onChange: ( checked: boolean ) => void;
}

export function Switch( {
	checked,
	label,
	busy = false,
	disabled = false,
	size = 'default',
	onChange,
}: Props ) {
	const small = size === 'small';

	// Flattened rather than nested in the className: the knob's travel is
	// the track width less its own width and the padding, so it is a
	// property of the size, not a branch at the point of use.
	const travel = small ? 'translate-x-4' : 'translate-x-5';

	return (
		<button
			type="button"
			role="switch"
			aria-checked={ checked }
			aria-label={ label }
			title={ label }
			disabled={ disabled || busy }
			onClick={ () => onChange( ! checked ) }
			className={ cn(
				'inline-flex shrink-0 cursor-pointer items-center rounded-full p-0.5 transition-colors',
				small ? 'h-5 w-9' : 'h-6 w-11',
				checked ? 'bg-accent-500' : 'bg-surface-300',
				( disabled || busy ) && 'cursor-not-allowed opacity-60'
			) }
		>
			<span
				className={ cn(
					'rounded-full bg-white shadow-sm transition-transform duration-150',
					small ? 'h-4 w-4' : 'h-5 w-5',
					// Moves on click, before the server has answered. The
					// request is reloaded from the server either way, so an
					// optimistic position is corrected rather than trusted.
					checked ? travel : 'translate-x-0',
					busy && 'animate-pulse'
				) }
			/>
		</button>
	);
}
