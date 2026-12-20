/**
 * Toasts the result of the classic admin-post Google flow (?status=...&message=...)
 * and removes the arguments from the address. Use once per screen that can be a
 * sign-in return target (the settings shell does its own).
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
