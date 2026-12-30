/**
 * The section nav.
 *
 * Not the registry's `Tabs` component: that one owns its own active state and
 * reorders the tab array on selection, which cannot express a URL. This
 * screen routes on the hash so a rule can be linked to, so the tabs are
 * anchors and the active one is derived from the route.
 *
 * What is borrowed is the idiom -- a single shared indicator that animates
 * between tabs via `layoutId` rather than each tab fading its own background.
 * One element moving reads as one control; four cross-fading reads as four.
 */

import { motion } from 'motion/react';
import { cn } from '@/lib/utils';

export interface TabItem {
	id: string;
	label: string;
	href: string;
	/**
	 * Intercepts the click for same-page navigation.
	 *
	 * The href stays real so the tab can be opened in a new tab, copied or
	 * bookmarked; this is what stops an ordinary click reloading WordPress
	 * and re-fetching everything the screen already has.
	 */
	onClick?: ( event: React.MouseEvent ) => void;
}

interface Props {
	tabs: readonly TabItem[];
	active: string;
	/**
	 * Rendered hard right, on the tab row's own baseline.
	 *
	 * The status pill used to sit in a strip of its own above this, which at
	 * full width was fifty-odd pixels of empty white holding a single badge
	 * -- it read as something that had failed to render. The tab row already
	 * has the vertical space, so the pill goes in it.
	 */
	trailing?: React.ReactNode;
}

export function TabBar( { tabs, active, trailing }: Props ) {
	return (
		<nav className="flex items-center gap-1 overflow-x-auto border-b border-surface-200 px-2">
			{ tabs.map( ( tab ) => {
				const isActive = tab.id === active;

				return (
					<a
						key={ tab.id }
						href={ tab.href }
						onClick={ tab.onClick }
						aria-current={ isActive ? 'page' : undefined }
						className={ cn(
							// wp-admin rings every focused link in blue, which also showed
							// after an ordinary mouse click. Keyboard focus keeps a ring
							// of its own, so tabbing through still shows where you are.
							'relative shrink-0 whitespace-nowrap rounded-md px-4 py-3.5 text-sm font-medium shadow-none outline-none transition-colors focus:shadow-none focus:outline-none focus-visible:shadow-[inset_0_0_0_2px_var(--color-accent-500)]',
							isActive
								? 'text-accent-700'
								: 'text-ink-500 hover:text-ink-900'
						) }
					>
						{ tab.label }
						{ isActive ? (
							<motion.span
								layoutId="prwc-tab-indicator"
								className="absolute inset-x-2 -bottom-px h-[2px] rounded-full bg-accent-500"
								transition={ {
									type: 'spring',
									stiffness: 380,
									damping: 30,
								} }
							/>
						) : null }
					</a>
				);
			} ) }

			{ trailing ? (
				<span className="ml-auto pr-3">{ trailing }</span>
			) : null }
		</nav>
	);
}
