/**
 * Tiny query-string router. Each plugin screen is its own wp-admin page
 * (?page=...), so this only manages the parameters inside a page (tab, view,
 * paged, search...) with the History API. No router library is shipped.
 */
import { useEffect, useState, useCallback } from '@wordpress/element';

const EVENT = 'scvx:route';

export function readParams() {
	return Object.fromEntries( new URLSearchParams( window.location.search ).entries() );
}

/**
 * Update query parameters without reloading. A null/''/undefined value removes the key.
 *
 * @param {Object}  params  Parameters to merge into the current URL.
 * @param {Object}  options replace: use replaceState instead of pushState.
 */
export function navigate( params, { replace = false } = {} ) {
	const url = new URL( window.location.href );
	Object.entries( params ).forEach( ( [ key, value ] ) => {
		if ( value === null || value === undefined || value === '' ) {
			url.searchParams.delete( key );
		} else {
			url.searchParams.set( key, String( value ) );
		}
	} );
	window.history[ replace ? 'replaceState' : 'pushState' ]( {}, '', url );
	window.dispatchEvent( new Event( EVENT ) );
}

/** Current query parameters, re-rendering on navigation and back/forward. */
export function useParams() {
	const [ params, setParams ] = useState( readParams );

	useEffect( () => {
		const update = () => setParams( readParams() );
		window.addEventListener( EVENT, update );
		window.addEventListener( 'popstate', update );
		return () => {
			window.removeEventListener( EVENT, update );
			window.removeEventListener( 'popstate', update );
		};
	}, [] );

	return params;
}

/** Build an admin URL for another plugin page. */
export function adminUrl( page, params = {} ) {
	const url = new URL( window.scvxApp.adminUrl );
	url.searchParams.set( 'page', page );
	Object.entries( params ).forEach( ( [ key, value ] ) => {
		if ( value !== null && value !== undefined && value !== '' ) {
			url.searchParams.set( key, String( value ) );
		}
	} );
	return url.toString();
}

/**
 * Link that navigates in place when it only changes parameters of the current
 * page, and falls back to a normal page load otherwise.
 */
export function Link( { page, params = {}, children, className, onClick, ...rest } ) {
	const currentPage = readParams().page;
	const target = page || currentPage;
	const href = adminUrl( target, params );

	const handle = useCallback(
		( event ) => {
			if ( onClick ) {
				onClick( event );
			}
			const modified = event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0;
			if ( event.defaultPrevented || modified || target !== currentPage ) {
				return;
			}
			event.preventDefault();
			navigate( params );
		},
		[ onClick, target, currentPage, params ]
	);

	return (
		<a href={ href } className={ className } onClick={ handle } { ...rest }>
			{ children }
		</a>
	);
}
