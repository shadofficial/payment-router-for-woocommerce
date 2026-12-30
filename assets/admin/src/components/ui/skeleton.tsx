/**
 * Placeholders shaped like the content that is coming.
 *
 * Replaces a spinner and the word "Loading…". A spinner says only that
 * something is happening; a skeleton says what is about to arrive and where,
 * so the layout does not jump when it does -- the page is already the right
 * shape and the bones are replaced in place.
 *
 * The shapes are per section, because a skeleton that does not match what
 * follows is worse than none: it promises a layout and then rearranges.
 *
 * Accessibility is not an afterthought here. The bones are decorative and
 * hidden from assistive technology; a single polite live region carries the
 * word a screen reader actually needs, which is one announcement rather than
 * a reading of two dozen empty boxes.
 */

import { cn } from '@/lib/utils';

/**
 * One grey bone.
 *
 * @param root0
 * @param root0.className Sizing, supplied by the caller.
 */
export function Skeleton( { className }: { className?: string } ) {
	return (
		<span
			aria-hidden="true"
			className={ cn(
				'block animate-pulse rounded-md bg-surface-200',
				className
			) }
		/>
	);
}

function Card( {
	className,
	children,
}: {
	className?: string;
	children?: React.ReactNode;
} ) {
	return (
		<div className={ cn( 'prwc-card p-6', className ) }>{ children }</div>
	);
}

/**
 * A loading state shaped like the section being loaded.
 *
 * @param root0
 * @param root0.section Which tab is being opened.
 */
export function PageSkeleton( { section }: { section: string } ) {
	const known = [ 'home', 'rules', 'accounts', 'simulator' ];

	return (
		<div role="status" aria-live="polite">
			<span className="sr-only">Loading…</span>
			{ section === 'home' ? <HomeBones /> : null }
			{ section === 'rules' ? <ListBones /> : null }
			{ section === 'accounts' ? <GridBones /> : null }
			{ section === 'simulator' ? <FormBones /> : null }
			{ /* An add-on's section, whose shape is not knowable here. A
			     list is the closest honest guess and, more to the point, is
			     not nothing: without a fallback the panel body was empty
			     while the host loaded, which reads as a broken tab rather
			     than a loading one. */ }
			{ known.includes( section ) ? null : <ListBones /> }
		</div>
	);
}

function HomeBones() {
	return (
		<div className="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
			<div className="space-y-5">
				<Card className="space-y-4">
					<Skeleton className="h-3.5 w-24" />
					<Skeleton className="h-7 w-64" />
					<Skeleton className="h-3.5 w-full max-w-xl" />
					<Skeleton className="h-3.5 w-3/4 max-w-lg" />
					<Skeleton className="h-10 w-36 rounded-lg" />
				</Card>

				<Card className="space-y-3">
					<Skeleton className="h-4 w-48" />
					<Skeleton className="h-3.5 w-full max-w-md" />
				</Card>

				<Card className="space-y-4">
					<Skeleton className="h-4 w-40" />
					<div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
						{ [ 0, 1, 2 ].map( ( key ) => (
							<div
								key={ key }
								className="space-y-2.5 rounded-xl border border-surface-200 p-4"
							>
								<Skeleton className="h-10 w-10 rounded-xl" />
								<Skeleton className="h-3.5 w-20" />
								<Skeleton className="h-3 w-16" />
							</div>
						) ) }
					</div>
				</Card>
			</div>

			<div className="prwc-card overflow-hidden">
				<Skeleton className="h-36 rounded-none" />
				<div className="space-y-4 p-4">
					{ [ 0, 1, 2 ].map( ( key ) => (
						<div key={ key } className="space-y-2">
							<Skeleton className="h-3.5 w-28" />
							<Skeleton className="h-3 w-full" />
						</div>
					) ) }
				</div>
			</div>
		</div>
	);
}

function ListBones() {
	return (
		<>
			<div className="flex items-center justify-between gap-3">
				<Skeleton className="h-3.5 w-full max-w-md" />
				<Skeleton className="h-10 w-28 shrink-0 rounded-lg" />
			</div>

			<div className="mt-4 space-y-2.5">
				{ [ 0, 1, 2 ].map( ( key ) => (
					<div
						key={ key }
						className="prwc-card flex items-center gap-4 p-4 pl-5"
					>
						<Skeleton className="h-7 w-7 rounded-lg" />
						<div className="flex-1 space-y-2">
							<Skeleton className="h-3.5 w-2/3 max-w-sm" />
							<Skeleton className="h-3 w-24" />
						</div>
						<Skeleton className="h-8 w-20 shrink-0 rounded-lg" />
					</div>
				) ) }
			</div>
		</>
	);
}

function GridBones() {
	return (
		<>
			<div className="flex items-center justify-between gap-3">
				<Skeleton className="h-3.5 w-full max-w-md" />
				<Skeleton className="h-10 w-32 shrink-0 rounded-lg" />
			</div>

			<div className="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
				{ [ 0, 1, 2 ].map( ( key ) => (
					<div key={ key } className="prwc-card space-y-4 p-5">
						<div className="flex items-start gap-3">
							<Skeleton className="h-10 w-10 rounded-xl" />
							<div className="flex-1 space-y-2">
								<Skeleton className="h-3.5 w-28" />
								<Skeleton className="h-3 w-16" />
							</div>
						</div>
						{ [ 0, 1, 2 ].map( ( row ) => (
							<div
								key={ row }
								className="flex items-center justify-between gap-3"
							>
								<Skeleton className="h-3 w-20" />
								<Skeleton className="h-5 w-16 rounded-full" />
							</div>
						) ) }
					</div>
				) ) }
			</div>
		</>
	);
}

function FormBones() {
	return (
		<>
			<Skeleton className="h-3.5 w-full max-w-lg" />

			<div className="prwc-card mt-4 p-6">
				<div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
					{ [ 0, 1, 2, 3, 4, 5 ].map( ( key ) => (
						<div key={ key } className="space-y-2">
							<Skeleton className="h-3.5 w-24" />
							<Skeleton className="h-10 w-full rounded-lg" />
						</div>
					) ) }
				</div>

				<div className="mt-5 flex gap-3 border-t border-surface-200 pt-4">
					<Skeleton className="h-10 w-28 rounded-lg" />
					<Skeleton className="h-10 w-48 rounded-lg" />
				</div>
			</div>
		</>
	);
}
