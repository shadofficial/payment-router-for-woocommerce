/**
 * A read-only value the merchant needs to paste somewhere else.
 *
 * The webhook endpoint is the case this exists for: it must be typed into a
 * provider's dashboard exactly, and a URL with a uuid in it is precisely the
 * kind of string people mistranscribe.
 *
 * Two copy paths, and the second is the one that usually runs during
 * development. navigator.clipboard requires a secure context, so on a plain
 * http site -- which is what most local WordPress installs are -- it is not
 * merely blocked, it is `undefined`, and touching it throws. An earlier
 * version caught that and reset the copied flag, so pressing Copy appeared
 * to do nothing at all: the text was on the clipboard via selection or it
 * was not, and either way the button never acknowledged the press.
 *
 * document.execCommand('copy') is deprecated and still the only thing that
 * works there, so it is the fallback rather than the absence of one.
 */

import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/field';
import { check, copy as copyIcon } from '@wordpress/icons';

interface Props {
	label: string;
	value: string;
	help?: string;
}

export function CopyField( { label, value, help }: Props ) {
	const inputRef = useRef< HTMLInputElement >( null );
	const [ copied, setCopied ] = useState( false );

	const acknowledge = () => {
		setCopied( true );
		window.setTimeout( () => setCopied( false ), 2000 );
	};

	const copy = async () => {
		// Selected first either way: it is what the fallback copies, and it
		// leaves the value ready for a manual ctrl-C if both paths fail.
		inputRef.current?.select();

		if ( typeof navigator.clipboard?.writeText === 'function' ) {
			try {
				await navigator.clipboard.writeText( value );
				acknowledge();

				return;
			} catch {
				// Permission refused. Fall through rather than give up.
			}
		}

		try {
			// eslint-disable-next-line @wordpress/no-unused-vars-before-return
			const ok = document.execCommand( 'copy' );

			if ( ok ) {
				acknowledge();
			}
		} catch {
			// Nothing worked. The value is still selected, so ctrl-C does.
			setCopied( false );
		}
	};

	return (
		<div className="flex items-end gap-2">
			<div className="flex-1">
				<Input
					ref={ inputRef }
					label={ label }
					help={ help }
					readOnly
					value={ value }
					className="font-mono"
					onFocus={ ( event ) => event.target.select() }
					onChange={ () => undefined }
				/>
			</div>
			<Button
				variant="secondary"
				icon={ copied ? check : copyIcon }
				onClick={ copy }
				className="mb-6"
			>
				{ copied ? 'Copied' : 'Copy' }
			</Button>
		</div>
	);
}
