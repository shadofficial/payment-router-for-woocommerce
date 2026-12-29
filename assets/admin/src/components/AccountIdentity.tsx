/**
 * Whose provider account a set of keys opens, in one line.
 *
 * Everything shown comes from the provider's answer and is rendered as text,
 * so a business name containing markup is displayed, never interpreted.
 */

import type { AccountIdentityRecord } from '@/types';
import { Icon, check, info } from '@wordpress/icons';

interface Props {
	record: AccountIdentityRecord | undefined;
	/** Shown when the record is absent, e.g. no keys for this mode yet. */
	emptyLabel?: string;
}

export function AccountIdentity( { record, emptyLabel }: Props ) {
	if ( record === undefined ) {
		return emptyLabel ? (
			<span className="text-[12px] text-ink-500">{ emptyLabel }</span>
		) : null;
	}

	if ( record.status === 'unavailable' ) {
		return (
			<span className="flex items-center gap-1 text-[12px] text-ink-500">
				<Icon icon={ info as never } size={ 16 } className="shrink-0" />
				Account details unavailable for this key
			</span>
		);
	}

	const extras = [ record.country, record.default_currency ].filter(
		( value ): value is string => value !== null && value !== ''
	);

	return (
		<span className="flex min-w-0 items-center gap-1 text-[12px] text-ink-700">
			<Icon
				icon={ check as never }
				size={ 16 }
				className="shrink-0 text-success-500"
			/>
			<span className="min-w-0 truncate">
				{ record.display_name !== '' ? (
					<span className="font-medium text-ink-900">
						{ record.display_name }
						{ ' · ' }
					</span>
				) : null }
				<code className="bg-transparent p-0 text-[12px]">
					{ record.account_id }
				</code>
				{ extras.length > 0 ? ` · ${ extras.join( ' · ' ) }` : null }
			</span>
		</span>
	);
}
