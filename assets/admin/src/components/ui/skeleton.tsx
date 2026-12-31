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
import { FLOW_ROW } from '@/lib/flow';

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
	const known = [ 'home', 'rules', 'methods', 'accounts', 'simulator' ];

	return (
		<div role="status" aria-live="polite">
			<span className="sr-only">Loading…</span>
			{ section === 'home' ? <HomeBones /> : null }
			{ section === 'rules' ? <FlowBones /> : null }
			{ section === 'methods' ? <ListBones /> : null }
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

/**
 * The rules flow: where orders start, each rule joined to the next by an
 * "otherwise" line, the account each one sends to, and the fallback.
 *
 * Same row grid, offsets and heights as the Rules page, so the dashed line
 * runs through the same markers and the cards land where the bones were.
 */
function FlowBones() {
	return (
		<>
			{ /* Wraps like the page's intro: on a phone the button drops
			     under the sentence. */ }
			<div className="flex flex-wrap items-center justify-between gap-3">
				<span className="w-full space-y-2 sm:w-auto sm:max-w-lg sm:flex-1">
					<Skeleton className="h-3.5 w-full" />
					<Skeleton className="h-3.5 w-2/3 sm:hidden" />
				</span>
				<Skeleton className="h-10 w-28 shrink-0 rounded-lg" />
			</div>

			<div className="mt-5">
				{ /* Start node. */ }
				<div className="relative inline-flex items-center gap-3 rounded-xl border border-surface-200 bg-surface-0 py-3 pl-[30px] pr-5">
					<Skeleton className="h-7 w-7 rounded-lg" />
					<Skeleton className="h-3.5 w-40" />
					<span
						aria-hidden="true"
						className="absolute -bottom-[7px] left-[38px] h-3 w-3 rounded-full border-2 border-surface-300 bg-surface-0"
					/>
				</div>

				{ [ 0, 1 ].map( ( key ) => (
					<div key={ key }>
						<FlowLine />
						<div className={ FLOW_ROW }>
							<div className="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-xl border border-surface-200 bg-surface-0 p-4 pl-5">
								<span className="flex shrink-0 flex-col items-center gap-1.5">
									<Skeleton className="h-7 w-7 rounded-lg" />
									<Skeleton className="h-2.5 w-8" />
								</span>
								<span className="min-w-[11rem] flex-1 space-y-2">
									<Skeleton
										className={ cn(
											'h-4',
											key === 0 ? 'w-44' : 'w-36'
										) }
									/>
									<Skeleton
										className={ cn(
											'h-3.5',
											key === 0 ? 'w-52' : 'w-44'
										) }
									/>
								</span>
								<span className="ml-auto flex shrink-0 items-center gap-3">
									<Skeleton className="h-5 w-9 rounded-full" />
									<Skeleton className="h-6 w-16 rounded-md" />
								</span>
							</div>
							<FlowArrow />
							<DestinationBones />
						</div>
					</div>
				) ) }

				<FlowLine />

				{ /* Fallback. */ }
				<div className={ FLOW_ROW }>
					<div className="flex items-center gap-4 rounded-xl border border-dashed border-surface-300 bg-surface-50/80 p-4 pl-5">
						<span className="flex w-12 shrink-0 justify-center">
							<Skeleton className="h-7 w-7 rounded-lg" />
						</span>
						<Skeleton className="h-3.5 w-full max-w-xs" />
					</div>
					<FlowArrow />
					<DestinationBones />
				</div>
			</div>
		</>
	);
}

/** The dashed "otherwise" line between two steps. */
function FlowLine() {
	return (
		<div
			aria-hidden="true"
			className="relative ml-[43px] h-10 border-l-2 border-dashed border-surface-300"
		>
			<span className="absolute left-3 top-1/2 h-2.5 w-14 -translate-y-1/2 rounded bg-surface-200" />
		</div>
	);
}

/** The dashed arrow from a step to its account, on wide screens only. */
function FlowArrow() {
	return (
		<div aria-hidden="true" className="hidden items-center px-2 lg:flex">
			<span className="flex-1 border-t-2 border-dashed border-surface-300" />
		</div>
	);
}

/** The card naming the account a step sends to. */
function DestinationBones() {
	return (
		<div className="ml-10 flex items-center gap-3 rounded-xl border border-surface-200 bg-surface-0 px-4 py-3 lg:ml-0">
			<Skeleton className="h-8 w-8 shrink-0 rounded-lg" />
			<span className="min-w-0 flex-1 space-y-1.5">
				<Skeleton className="h-2.5 w-12" />
				<Skeleton className="h-3.5 w-full max-w-[11rem]" />
				<Skeleton className="h-2.5 w-20" />
			</span>
		</div>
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
