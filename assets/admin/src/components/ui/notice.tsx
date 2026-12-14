/**
 * Inline messages.
 */

import { cn } from '@/lib/utils';
import { Icon, check, close, info, warning } from '@wordpress/icons';

type Status = 'success' | 'error' | 'warning' | 'info';

interface Props {
	status: Status;
	className?: string;
	onDismiss?: () => void;
	children: React.ReactNode;
}

const styles: Record< Status, { wrap: string; tone: string; icon: unknown } > =
	{
		success: {
			wrap: 'border-success-500/30 bg-success-500/10',
			tone: 'text-success-700',
			icon: check,
		},
		error: {
			wrap: 'border-danger-500/30 bg-danger-500/10',
			tone: 'text-danger-700',
			icon: warning,
		},
		warning: {
			wrap: 'border-warning-500/30 bg-warning-500/10',
			tone: 'text-warning-700',
			icon: warning,
		},
		info: {
			wrap: 'border-accent-500/30 bg-accent-500/10',
			tone: 'text-accent-600',
			icon: info,
		},
	};

export function Notice( { status, className, onDismiss, children }: Props ) {
	const style = styles[ status ];

	return (
		<div
			role={ status === 'error' ? 'alert' : 'status' }
			className={ cn(
				'flex items-start gap-2.5 rounded-lg border px-4 py-3 text-[13px]',
				style.wrap,
				className
			) }
		>
			<span className={ cn( 'mt-px shrink-0', style.tone ) }>
				<Icon icon={ style.icon as never } size={ 18 } />
			</span>
			<div className="min-w-0 flex-1 text-ink-700">{ children }</div>
			{ onDismiss ? (
				<button
					type="button"
					onClick={ onDismiss }
					className="-m-1 shrink-0 cursor-pointer rounded p-1 text-ink-500 hover:text-ink-900"
				>
					<span className="sr-only">Dismiss</span>
					<Icon icon={ close as never } size={ 16 } />
				</button>
			) : null }
		</div>
	);
}
