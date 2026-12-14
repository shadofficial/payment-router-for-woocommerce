/**
 * The panel surface everything sits on.
 */

import { cn } from '@/lib/utils';

export function Card( {
	className,
	children,
	size,
	...rest
}: React.HTMLAttributes< HTMLDivElement > & { size?: string } ) {
	// `size` is accepted and ignored: the panel has one card size, and taking
	// the prop keeps call sites that were written against the previous
	// component from needing an edit each.
	void size;

	return (
		<div className={ cn( 'prwc-card', className ) } { ...rest }>
			{ children }
		</div>
	);
}

export function CardBody( {
	className,
	children,
	...rest
}: React.HTMLAttributes< HTMLDivElement > ) {
	return (
		<div className={ cn( 'p-5', className ) } { ...rest }>
			{ children }
		</div>
	);
}

export function CardHeader( {
	className,
	children,
	...rest
}: React.HTMLAttributes< HTMLDivElement > ) {
	return (
		<div
			className={ cn(
				'border-b border-surface-200 px-5 py-4',
				className
			) }
			{ ...rest }
		>
			{ children }
		</div>
	);
}

export function CardFooter( {
	className,
	children,
	...rest
}: React.HTMLAttributes< HTMLDivElement > ) {
	return (
		<div
			className={ cn(
				'flex items-center gap-2 border-t border-surface-200 px-5 py-4',
				className
			) }
			{ ...rest }
		>
			{ children }
		</div>
	);
}
