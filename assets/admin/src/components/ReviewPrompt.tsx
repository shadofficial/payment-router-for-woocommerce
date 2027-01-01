/**
 * The request for a WordPress.org review, on the home screen.
 *
 * The server decides whether it is due (see PRWC\Admin\ReviewPrompt): a few
 * days after the first live payment, and never again once this admin has
 * answered. Answering hides it at once; if the answer cannot be saved, it
 * says so, because the card would otherwise return on the next visit with no
 * explanation.
 */

import { useState } from 'react';
import { Icon, external, starFilled } from '@wordpress/icons';
import { Button } from '@/components/ui/button';
import type { ReviewAnswer } from '@/types';

interface Props {
	url: string;
	onAnswer: ( answer: ReviewAnswer ) => Promise< unknown >;
}

export function ReviewPrompt( { url, onAnswer }: Props ) {
	const [ hidden, setHidden ] = useState( false );
	const [ failed, setFailed ] = useState( false );

	const answer = ( value: ReviewAnswer ) => {
		setHidden( true );
		onAnswer( value ).catch( () => setFailed( true ) );
	};

	if ( failed ) {
		return (
			<p className="prwc-card m-0 p-4 text-sm text-ink-500" role="status">
				Your answer could not be saved, so you may be asked again later.
			</p>
		);
	}

	if ( hidden ) {
		return null;
	}

	return (
		<section className="prwc-card flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:p-6">
			<span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-accent-50 text-accent-600">
				<Icon icon={ starFilled as never } size={ 24 } />
			</span>

			<div className="min-w-0 flex-1">
				<h3 className="m-0 text-base font-semibold text-ink-900">
					Is Payment Router working well for you?
				</h3>
				<p className="m-0 mt-1 text-sm leading-relaxed text-ink-500">
					It has been routing your live payments for a few days now. A
					short review on WordPress.org helps other store owners find
					it, and keeps it free.
				</p>
			</div>

			<div className="flex shrink-0 flex-wrap items-center gap-2">
				<a
					href={ url }
					target="_blank"
					rel="noreferrer"
					className="prwc-btn prwc-btn-primary text-primary-foreground no-underline hover:text-primary-foreground focus:text-primary-foreground"
					onClick={ () => answer( 'reviewed' ) }
				>
					Leave a review
					<Icon icon={ external as never } size={ 16 } />
				</a>
				<Button variant="ghost" onClick={ () => answer( 'later' ) }>
					Maybe later
				</Button>
				<Button variant="ghost" onClick={ () => answer( 'never' ) }>
					Don&apos;t ask again
				</Button>
			</div>
		</section>
	);
}
