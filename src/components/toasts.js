/**
 * Toast notifications. `useToast()` -> { success( msg ), error( msg ) }.
 * Rendered in a polite live region so screen readers announce them.
 */
import { createContext, useCallback, useContext, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { AlertIcon, CheckIcon, CloseIcon } from './icons';

const ToastContext = createContext( { success() {}, error() {} } );

let counter = 0;

export function ToastProvider( { children } ) {
	const [ toasts, setToasts ] = useState( [] );

	const dismiss = useCallback(
		( id ) => setToasts( ( list ) => list.filter( ( toast ) => toast.id !== id ) ),
		[]
	);

	const push = useCallback(
		( type, message ) => {
			const id = ++counter;
			setToasts( ( list ) => [ ...list, { id, type, message } ] );
			window.setTimeout( () => dismiss( id ), type === 'error' ? 10000 : 5000 );
		},
		[ dismiss ]
	);

	const api = useMemo(
		() => ( {
			success: ( message ) => push( 'success', message ),
			error: ( message ) => push( 'error', message ),
		} ),
		[ push ]
	);

	return (
		<ToastContext.Provider value={ api }>
			{ children }
			<div className="scvx-toasts" aria-live="polite" role="status">
				{ toasts.map( ( toast ) => (
					<div key={ toast.id } className={ `scvx-toast scvx-toast--${ toast.type }` }>
						<span className="scvx-toast__icon">
							{ toast.type === 'error' ? (
								<AlertIcon size={ 18 } />
							) : (
								<CheckIcon size={ 18 } />
							) }
						</span>
						<span className="scvx-toast__message">{ toast.message }</span>
						<button
							type="button"
							className="scvx-toast__close"
							aria-label={ __( 'Dismiss', 'scanvexa-seo' ) }
							onClick={ () => dismiss( toast.id ) }
						>
							<CloseIcon size={ 16 } />
						</button>
					</div>
				) ) }
			</div>
		</ToastContext.Provider>
	);
}

export const useToast = () => useContext( ToastContext );
