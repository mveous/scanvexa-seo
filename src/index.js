/**
 * Scanvexa SEO admin app entry. One small shell; every screen is a lazy chunk
 * (src/screens/<id>/index.js -> build/screen-<id>.js) loaded only when opened.
 * React, @wordpress/components, api-fetch and i18n are WordPress's own copies.
 */
import { createRoot } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

import App from './app/App';
import './style.css';

const config = window.scvxApp || {};

// Authenticate REST calls with the nonce WordPress gave us.
apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
apiFetch.use( apiFetch.createRootURLMiddleware( config.restRoot ) );

const mount = document.getElementById( 'scvx-app' );
if ( mount ) {
	createRoot( mount ).render( <App config={ config } /> );
}
