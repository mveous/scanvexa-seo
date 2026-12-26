/**
 * Batched SEO scan. Calls POST scan until the server says it is finished.
 * Safe against double clicks (ref guard + the server-side lock) and against a
 * batch that makes no progress, so the loop can never spin forever.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { api } from '../../api';

// A page can end the request while it is read, for example with a redirect in a
// shortcode or a PHP error. The server notes that page and skips it on the next call.
const INTERRUPTED = [ 'invalid_json', 'internal_server_error', 'fetch_error' ];
const MAX_IN_A_ROW = 10;

export default function useScan( { onFinished } ) {
	const [ state, setState ] = useState( { running: false, done: 0, total: 0, error: null } );
	const busy = useRef( false );
	const alive = useRef( true );

	useEffect( () => () => {
		alive.current = false;
	}, [] );

	const start = useCallback( async ( category = '' ) => {
		if ( busy.current ) {
			return;
		}
		busy.current = true;
		setState( { running: true, done: 0, total: 0, error: null } );

		let done = 0;
		let error = null;
		let scanId = 0;
		let interruptions = 0;
		try {
			while ( alive.current ) {
				let data;
				try {
					data = await api.post( 'scan', { category, scan_id: scanId } );
				} catch ( err ) {
					if ( ! INTERRUPTED.includes( err.code ) ) {
						throw err;
					}
					interruptions++;
					if ( interruptions > MAX_IN_A_ROW ) {
						throw new Error( __( 'The scan was interrupted too many times. Look for errors in the PHP error log of your site, then run the scan again.', 'scanvexa-seo' ) );
					}
					await new Promise( ( resolve ) => setTimeout( resolve, 1000 ) );
					continue;
				}
				interruptions = 0;
				if ( data.locked ) {
					throw new Error( __( 'Another scan is already running. Wait for it to finish, then try again.', 'scanvexa-seo' ) );
				}
				const handled = ( data.processed || 0 ) + ( data.failed || 0 ) + ( data.skipped || 0 );
				done += handled;
				if ( data.finished ) {
					break;
				}
				scanId = data.scan_id;
				if ( handled === 0 ) {
					throw new Error( __( 'The scan made no progress. Please try again.', 'scanvexa-seo' ) );
				}
				if ( alive.current ) {
					setState( { running: true, done, total: done + ( data.remaining || 0 ), error: null } );
				}
			}
		} catch ( err ) {
			error = err.message;
		}

		busy.current = false;
		if ( alive.current ) {
			setState( { running: false, done, total: done, error } );
			onFinished( error );
		}
	}, [ onFinished ] );

	return { ...state, start };
}
