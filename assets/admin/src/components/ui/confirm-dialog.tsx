/**
 * A modal confirmation for destructive actions.
 *
 * Replaces an inline two-click "arm then confirm" control. That pattern kept
 * the page still, but it asked quietly: the question appeared in a strip the
 * width of a button, and disarmed itself when the pointer moved away, so the
 * answer to "did I just delete that?" was sometimes "no, and nothing said
 * so". Deleting a rule changes where money goes. It deserves the interruption.
 *
 * Not window.confirm, which the lint rules reject and which is worth
 * replacing anyway: a native dialog cannot name the thing being deleted or
 * say what happens next, and it is dismissed by the same reflex that
 * dismisses cookie banners.
 *
 * Accessibility is the substance here rather than a finish: focus moves in on
 * open and returns to the trigger on close, Tab is trapped inside, Escape
 * cancels, and the dialog is labelled by its own heading. A modal that
 * keyboard users can tab out of is a dialog that silently is not one.
 */

import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { Button } from '@/components/ui/button';
import { Icon, warning } from '@wordpress/icons';

interface Props {
	open: boolean;
	title: string;
	description?: string;
	confirmLabel?: string;
	cancelLabel?: string;
	onConfirm: () => void;
	onCancel: () => void;
}

export function ConfirmDialog( {
	open,
	title,
	description,
	confirmLabel = 'Delete',
	cancelLabel = 'Cancel',
	onConfirm,
	onCancel,
}: Props ) {
	const panel = useRef< HTMLDivElement >( null );
	const confirmRef = useRef< HTMLButtonElement >( null );
	const returnFocusTo = useRef< Element | null >( null );

	// Remember what had focus so it can be given back. Without this, closing
	// the dialog drops a keyboard user at the top of the document.
	useEffect( () => {
		if ( ! open ) {
			return;
		}

		// ownerDocument rather than the global: inside the block editor this
		// subtree can live in an iframe, where the global document's
		// activeElement is the iframe itself, not the button that was clicked.
		returnFocusTo.current =
			panel.current?.ownerDocument.activeElement ?? null;
		confirmRef.current?.focus();

		return () => {
			const previous = returnFocusTo.current;

			if ( previous instanceof HTMLElement ) {
				previous.focus();
			}
		};
	}, [ open ] );

	/*
	 * Bound on the document rather than as an onKeyDown prop.
	 *
	 * The prop would have to sit on the panel, which carries a dialog role
	 * and is not an interactive element -- and more usefully, a listener at
	 * the document level still catches Escape if focus ever ends up outside
	 * the panel, which is exactly when a trapped reader most needs a way out.
	 */
	useEffect( () => {
		if ( ! open ) {
			return;
		}

		const doc = panel.current?.ownerDocument ?? document;

		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( event.key === 'Escape' ) {
				event.stopPropagation();
				onCancel();

				return;
			}

			if ( event.key !== 'Tab' ) {
				return;
			}

			// Trap. Querying on each press rather than caching keeps this
			// correct if the dialog's contents ever change while it is open.
			const focusable = panel.current?.querySelectorAll< HTMLElement >(
				'button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'
			);

			if ( ! focusable || focusable.length === 0 ) {
				return;
			}

			const first = focusable[ 0 ];
			const last = focusable[ focusable.length - 1 ];

			if ( ! first || ! last ) {
				return;
			}

			const active = panel.current?.ownerDocument.activeElement;

			if ( event.shiftKey && active === first ) {
				event.preventDefault();
				last.focus();
			} else if ( ! event.shiftKey && active === last ) {
				event.preventDefault();
				first.focus();
			}
		};

		doc.addEventListener( 'keydown', onKeyDown );

		return () => doc.removeEventListener( 'keydown', onKeyDown );
	}, [ open, onCancel ] );

	if ( ! open || typeof document === 'undefined' ) {
		return null;
	}

	return createPortal(
		/*
		 * `prwc-admin` on the wrapper is load-bearing: the stylesheet is
		 * scoped under it so it cannot leak into wp-admin, and a portal
		 * renders outside the app's tree. Without the class the dialog
		 * arrives unstyled.
		 */
		<div className="prwc-admin fixed inset-0 z-[100001] flex items-center justify-center p-4">
			{ /* A button, not a div with a click handler: a natively
			     interactive element gets keyboard and touch behaviour for
			     free. Hidden from assistive tech and taken out of the tab
			     order, because Escape and the Cancel button already serve
			     keyboard users -- this is a pointer convenience only. */ }
			<button
				type="button"
				className="absolute inset-0 cursor-default bg-ink-900/40"
				onClick={ onCancel }
				tabIndex={ -1 }
				aria-hidden="true"
			>
				<span className="sr-only">Close</span>
			</button>

			<div
				ref={ panel }
				role="alertdialog"
				aria-modal="true"
				aria-labelledby="prwc-confirm-title"
				aria-describedby={
					description ? 'prwc-confirm-description' : undefined
				}
				className="relative w-full max-w-md rounded-2xl border border-surface-200 bg-surface-0 p-6 shadow-[0_24px_48px_-12px_rgba(16,24,40,0.25)]"
			>
				<div className="flex items-start gap-4">
					<span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-danger-50 text-danger-700">
						<Icon icon={ warning as never } size={ 22 } />
					</span>

					<div className="min-w-0 flex-1">
						<h2
							id="prwc-confirm-title"
							className="m-0 text-base font-semibold text-ink-900"
						>
							{ title }
						</h2>

						{ description ? (
							<p
								id="prwc-confirm-description"
								className="mt-2 text-sm leading-relaxed text-ink-500"
							>
								{ description }
							</p>
						) : null }
					</div>
				</div>

				<div className="mt-6 flex justify-end gap-2">
					<Button variant="secondary" onClick={ onCancel }>
						{ cancelLabel }
					</Button>
					{ /* Focus lands on the destructive action because it is
					     what the reader opened this to do -- but it is a
					     deliberate press, never Enter-through: the dialog
					     appears on its own, after a click. */ }
					<Button
						ref={ confirmRef }
						variant="destructive"
						onClick={ onConfirm }
					>
						{ confirmLabel }
					</Button>
				</div>
			</div>
		</div>,
		document.body
	);
}
