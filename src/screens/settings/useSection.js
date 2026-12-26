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
 * SaveBar (Save and Discard become available when edited). Without onSubmit it
 * calls state.save(). See ./parts.js for the card/row building blocks.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { api } from '../../api';
import { useToast } from '../../components/toasts';
import { ErrorBox, Loading } from '../../components/ui';
import { SaveBar } from './parts';

const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

// Settings pages reuse option sections. Store edits by page and apply only changed fields.
const drafts = new Map();
const DRAFTS_EVENT = 'scvx:drafts';

function setDraft( key, draft ) {
	const had = drafts.has( key );
	if ( draft ) {
		drafts.set( key, draft );
	} else {
		drafts.delete( key );
	}
	if ( had !== !! draft ) {
		window.dispatchEvent( new Event( DRAFTS_EVENT ) );
	}
}

/** Tab keys that hold unsaved edits, for the markers in the settings navigation. */
export function useDraftTabs() {
	const read = () => [ ...new Set( [ ...drafts.keys() ].map( ( key ) => key.slice( 0, key.lastIndexOf( '/' ) ) ) ) ];
	const [ tabs, setTabs ] = useState( read );
	useEffect( () => {
		const update = () => setTabs( read() );
		window.addEventListener( DRAFTS_EVENT, update );
		return () => window.removeEventListener( DRAFTS_EVENT, update );
	}, [] );
	return tabs;
}

const isMap = ( value ) => value !== null && typeof value === 'object' && ! Array.isArray( value );
const isNameList = ( value ) => Array.isArray( value ) && value.every( ( item ) => typeof item === 'string' );

/**
 * Put the edits that turned `before` into `edited` on top of `latest`, which
 * another page or browser window may have changed since. When both changed the
 * same value, notify the caller when it needs to review the conflict.
 */
export function mergeEdits( latest, before, edited, onConflict = () => {} ) {
	if ( same( before, edited ) || same( latest, edited ) ) {
		return latest;
	}
	if ( same( latest, before ) ) {
		return edited;
	}
	// PHP sends an empty map as [].
	if ( isMap( edited ) && ( isMap( latest ) || ! latest?.length ) ) {
		const merged = { ...latest };
		for ( const key of new Set( [ ...Object.keys( before || {} ), ...Object.keys( edited ) ] ) ) {
			if ( Object.hasOwn( edited, key ) ) {
				merged[ key ] = mergeEdits( merged[ key ], before?.[ key ], edited[ key ], onConflict );
			} else if ( Object.hasOwn( before || {}, key ) ) {
				if ( Object.hasOwn( merged, key ) && ! same( merged[ key ], before[ key ] ) ) {
					onConflict();
				}
				delete merged[ key ];
			}
		}
		return merged;
	}
	if ( [ latest, before, edited ].every( isNameList ) ) {
		return [
			...latest.filter( ( item ) => ! before.includes( item ) || edited.includes( item ) ),
			...edited.filter( ( item ) => ! before.includes( item ) && ! latest.includes( item ) ),
		];
	}
	onConflict();
	return edited;
}

const restoreDraft = ( saved, draft ) => ( draft ? mergeEdits( saved, draft.saved, draft.values ) : saved );

async function saveEdits( section, saved, values, retries = 2 ) {
	const path = `settings/${ section }`;
	const { values: latest, revision } = await api.get( path, { for_save: 1 } );
	const posted = { ...mergeEdits( latest, saved, values, () => {
		throw new Error( __( 'Another tab changed a field you edited. Review the saved settings before trying again.', 'scanvexa-seo' ) );
	} ) };
	// WordPress also lets administrators edit the tagline in its General settings.
	if ( section === 'seo' && posted.tagline === latest.tagline ) {
		delete posted.tagline;
	}
	try {
		return await api.post( path, { values: posted, revision } );
	} catch ( error ) {
		if ( retries > 0 && error.code === 'scvx_settings_stale' ) {
			return saveEdits( section, saved, values, retries - 1 );
		}
		throw error;
	}
}

export function useSection( section, seed ) {
	const toast = useToast();
	const route = useRef( new URLSearchParams( window.location.search ).get( 'tab' ) || '' ).current;
	const draftKey = route + '/' + section;
	const [ saved, setSaved ] = useState( null );
	const [ values, setValuesState ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ tick, setTick ] = useState( 0 );
	const alive = useRef( true );

	useEffect(
		() => () => {
			alive.current = false;
		},
		[]
	);

	useEffect( () => {
		let current = true;
		// seed: undefined = fetch this section; null = wait for the caller's batch; object = already loaded.
		if ( seed === null ) {
			return undefined;
		}
		if ( seed ) {
			setSaved( seed );
			setValuesState( restoreDraft( seed, drafts.get( draftKey ) ) );
			setLoading( false );
			return undefined;
		}
		setLoading( true );
		setError( null );
		api.get( `settings/${ section }` )
			.then( ( data ) => {
				if ( current ) {
					setSaved( data );
					setValuesState( restoreDraft( data, drafts.get( draftKey ) ) );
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
	}, [ section, tick, seed, draftKey ] );

	const dirty = useMemo( () => values !== null && ! same( values, saved ), [ values, saved ] );

	useEffect( () => {
		if ( dirty && saved ) {
			setDraft( draftKey, { values, saved } );
		} else if ( saved && values ) {
			setDraft( draftKey, null );
		}
	}, [ dirty, draftKey, values, saved ] );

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

	const setValues = useCallback(
		( patch ) => setValuesState( ( prev ) => ( { ...( prev || {} ), ...patch } ) ),
		[]
	);
	const setValue = useCallback(
		( key, value ) => setValues( { [ key ]: value } ),
		[ setValues ]
	);

	const save = useCallback( async () => {
		setSaving( true );
		try {
			const data = await saveEdits( section, saved, values );
			setDraft( draftKey, null );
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
	}, [ section, values, saved, toast, draftKey ] );

	const reset = useCallback( () => {
		setDraft( draftKey, null );
		setValuesState( saved );
	}, [ draftKey, saved ] );
	const reload = useCallback( () => setTick( ( n ) => n + 1 ), [] );

	const bind = useCallback(
		( key ) => ( { value: values?.[ key ] ?? '', onChange: ( v ) => setValue( key, v ) } ),
		[ values, setValue ]
	);
	const bindToggle = useCallback(
		( key ) => ( { checked: !! values?.[ key ], onChange: ( v ) => setValue( key, !! v ) } ),
		[ values, setValue ]
	);

	return {
		values,
		setValue,
		setValues,
		bind,
		bindToggle,
		save,
		saving,
		loading,
		error,
		dirty,
		reset,
		reload,
	};
}

/**
 * Several settings sections behind one form and one Save button.
 * `names` must not change
 * between renders. Returns the per-section states in `states` (same order) and
 * a combined state that SettingsForm understands.
 */
/* Requests started before the page that needs them has rendered (see prefetchBatch). */
const prefetched = new Map();

/** Start loading several sections early, so a page's data does not wait for its code. */
export function prefetchBatch( names ) {
	const key = names.join( ',' );
	if ( ! prefetched.has( key ) ) {
		prefetched.set( key, api.get( `settings-batch?sections=${ key }` ) );
	}
}

/** Load the sections used by one tab together. Save only sections with changes. */
export function useMulti( names ) {
	const [ batch, setBatch ] = useState( null ); // null: loading, false: failed (fall back to one request each)
	const [ tick, setTick ] = useState( 0 );
	const key = names.join( ',' );

	useEffect( () => {
		let live = true;
		setBatch( null );
		const early = prefetched.get( key );
		prefetched.delete( key );
		( early || api.get( `settings-batch?sections=${ key }` ) )
			.then( ( data ) => live && setBatch( data ) )
			.catch( () => live && setBatch( false ) );
		return () => {
			live = false;
		};
	}, [ key, tick ] );

	// eslint-disable-next-line react-hooks/rules-of-hooks
	const states = names.map( ( name ) =>
		useSection( name, batch === false ? undefined : batch ? batch[ name ] : null )
	);
	const loaded = states.every( ( st ) => st.values );
	const dirty = states.some( ( st ) => st.dirty );
	const saving = states.some( ( st ) => st.saving );
	const error = states.map( ( st ) => st.error ).find( Boolean ) || null;

	const save = async () => {
		for ( const st of states ) {
			if ( st.dirty ) {
				// eslint-disable-next-line no-await-in-loop
				await st.save();
			}
		}
	};

	return {
		states,
		values: loaded ? {} : null,
		dirty,
		saving,
		error,
		save,
		reset: () => states.forEach( ( st ) => st.reset() ),
		reload: () => setTick( ( n ) => n + 1 ),
	};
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
			<SaveBar
				dirty={ isDirty }
				saving={ isSaving }
				onReset={ discard }
				saveLabel={ saveLabel }
			/>
		</form>
	);
}
