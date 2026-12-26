/**
 * REST client for the plugin's own routes (scvx/v1/...). The server answers
 * { success: true, data } or { success: false, message, code }; this unwraps
 * data and turns failures into thrown Errors with a readable message.
 */
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

const NS = () => ( window.scvxApp && window.scvxApp.namespace ) || 'scvx/v1';

function toQuery( query ) {
	if ( ! query ) {
		return '';
	}
	const search = new URLSearchParams();
	Object.entries( query ).forEach( ( [ key, value ] ) => {
		if ( value !== null && value !== undefined && value !== '' ) {
			search.set( key, String( value ) );
		}
	} );
	const text = search.toString();
	return text ? `?${ text }` : '';
}

export async function request( path, { method = 'GET', data, query, signal } = {} ) {
	try {
		const response = await apiFetch( {
			path: `/${ NS() }/${ path.replace( /^\//, '' ) }${ toQuery( query ) }`,
			method,
			data,
			signal,
		} );
		if ( response && response.success === false ) {
			throw Object.assign( new Error( response.message || __( 'Something went wrong.', 'scanvexa-seo' ) ), { code: response.code } );
		}
		return response && 'data' in response && response.success ? response.data : response;
	} catch ( error ) {
		if ( error && error.name === 'AbortError' ) {
			throw error;
		}
		// apiFetch rejects with the parsed JSON body for HTTP errors.
		const failure = new Error(
			( error && error.message ) ||
				__( 'Something went wrong. Please try again.', 'scanvexa-seo' )
		);
		failure.code = error && error.code;
		throw failure;
	}
}

export const api = {
	get: ( path, query ) => request( path, { query } ),
	post: ( path, data ) => request( path, { method: 'POST', data } ),
	put: ( path, data ) => request( path, { method: 'PUT', data } ),
	del: ( path, data ) => request( path, { method: 'DELETE', data } ),
};

/** Data the server embedded for a plain (no query) GET route; consumed once. */
function takeInitial( path, query ) {
	const store = window.scvxApp && window.scvxApp.initial;
	if ( ! store || ! path || ( query && Object.keys( query ).length ) || ! ( path in store ) ) {
		return null;
	}
	const value = store[ path ];
	delete store[ path ];
	return value;
}

/**
 * Load data from a GET route. Re-runs when `path` or `query` change; `reload()`
 * refetches. Aborts stale requests so a slow response never overwrites a newer one.
 */
export function useFetch( path, query ) {
	// The server may have put this screen's first data into the page itself
	// (window.scvxApp.initial), which saves a whole second request on first paint.
	const preloaded = useRef( takeInitial( path, query ) );
	const [ state, setState ] = useState( () =>
		preloaded.current
			? { data: preloaded.current, loading: false, error: null }
			: { data: null, loading: true, error: null }
	);
	const [ tick, setTick ] = useState( 0 );
	const key = JSON.stringify( [ path, query ] );
	const reload = useCallback( () => setTick( ( n ) => n + 1 ), [] );

	useEffect( () => {
		if ( ! path ) {
			return undefined;
		}
		if ( preloaded.current ) {
			preloaded.current = null; // Use the embedded data once; later loads fetch fresh data.
			return undefined;
		}
		const controller = new AbortController();
		setState( ( prev ) => ( { ...prev, loading: true, error: null } ) );
		request( path, { query, signal: controller.signal } )
			.then( ( data ) => setState( { data, loading: false, error: null } ) )
			.catch( ( error ) => {
				if ( error.name !== 'AbortError' ) {
					setState( { data: null, loading: false, error: error.message } );
				}
			} );
		return () => controller.abort();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ key, tick ] );

	return { ...state, reload };
}

/** Run a write request with busy/error state. `run( ...args )` resolves to the data or null on failure. */
export function useAction( fn ) {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const alive = useRef( true );

	useEffect(
		() => () => {
			alive.current = false;
		},
		[]
	);

	const run = useCallback(
		async ( ...args ) => {
			setBusy( true );
			setError( null );
			try {
				return await fn( ...args );
			} catch ( err ) {
				if ( alive.current ) {
					setError( err.message );
				}
				return null;
			} finally {
				if ( alive.current ) {
					setBusy( false );
				}
			}
		},
		[ fn ]
	);

	return { run, busy, error };
}
