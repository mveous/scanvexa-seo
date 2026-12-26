/**
 * Shows a toast after returning from the Google sign-in redirect (?status=...&message=...)
 * and strips those params from the URL. Use once per return screen; Settings handles its own.
 */
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { navigate, useParams } from '../../app/router';
import { useToast } from '../../components/toasts';

export default function useReturnStatus() {
	const params = useParams();
	const toast = useToast();

	useEffect( () => {
		const { status, message } = params;
		if ( ! [ 'connected', 'disconnected', 'error' ].includes( status ) ) {
			return;
		}
		let text = '';
		try {
			text = message ? decodeURIComponent( message ) : '';
		} catch ( e ) {
			text = message || '';
		}
		if ( status === 'error' ) {
			toast.error( text || __( 'Something went wrong.', 'scanvexa-seo' ) );
		} else {
			toast.success(
				text ||
					( status === 'connected'
						? __( 'Google connected.', 'scanvexa-seo' )
						: __( 'Google disconnected.', 'scanvexa-seo' ) )
			);
		}
		navigate( { status: null, message: null }, { replace: true } );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ params.status ] );
}
