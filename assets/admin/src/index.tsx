/**
 * Entry point.
 *
 * Mounts the application into the container the admin page renders. The
 * screen owns its own page and routes on a `path` query argument, so there
 * is no host application to register routes with -- an earlier version
 * pushed them onto WooCommerce Admin's page list, which is what forced the
 * URL into WooCommerce's shape.
 *
 * Settings arrive on window from wp_add_inline_script rather than from a
 * bootstrap REST call, so the first paint does not wait on a round trip. The
 * nonce among them is what authenticates every later request.
 */

import { createRoot } from 'react-dom/client';
import type { AdminSettings } from '@/types';
import { App } from './App';
import './style.css';

declare global {
	interface Window {
		prwcAdminSettings?: AdminSettings;
	}
}

const container = document.getElementById( 'prwc-admin-root' );
const settings = window.prwcAdminSettings;

if ( container && settings ) {
	createRoot( container ).render( <App settings={ settings } /> );
}
