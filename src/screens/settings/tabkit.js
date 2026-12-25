/**
 * Small presentation kit shared by the "tools" group of settings tabs
 * (tools, content, schema, sitemap, breadcrumbs, llms, privacy, compatibility,
 * advanced, extras, local, reports, multilingual, abilities, woocommerce).
 *
 * Presentation only: Section (card with heading), ToggleRow (label + help
 * left, switch right), FieldGrid, PillGroup (multi-select chips), Advanced
 * (collapsed options), StatusBanner, KeyValues, CodePanel, SaveFoot.
 * `useModuleSection( path )` is the shared loader/saver for the module REST
 * endpoints (`{ values, ... }` in and out) and used to be copied into each tab.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { api } from '../../api';
import { useToast } from '../../components/toasts';
import { Button, Card } from '../../components/ui';
import { Icon } from '../../components/icons';
import './tabkit.css';

const cx = ( ...parts ) => parts.filter( Boolean ).join( ' ' );

let counter = 0;
const useUid = () => useState( () => `scvx-tk-${ ++counter }` )[ 0 ];

/** Load one module endpoint and save its `values` back to it. */
export function useModuleSection( path ) {
	const toast = useToast();
	const [ payload, setPayload ] = useState( null );
	const [ values, setValues ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ tick, setTick ] = useState( 0 );
	const alive = useRef( true );

	useEffect( () => () => {
		alive.current = false;
	}, [] );

	useEffect( () => {
		let live = true;
		setError( null );
		api.get( path )
			.then( ( data ) => {
				if ( live ) {
					setPayload( data );
					setValues( data.values );
				}
			} )
			.catch( ( err ) => {
				if ( live ) {
					setError( err.message );
				}
			} );
		return () => {
			live = false;
		};
	}, [ path, tick ] );

	const dirty = !! values && JSON.stringify( values ) !== JSON.stringify( payload?.values );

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

	const save = useCallback( async () => {
		setSaving( true );
		try {
			const data = await api.post( path, { values } );
			if ( alive.current ) {
				setPayload( data );
				setValues( data.values );
			}
			if ( data.notice ) {
				toast.error( data.notice );
			} else {
				toast.success( __( 'Settings saved.', 'scanvexa-seo' ) );
			}
		} catch ( err ) {
			toast.error( err.message || __( 'Settings could not be saved.', 'scanvexa-seo' ) );
		} finally {
			if ( alive.current ) {
				setSaving( false );
			}
		}
	}, [ path, values, toast ] );

	return {
		payload,
		values,
		dirty,
		saving,
		error,
		save,
		reload: () => setTick( ( n ) => n + 1 ),
		reset: () => setValues( payload?.values ?? null ),
		setValue: ( key, value ) => setValues( ( prev ) => ( { ...prev, [ key ]: value } ) ),
	};
}

/** Page wrapper: consistent vertical rhythm for cards and forms. */
export function TabPage( { children } ) {
	return <div className="scvx-tkpage">{ children }</div>;
}

/** Card with a heading and a one-line help text. Add-on tabs may still pass `icon`; cards no longer show one. */
export function Section( { title, help, actions, className, children } ) {
	return (
		<Card
			className={ cx( 'scvx-tk-card', className ) }
			title={ title }
			description={ help }
			actions={ actions }
		>
			{ children }
		</Card>
	);
}

/** Label + help on the left, switch on the right. */
export function ToggleRow( { label, help, checked, onChange, disabled } ) {
	const id = useUid();
	return (
		<div className={ cx( 'scvx-tk-row', disabled && 'is-disabled' ) }>
			<div className="scvx-tk-row__text">
				<label className="scvx-tk-row__label" htmlFor={ id }>
					{ label }
				</label>
				{ help && (
					<p className="scvx-tk-row__help" id={ `${ id }-help` }>
						{ help }
					</p>
				) }
			</div>
			<input
				id={ id }
				type="checkbox"
				role="switch"
				className="scvx-tk-switch"
				checked={ !! checked }
				disabled={ disabled }
				aria-describedby={ help ? `${ id }-help` : undefined }
				onChange={ ( event ) => onChange( event.target.checked ) }
			/>
		</div>
	);
}

/** A list of ToggleRows (or other rows) separated by hairlines. */
export function Rows( { children } ) {
	return <div className="scvx-tk-rows">{ children }</div>;
}

/** Responsive field grid: two columns when there is room. */
export function FieldGrid( { children, className } ) {
	return <div className={ cx( 'scvx-tk-grid', className ) }>{ children }</div>;
}

/** Full-width cell inside a FieldGrid. */
export function Span( { children } ) {
	return <div className="scvx-tk-span">{ children }</div>;
}

/** Multi-select as toggle chips. items: [ { value, label } ] */
export function PillGroup( { legend, help, items, value, onChange } ) {
	const toggle = ( name, on ) => onChange( on ? [ ...value, name ] : value.filter( ( n ) => n !== name ) );
	return (
		<fieldset className="scvx-tk-pills">
			<legend className="scvx-tk-pills__legend">{ legend }</legend>
			{ help && <p className="scvx-tk-row__help">{ help }</p> }
			<div className="scvx-tk-pills__list">
				{ items.map( ( item ) => (
					<label key={ item.value } className="scvx-tk-pill">
						<input
							type="checkbox"
							className="scvx-tk-pill__input"
							checked={ value.includes( item.value ) }
							onChange={ ( event ) => toggle( item.value, event.target.checked ) }
						/>
						<span className="scvx-tk-pill__box">{ item.label }</span>
					</label>
				) ) }
			</div>
		</fieldset>
	);
}

/** Rarely used options, collapsed by default. `description` shows even while closed; `defaultOpen` only decides the first render. */
export function Advanced( { title, description, defaultOpen = false, children } ) {
	const [ initiallyOpen ] = useState( defaultOpen );
	return (
		<details className="scvx-tk-adv" open={ initiallyOpen || undefined }>
			<summary>
				<span className="scvx-tk-adv__titles">
					<span>{ title || __( 'Advanced options', 'scanvexa-seo' ) }</span>
					{ description && <span className="scvx-tk-adv__desc">{ description }</span> }
				</span>
				<Icon name="chevron" size={ 16 } />
			</summary>
			<div className="scvx-tk-adv__body">{ children }</div>
		</details>
	);
}

/** Status banner: tone ok | warn | off | info, icon, title, text, chips as children. */
export function StatusBanner( { tone = 'off', icon, title, text, children } ) {
	const fallback = { ok: 'check', warn: 'alert', off: 'info', info: 'info' }[ tone ] || 'info';
	return (
		<div className={ cx( 'scvx-tk-banner', `scvx-tk-banner--${ tone }` ) } role="status">
			<span className="scvx-tk-banner__icon">
				<Icon name={ icon || fallback } size={ 20 } />
			</span>
			<div className="scvx-tk-banner__body">
				<p className="scvx-tk-banner__title">{ title }</p>
				{ text && <div className="scvx-tk-banner__text">{ text }</div> }
			</div>
			{ children && <div className="scvx-tk-banner__chips">{ children }</div> }
		</div>
	);
}

/** Definition list as tidy label/value rows. rows: [ [ label, node ] ] */
export function KeyValues( { rows } ) {
	return (
		<dl className="scvx-tk-kv">
			{ rows.map( ( [ label, value ], index ) => (
				<div key={ index } className="scvx-tk-kv__row">
					<dt>{ label }</dt>
					<dd>{ value }</dd>
				</div>
			) ) }
		</dl>
	);
}

/** Dark, scrollable code/preview panel with a small title bar. */
export function CodePanel( { title, meta, label, children } ) {
	return (
		<div className="scvx-tk-code">
			<div className="scvx-tk-code__bar">
				<span>{ title }</span>
				{ meta && <span className="scvx-tk-code__meta">{ meta }</span> }
			</div>
			<pre className="scvx-tk-code__body" tabIndex={ 0 } aria-label={ label || title }>
				{ children }
			</pre>
		</div>
	);
}

/** Footer of a card with its own Save button (used where a tab saves per card). */
export function SaveFoot( { dirty, saving, label, children } ) {
	return (
		<div className="scvx-tk-foot">
			<Button primary type="submit" loading={ saving } disabled={ ! dirty || saving } accessibleWhenDisabled>
				{ label || __( 'Save changes', 'scanvexa-seo' ) }
			</Button>
			{ dirty && ! saving && <span className="scvx-tk-foot__hint">{ __( 'Unsaved changes', 'scanvexa-seo' ) }</span> }
			{ children }
		</div>
	);
}
