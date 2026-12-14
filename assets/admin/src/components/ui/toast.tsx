/**
 * Transient feedback for actions the merchant just took.
 *
 * Replaces a pair of inline notices that pushed the page down when they
 * appeared and pushed it back up when dismissed, so the thing you had just
 * clicked moved out from under the pointer.
 *
 * What does NOT belong here: standing state. SetupNotice describes a store
 * that cannot take payments, which is true until someone fixes it and must
 * not evaporate after four seconds. Toasts are for "that worked" and "that
 * did not" -- facts about an action, not about the store.
 *
 * Errors do not auto-dismiss. A success is confirmation of something the
 * reader just watched happen; a failure is information they may need to act
 * on, and timing out a message about money not moving is how it gets missed.
 */

import {
	createContext,
	useCallback,
	useContext,
	useEffect,
	useMemo,
	useRef,
	useState,
} from 'react';
import { createPortal } from 'react-dom';
import { Icon, check, close, warning } from '@wordpress/icons';
import { cn } from '@/lib/utils';

type ToastTone = 'success' | 'error';

interface Toast {
	id: number;
	tone: ToastTone;
	message: string;
}

interface ToastApi {
	success: ( message: string ) => void;
	error: ( message: string ) => void;
}

const ToastContext = createContext< ToastApi | null >( null );

const DISMISS_AFTER_MS = 4500;

export function useToast(): ToastApi {
	const api = useContext( ToastContext );

	if ( api === null ) {
		// A no-op rather than a throw: a missing provider should not take a
		// payment screen down over a notification.
		return { success: () => {}, error: () => {} };
	}

	return api;
}

export function ToastProvider( { children }: { children: React.ReactNode } ) {
	const [ toasts, setToasts ] = useState< Toast[] >( [] );
	const nextId = useRef( 0 );

	const dismiss = useCallback( ( id: number ) => {
		setToasts( ( current ) =>
			current.filter( ( toast ) => toast.id !== id )
		);
	}, [] );

	const push = useCallback( ( tone: ToastTone, message: string ) => {
		if ( message.trim() === '' ) {
			return;
		}

		nextId.current += 1;

		const toast = { id: nextId.current, tone, message };

		// Newest first, and capped: a burst of failures should not build a
		// column taller than the screen.
		setToasts( ( current ) => [ toast, ...current ].slice( 0, 4 ) );
	}, [] );

	const api = useMemo(
		() => ( {
			success: ( message: string ) => push( 'success', message ),
			error: ( message: string ) => push( 'error', message ),
		} ),
		[ push ]
	);

	return (
		<ToastContext.Provider value={ api }>
			{ children }
			<ToastViewport toasts={ toasts } onDismiss={ dismiss } />
		</ToastContext.Provider>
	);
}

function ToastViewport( {
	toasts,
	onDismiss,
}: {
	toasts: Toast[];
	onDismiss: ( id: number ) => void;
} ) {
	if ( typeof document === 'undefined' ) {
		return null;
	}

	return createPortal(
		/*
		 * The wrapper carries `prwc-admin` deliberately.
		 *
		 * Every rule in this stylesheet is scoped under that class so it
		 * cannot leak into wp-admin. A portal renders into document.body,
		 * outside the app's own tree -- so without the class here, none of
		 * the styling below would apply and the toasts would arrive as
		 * unstyled text in the corner of the screen.
		 */
		<div
			className="prwc-admin pointer-events-none fixed bottom-6 right-6 z-[100000] flex w-[380px] max-w-[calc(100vw-3rem)] flex-col gap-2"
			role="region"
			aria-label="Notifications"
		>
			{ toasts.map( ( toast ) => (
				<ToastItem
					key={ toast.id }
					toast={ toast }
					onDismiss={ onDismiss }
				/>
			) ) }
		</div>,
		document.body
	);
}

function ToastItem( {
	toast,
	onDismiss,
}: {
	toast: Toast;
	onDismiss: ( id: number ) => void;
} ) {
	const isError = toast.tone === 'error';

	useEffect( () => {
		if ( isError ) {
			return;
		}

		const timer = window.setTimeout(
			() => onDismiss( toast.id ),
			DISMISS_AFTER_MS
		);

		return () => window.clearTimeout( timer );
	}, [ isError, toast.id, onDismiss ] );

	return (
		<div
			// Errors interrupt; successes wait their turn. Announcing a
			// routine save assertively talks over whatever the reader is
			// doing, and they are usually doing the next thing.
			role={ isError ? 'alert' : 'status' }
			aria-live={ isError ? 'assertive' : 'polite' }
			className={ cn(
				'pointer-events-auto flex items-start gap-3 rounded-xl border bg-surface-0 p-4',
				'shadow-[0_8px_24px_-4px_rgba(16,24,40,0.12),0_4px_8px_-4px_rgba(16,24,40,0.08)]',
				isError ? 'border-danger-500/30' : 'border-success-500/30'
			) }
		>
			<span
				className={ cn(
					'flex h-6 w-6 shrink-0 items-center justify-center rounded-full',
					isError
						? 'bg-danger-50 text-danger-700'
						: 'bg-success-50 text-success-700'
				) }
			>
				<Icon
					icon={ ( isError ? warning : check ) as never }
					size={ 16 }
				/>
			</span>

			<p className="m-0 min-w-0 flex-1 text-[13px] leading-relaxed text-ink-900">
				{ toast.message }
			</p>

			<button
				type="button"
				onClick={ () => onDismiss( toast.id ) }
				className="-m-1 shrink-0 cursor-pointer rounded-lg p-1 text-ink-500 hover:bg-surface-100 hover:text-ink-900"
			>
				<span className="sr-only">Dismiss</span>
				<Icon icon={ close as never } size={ 16 } />
			</button>
		</div>
	);
}
