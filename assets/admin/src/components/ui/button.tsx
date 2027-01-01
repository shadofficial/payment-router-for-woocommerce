/**
 * Buttons.
 *
 * Variants rather than a className grab-bag, so "primary" means one thing
 * across the screen. `cn` is the registry's merge helper, which lets a caller
 * override a default class rather than fighting it with specificity.
 */

import { forwardRef } from 'react';
import { cn } from '@/lib/utils';
import { Icon } from '@wordpress/icons';

type Variant = 'primary' | 'secondary' | 'danger' | 'destructive' | 'ghost';

interface Props extends React.ButtonHTMLAttributes< HTMLButtonElement > {
	variant?: Variant;
	/** An @wordpress/icons export. */
	icon?: unknown;
	iconOnly?: boolean;
	busy?: boolean;
	/** Forces the danger variant, for parity with the control this replaced. */
	isDestructive?: boolean;
	size?: 'small' | 'default';
	/** Accessible name for an icon-only button. */
	label?: string;
	/** Accepted and ignored; `label` already renders a native tooltip. */
	showTooltip?: boolean;
}

const variants: Record< Variant, string > = {
	primary: 'prwc-btn-primary',
	secondary: 'prwc-btn-secondary',
	danger: 'prwc-btn-danger',
	// Filled rather than outlined, for the confirming action in a dialog the
	// reader opened on purpose. `danger` stays the quiet outline used for
	// delete affordances sitting in a row of other buttons.
	destructive: 'prwc-btn-destructive',
	ghost: 'prwc-btn-ghost',
};

/**
 * The spinner-or-icon slot, split out so the button body stays a flat
 * expression rather than a nested ternary.
 * @param root0
 * @param root0.busy
 * @param root0.icon
 */
function Adornment( { busy, icon }: { busy: boolean; icon?: unknown } ) {
	if ( busy ) {
		return (
			<span className="h-3.5 w-3.5 animate-spin rounded-full border-[1.5px] border-current border-t-transparent" />
		);
	}

	if ( icon ) {
		// Never shrunk. A small icon-only button (the rule reorder arrows)
		// has less room inside its padding than the icon is wide, and
		// flexbox squeezed the icon to a 6px sliver that read as a dot.
		return <Icon icon={ icon as never } size={ 16 } className="shrink-0" />;
	}

	return null;
}

export const Button = forwardRef< HTMLButtonElement, Props >( function Button(
	{
		variant = 'secondary',
		icon,
		iconOnly = false,
		busy = false,
		isDestructive = false,
		size = 'default',
		label,
		showTooltip,
		className,
		children,
		type = 'button',
		...rest
	},
	ref
) {
	void showTooltip;

	const resolved: Variant = isDestructive ? 'danger' : variant;
	const bare = icon !== undefined && ! children;

	return (
		<button
			ref={ ref }
			// eslint-disable-next-line react/button-has-type
			type={ type }
			aria-label={ label }
			title={ label }
			className={ cn(
				'prwc-btn',
				variants[ resolved ],
				( iconOnly || bare ) && 'px-2',
				size === 'small' && 'px-2 py-1 text-xs',
				className
			) }
			{ ...rest }
		>
			<Adornment busy={ busy } icon={ icon } />
			{ children }
		</button>
	);
} );
