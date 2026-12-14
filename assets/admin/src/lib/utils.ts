/**
 * Class-name merge helper.
 *
 * Every component pulled from the Aceternity / shadcn registry imports `cn`
 * from this exact path, so it lives here rather than anywhere more natural.
 * clsx resolves conditionals; tailwind-merge then drops earlier Tailwind
 * classes that a later one overrides, which is what lets a component take a
 * `className` prop that genuinely wins over its own defaults.
 */

import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn( ...inputs: ClassValue[] ) {
	return twMerge( clsx( inputs ) );
}
