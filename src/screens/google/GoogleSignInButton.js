/**
 * "Sign in with Google": one obvious button that is a real link to the start of
 * the Google connection, plus the shared hook that reads the start data and the
 * setup card shown when no sign-in method is configured.
 *
 * Note: this folder has no index.js on purpose, so it is not a screen chunk.
 */
import { __ } from '@wordpress/i18n';

import { useFetch } from '../../api';
import { Skeleton } from '../../components/ui';
import './google.css';

/** Official four-colour Google "G" mark. */
export function GoogleMark( { size = 20 } ) {
	return (
		<svg
			className="scvx-gsi__mark"
			width={ size }
			height={ size }
			viewBox="0 0 48 48"
			aria-hidden="true"
			focusable="false"
		>
			<path
				fill="#EA4335"
				d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"
			/>
			<path
				fill="#4285F4"
				d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"
			/>
			<path
				fill="#FBBC05"
				d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"
			/>
			<path
				fill="#34A853"
				d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"
			/>
		</svg>
	);
}

/** Adds the whitelisted `return` argument to a start URL that does not carry one yet. */
export function withReturn( url, returnTo ) {
	if ( ! url || ! returnTo || url.includes( 'return=' ) ) {
		return url;
	}
	return `${ url }${ url.includes( '?' ) ? '&' : '?' }return=${ encodeURIComponent( returnTo ) }`;
}

/** GET scvx/v1/google/start (embedded in the page on the dashboard and setup screens). */
export function useGoogleStart() {
	return useFetch( 'google/start' );
}

export default function GoogleSignInButton( { href, label, large = false } ) {
	const text = label || __( 'Sign in with Google', 'scanvexa-seo' );
	return (
		<a
			className={ `scvx-gsi${ large ? ' scvx-gsi--large' : '' }` }
			href={ href }
			aria-label={ text }
		>
			<GoogleMark />
			<span className="scvx-gsi__text">{ text }</span>
		</a>
	);
}

/**
 * Friendly setup card for a site where neither sign-in method is configured.
 * `settingsHref` is omitted inside the Google tab itself (the fields are below).
 */
export function GoogleSetupCard( { settingsHref } ) {
	return (
		<div className="scvx-gsetup">
			<p className="scvx-gsetup__lead">
				{ __(
					'Google sign-in is not set up on this site yet. There are two ways to turn it on:',
					'scanvexa-seo'
				) }
			</p>
			<ol className="scvx-gsetup__list">
				<li>
					<strong>{ __( 'Use the hosted sign-in service.', 'scanvexa-seo' ) }</strong>{ ' ' }
					{ __(
						'Your developer or host adds the service address to this site. Then you only press one button.',
						'scanvexa-seo'
					) }
				</li>
				<li>
					<strong>{ __( 'Use your own Google project.', 'scanvexa-seo' ) }</strong>{ ' ' }
					{ __(
						'Create a free OAuth client in Google Cloud and paste its client ID and secret in the Google settings. It takes about five minutes, once.',
						'scanvexa-seo'
					) }
				</li>
			</ol>
			{ settingsHref && (
				<a className="scvx-button scvx-button--secondary" href={ settingsHref }>
					{ __( 'Open Google settings', 'scanvexa-seo' ) }
				</a>
			) }
		</div>
	);
}

/**
 * The connection call to action: Google access comes from the Site Kit plugin, so
 * the only thing offered is a button to get, activate or finish setting up Site Kit.
 */
export function SignInOrSetup( { start } ) {
	if ( ! start ) {
		// Static text first; the button appears as soon as the data arrives.
		return (
			<>
				<p className="scvx-field__help">
					{ __( 'Google data comes from the free Site Kit plugin.', 'scanvexa-seo' ) }
				</p>
				<Skeleton width="11rem" height="2.25rem" />
			</>
		);
	}
	const kit = start.site_kit || {};
	if ( ! start.can_manage ) {
		return (
			<p className="scvx-field__help">
				{ __( 'Ask an administrator to set up Site Kit by Google.', 'scanvexa-seo' ) }
			</p>
		);
	}
	return (
		<>
			{ kit.text && <p className="scvx-field__help">{ kit.text }</p> }
			{ kit.url && (
				<a
					className="scvx-button scvx-button--primary"
					href={ kit.url }
					{ ...( kit.state === 'install' && kit.url.startsWith( 'https://wordpress.org' )
						? { target: '_blank', rel: 'noopener noreferrer' }
						: {} ) }
				>
					{ kit.label }
				</a>
			) }
		</>
	);
}
