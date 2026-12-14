/**
 * Status pills.
 */

import { cn } from '@/lib/utils';

type Tone = 'accent' | 'success' | 'warning' | 'danger' | 'neutral';

interface Props {
	tone?: Tone;
	dot?: boolean;
	className?: string;
	children: React.ReactNode;
}

const tones: Record< Tone, { pill: string; dot: string } > = {
	accent: { pill: 'wpr-badge-accent', dot: 'bg-accent-600' },
	success: { pill: 'wpr-badge-success', dot: 'bg-success-700' },
	warning: { pill: 'wpr-badge-warning', dot: 'bg-warning-700' },
	danger: { pill: 'wpr-badge-danger', dot: 'bg-danger-700' },
	neutral: { pill: 'wpr-badge-neutral', dot: 'bg-ink-500' },
};

export function Badge( {
	tone = 'neutral',
	dot = false,
	className,
	children,
}: Props ) {
	const style = tones[ tone ];

	return (
		<span className={ cn( 'wpr-badge', style.pill, className ) }>
			{ dot ? (
				<span
					className={ cn( 'h-1.5 w-1.5 rounded-full', style.dot ) }
				/>
			) : null }
			{ children }
		</span>
	);
}
