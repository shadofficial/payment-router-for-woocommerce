/**
 * How the credentials on this screen are protected, when that needs saying.
 *
 * Silent in the good case. A merchant who has set a dedicated key has done
 * the right thing and does not need congratulating every time they open the
 * page; a notice that appears unconditionally is one nobody reads.
 *
 * It needs saying in the other two cases, and they are different problems:
 *
 *   - Derived from the site's salts. Everything works, and rotating those
 *     salts — which hardening guides and security plugins routinely advise,
 *     and which has nothing obviously to do with payments — destroys every
 *     stored credential. The merchant cannot weigh that risk if nobody tells
 *     them it exists.
 *   - No key at all. Credentials cannot be stored, so this is not advice but
 *     a blocker, and it is shown as an error.
 */

import type { CredentialKeyInfo } from '@/types';
import { Notice } from '@/components/ui/notice';

interface Props {
	info: CredentialKeyInfo;
}

/**
 * @param props      Component props.
 * @param props.info Where the encryption key comes from.
 */
export function CredentialKeyNotice( { info }: Props ) {
	if ( info.source === 'dedicated' ) {
		return null;
	}

	if ( info.source === 'unavailable' ) {
		return (
			<Notice status="error">
				No encryption key is available, so payment credentials cannot be
				stored. Define <code>{ info.constant }</code> in wp-config.php,
				then reload this page.
			</Notice>
		);
	}

	return (
		<Notice status="warning">
			Payment credentials on this screen are encrypted with a key derived
			from your WordPress security salts. If those salts are ever changed
			— by you, a host, or a security plugin — the stored credentials
			become unreadable and every account here has to be re-entered. To
			avoid that, define <code>{ info.constant }</code> in wp-config.php
			before adding credentials.
		</Notice>
	);
}
