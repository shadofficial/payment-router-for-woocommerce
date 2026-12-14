/**
 * A destructive action that asks in a dialog.
 *
 * Was an inline "arm, then confirm" control: the first click turned the
 * button into a small yes/no strip, and moving the pointer away disarmed it.
 * That kept the page still, but it asked quietly and it asked in the width of
 * a button -- and it could disarm itself without the reader noticing, so the
 * answer to "did I just delete that?" was sometimes "no, and nothing said so".
 *
 * Deleting a rule changes where a store's money goes. It is worth an
 * interruption that names the thing and says what follows.
 */

import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { ConfirmDialog } from '@/components/ui/confirm-dialog';
import { trash } from '@wordpress/icons';

interface Props {
	label: string;
	confirmLabel: string;
	onConfirm: () => void;
	/** Render as an icon-only button (the default) or a full-text one. */
	icon?: boolean;
	/** Names the thing in the dialog, e.g. "the rule “EU orders”". */
	subject?: string;
	/** What happens afterwards, if it is worth saying. */
	consequence?: string;
}

export function ConfirmButton( {
	label,
	confirmLabel,
	onConfirm,
	icon = true,
	subject,
	consequence,
}: Props ) {
	const [ asking, setAsking ] = useState( false );

	return (
		<>
			{ /* Icon-only triggers are ghosts: they sit in a toolbar beside
			     Edit and Duplicate, and an outlined red box among them reads
			     as a different kind of control rather than a quieter one.
			     The red arrives on hover, where the intent is. */ }
			<Button
				variant={ icon ? 'ghost' : 'secondary' }
				isDestructive={ ! icon }
				icon={ icon ? trash : undefined }
				label={ icon ? label : undefined }
				showTooltip={ icon }
				className={
					icon
						? 'text-ink-500 hover:bg-danger-50 hover:text-danger-700'
						: undefined
				}
				onClick={ () => setAsking( true ) }
			>
				{ icon ? null : label }
			</Button>

			<ConfirmDialog
				open={ asking }
				title={
					subject === undefined
						? `${ confirmLabel }?`
						: `Delete ${ subject }?`
				}
				description={ consequence ?? 'This cannot be undone.' }
				confirmLabel={ label }
				onCancel={ () => setAsking( false ) }
				onConfirm={ () => {
					setAsking( false );
					onConfirm();
				} }
			/>
		</>
	);
}
