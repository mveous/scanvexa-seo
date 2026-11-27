/**
 * Shared hooks/components for settings tabs.
 *
 * Usage in a tab (src/screens/settings/tabs/<key>.js):
 *
 *   import { useSection, SettingsForm } from '../useSection';
 *
 *   export default function Tab() {
 *     const s = useSection( 'seo' );                 // GET/POST scvx/v1/settings/seo
 *     return (
 *       <SettingsForm state={ s }>                   // loading/error/Save handled for you
 *         <TextField label="..." { ...s.bind( 'title_separator' ) } />
 *         <Toggle label="..." { ...s.bindToggle( 'noindex_paginated' ) } />
 *       </SettingsForm>
 *     );
 *   }
 *
 * useSection( section ) -> {
 *   values,                // current (edited) values of the section, null until loaded
 *   setValue( key, v ),    // change one field
 *   setValues( patch ),    // change several fields
 *   bind( key ),           // { value, onChange } for TextField / SelectField / TextArea
 *   bindToggle( key ),     // { checked, onChange } for Toggle / Checkbox
 *   save(),                // POST { values }; toasts; resets dirty from the sanitised reply
 *   saving, loading, error, dirty,
 *   reset(),               // discard edits
 *   reload(),              // refetch
 * }
 *
 * <SettingsForm state onSubmit? onReset? dirty? saving? saveLabel?> renders the loading
 * and error states, a <form> with a vertical stack for your cards and ONE sticky
 * SaveBar (Save disabled until dirty, Discard when dirty). Without onSubmit it
 * calls state.save(). See ./parts.js for the card/row building blocks.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { api } from '../../api';
import { useToast } from '../../components/toasts';
import { ErrorBox, Loading } from '../../components/ui';
import { SaveBar } from './parts';

const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

export function useSection( section ) {
	const toast = useToast();
	const [ saved, setSaved ] = useState( null );
	const [ values, setValuesState ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ tick, setTick ] = useState( 0 );
	const alive = useRef( true );

	useEffect( () => () => {
		alive.current = false;
	}, [] );

	useEffect( () => {
		let current = true;
		setLoading( true );
		setError( null );
		api.get( `settings/${ section }` )
			.then( ( data ) => {
				if ( current ) {
					setSaved( data );
					setValuesState( data );
					setLoading( false );
				}
			} )
			.catch( ( err ) => {
				if ( current ) {
					setError( err.message );
					setLoading( false );
				}
			} );
		return () => {
			current = false;
		};
	}, [ section, tick ] );

	const dirty = useMemo( () => values !== null && ! same( values, saved ), [ values, saved ] );

	// Warn before leaving with unsaved edits.
	useEffect( () => {
		if ( ! dirty ) {
			return undefined;
		}
		const warn = ( event ) => {
			event.preventDefault();
			event.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	const setValues = useCallback( ( patch ) => setValuesState( ( prev ) => ( { ...( prev || {} ), ...patch } ) ), [] );
	const setValue = useCallback( ( key, value ) => setValues( { [ key ]: value } ), [ setValues ] );

	const save = useCallback( async () => {
		setSaving( true );
		try {
			const data = await api.post( `settings/${ section }`, { values } );
			if ( alive.current ) {
				setSaved( data );
				setValuesState( data );
				setError( null );
			}
			toast.success( __( 'Settings saved.', 'scanvexa-seo' ) );
			return data;
		} catch ( err ) {
			toast.error( err.message || __( 'Settings could not be saved.', 'scanvexa-seo' ) );
			return null;
		} finally {
			if ( alive.current ) {
				setSaving( false );
			}
		}
	}, [ section, values, toast ] );

	const reset = useCallback( () => setValuesState( saved ), [ saved ] );
	const reload = useCallback( () => setTick( ( n ) => n + 1 ), [] );

	const bind = useCallback( ( key ) => ( { value: values?.[ key ] ?? '', onChange: ( v ) => setValue( key, v ) } ), [ values, setValue ] );
	const bindToggle = useCallback( ( key ) => ( { checked: !! values?.[ key ], onChange: ( v ) => setValue( key, !! v ) } ), [ values, setValue ] );

	return { values, setValue, setValues, bind, bindToggle, save, saving, loading, error, dirty, reset, reload };
}

export function SettingsForm( { state, onSubmit, onReset, dirty, saving, saveLabel, children } ) {
	const isDirty = dirty ?? state?.dirty ?? false;
	const isSaving = saving ?? state?.saving ?? false;
	const discard = onReset || state?.reset;

	if ( state && ! state.values ) {
		if ( state.error ) {
			return <ErrorBox message={ state.error } onRetry={ state.reload } />;
		}
		return <Loading />;
	}

	return (
		<form
			className="scvx-st-form"
			onSubmit={ ( event ) => {
				event.preventDefault();
				if ( ! isDirty || isSaving ) {
					return;
				}
				if ( onSubmit ) {
					onSubmit( event );
				} else if ( state ) {
					state.save();
				}
			} }
		>
			<div className="scvx-st-stack">{ children }</div>
			<SaveBar dirty={ isDirty } saving={ isSaving } onReset={ discard } saveLabel={ saveLabel } />
		</form>
	);
}
