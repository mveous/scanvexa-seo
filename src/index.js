/**
 * Entry point for the Scanvexa SEO admin app. Each screen is loaded from its
 * own file (src/screens/<id>/index.js -> build/screen-<id>.js) only when opened.
 * Uses WordPress's built-in React, @wordpress/components, api-fetch, and i18n.
 */
import { createRoot } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

import App from './app/App';
import { registerScreen, registerSettingsTab } from './app/registry';
import { adminUrl, navigate, useParams } from './app/router';
import { api, useAction, useFetch } from './api';
import { Icon } from './components/icons';
import { useToast } from './components/toasts';
import * as ui from './components/ui';
import './style.css';

const config = window.scvxApp || {};

// Authenticate REST calls with the nonce WordPress gave us.
apiFetch.use( apiFetch.createNonceMiddleware( config.nonce ) );
apiFetch.use( apiFetch.createRootURLMiddleware( config.restRoot ) );

// For add-on screens (see src/app/registry.js): the same toolkit our own screens use.
window.scvxAdmin = {
	...ui,
	registerScreen,
	registerSettingsTab,
	adminUrl,
	navigate,
	useParams,
	api,
	useAction,
	useFetch,
	Icon,
	useToast,
};

const mount = document.getElementById( 'scvx-app' );
if ( mount ) {
	createRoot( mount ).render( <App config={ config } /> );
}
