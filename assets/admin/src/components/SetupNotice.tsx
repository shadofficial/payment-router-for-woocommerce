/**
 * Says what is stopping payments from routing, and what to do about it.
 *
 * The screen previously opened on two empty tables. Everything needed to take
 * a payment was configurable and nothing said what order to do it in, so the
 * only way to discover that an account needs credentials, or that rules
 * without a default leave carts uncovered, was to reach checkout and find no
 * payment method.
 *
 * Each check below corresponds to a real refusal in the engine or the
 * coordinator, phrased as the thing to fix rather than the error it causes.
 */

import type { Connection, Rule } from '@/types';
import { Button } from '@/components/ui/button';
import { Notice } from '@/components/ui/notice';
import { cn } from '@/lib/utils';
import { problemsWith } from '@/lib/setup-problems';

export { problemsWith };

interface Props {
	connections: Connection[];
	rules: Rule[];
	storeCurrency: string;
	storeCountry: string;
	onGoToConnections: () => void;
}

export function SetupNotice( {
	connections,
	rules,
	storeCurrency,
	storeCountry,
	onGoToConnections,
}: Props ) {
	const problems = problemsWith(
		connections,
		rules,
		storeCurrency,
		storeCountry
	);

	// Nothing is rendered when nothing is wrong. A banner confirming that
	// things work sits at the top of every visit, costs a line of attention
	// each time, and teaches the eye to skip that spot -- which is where the
	// warnings appear when something IS wrong. The Home tab reports healthy
	// state for anyone who wants to check.
	if ( problems.length === 0 ) {
		return null;
	}

	const hasErrors = problems.some(
		( problem ) => problem.severity === 'error'
	);

	return (
		<Notice status={ hasErrors ? 'error' : 'warning' } className="mb-5">
			<p className="font-semibold text-ink-900">
				Before this can take payments
			</p>

			{ /* Severity as a dot rather than a second icon. The Notice
			     already carries one, so an icon per line put four glyphs in a
			     block of four lines -- at 16px they read as blobs, and the
			     eye counts them before it reads anything. */ }
			<ul className="mt-2 space-y-1.5">
				{ problems.map( ( problem, index ) => (
					<li key={ index } className="flex items-start gap-2.5">
						<span
							aria-hidden="true"
							className={ cn(
								'mt-[7px] h-1.5 w-1.5 shrink-0 rounded-full',
								problem.severity === 'error'
									? 'bg-danger-500'
									: 'bg-warning-500'
							) }
						/>
						<span className="leading-relaxed">
							{ problem.text }
						</span>
					</li>
				) ) }
			</ul>

			{ connections.length === 0 ? (
				<Button
					variant="primary"
					className="mt-3"
					onClick={ onGoToConnections }
				>
					Add your first account
				</Button>
			) : null }
		</Notice>
	);
}
