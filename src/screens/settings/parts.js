/**
 * Settings building blocks (stable API, safe to reuse from any settings tab).
 * Styles live in ./style.css, tokens only.
 *
 *   <SettingsCard title description? icon? actions? collapsible? defaultOpen? >
 *       A card section: icon tile + heading + one-line help, then the body.
 *       `icon` is an icons.js name ('globe', 'shield', ...). `collapsible` renders it as
 *       a <details> disclosure (use for advanced options); `defaultOpen` (default true).
 *   <FieldGrid cols={ 2 }>      Responsive grid for fields (collapses to 1 column when narrow).
 *   <FieldRow label help? >     Label + help on the left, the control (children) on the right.
 *   <ToggleRow label help? checked onChange disabled? >   Switch row (role="switch").
 *       Spread `s.bindToggle( 'key' )` into it: <ToggleRow label="..." { ...s.bindToggle( 'k' ) } />.
 *   <Segmented label value options onChange >   Radio-style pill group; options: [ { value, label } ].
 *   <Meter value max tone? label? >             Progress bar (tone: ok | warn | danger).
 *   <Hint tone? >text</Hint>                     Inline validation/help line (tone: warn | danger | ok).
 *   <SettingsStack>                              Vertical stack with consistent gaps for cards.
 *   <SaveBar dirty saving onReset? saveLabel? >  Sticky single save area (used by SettingsForm).
 *   useUid( prefix )                             Stable unique id for label/aria wiring.
 *
 * Wrap a tab in <SettingsForm state={ s }> (./useSection.js): it renders the stack and the SaveBar.
 */
import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { ChevronIcon, Icon } from '../../components/icons';
import { Button } from '../../components/ui';

const cx = ( ...parts ) => parts.filter( Boolean ).join( ' ' );

let counter = 0;
export function useUid( prefix = 'scvx-st' ) {
	const ref = useRef( null );
	if ( ref.current === null ) {
		counter += 1;
		ref.current = `${ prefix }-${ counter }`;
	}
	return ref.current;
}

export function SettingsStack( { children, className } ) {
	return <div className={ cx( 'scvx-st-stack', className ) }>{ children }</div>;
}

function CardHead( { title, description, icon, actions, chevron } ) {
	return (
		<>
			{ icon && (
				<span className="scvx-st-tile" aria-hidden="true">
					<Icon name={ icon } size={ 18 } />
				</span>
			) }
			<span className="scvx-st-card__titles">
				<h3 className="scvx-st-card__title">{ title }</h3>
				{ description && <span className="scvx-st-card__desc">{ description }</span> }
			</span>
			{ actions }
			{ chevron && <ChevronIcon size={ 18 } className="scvx-st-card__chevron" /> }
		</>
	);
}

export function SettingsCard( {
	title,
	description,
	icon,
	actions,
	children,
	className,
	collapsible = false,
	defaultOpen = true,
} ) {
	if ( collapsible ) {
		return (
			<details
				className={ cx( 'scvx-card scvx-st-card scvx-st-card--collapsible', className ) }
				open={ defaultOpen }
			>
				<summary className="scvx-st-card__head">
					<CardHead
						title={ title }
						description={ description }
						icon={ icon }
						actions={ actions }
						chevron
					/>
				</summary>
				<div className="scvx-st-card__body">{ children }</div>
			</details>
		);
	}
	return (
		<section className={ cx( 'scvx-card scvx-st-card', className ) }>
			<header className="scvx-st-card__head">
				<CardHead
					title={ title }
					description={ description }
					icon={ icon }
					actions={ actions }
				/>
			</header>
			<div className="scvx-st-card__body">{ children }</div>
		</section>
	);
}

export function FieldGrid( { cols = 2, children, className } ) {
	return (
		<div className={ cx( 'scvx-st-grid', `scvx-st-grid--${ cols }`, className ) }>
			{ children }
		</div>
	);
}

export function Hint( { tone, children } ) {
	if ( ! children ) {
		return null;
	}
	return (
		<p className={ cx( 'scvx-st-hint', tone && `scvx-st-hint--${ tone }` ) }>{ children }</p>
	);
}

export function FieldRow( { label, help, children, className } ) {
	const id = useUid( 'scvx-st-row' );
	return (
		<div className={ cx( 'scvx-st-row', className ) } role="group" aria-labelledby={ id }>
			<div className="scvx-st-row__text">
				<span className="scvx-st-row__label" id={ id }>
					{ label }
				</span>
				{ help && <span className="scvx-st-row__help">{ help }</span> }
			</div>
			<div className="scvx-st-row__control">{ children }</div>
		</div>
	);
}

export function ToggleRow( { label, help, checked, onChange, disabled = false } ) {
	const id = useUid( 'scvx-st-sw' );
	return (
		<div className="scvx-st-row">
			<div className="scvx-st-row__text">
				<span className="scvx-st-row__label" id={ `${ id }-l` }>
					{ label }
				</span>
				{ help && (
					<span className="scvx-st-row__help" id={ `${ id }-h` }>
						{ help }
					</span>
				) }
			</div>
			<button
				type="button"
				role="switch"
				className="scvx-st-switch"
				aria-checked={ !! checked }
				aria-labelledby={ `${ id }-l` }
				aria-describedby={ help ? `${ id }-h` : undefined }
				disabled={ disabled }
				onClick={ () => onChange( ! checked ) }
			>
				<span className="scvx-st-switch__knob" />
			</button>
		</div>
	);
}

export function Segmented( { label, value, options, onChange } ) {
	return (
		<div className="scvx-st-seg" role="radiogroup" aria-label={ label }>
			{ options.map( ( option ) => (
				<button
					key={ option.value }
					type="button"
					role="radio"
					aria-checked={ value === option.value }
					className={ cx( 'scvx-st-seg__item', value === option.value && 'is-on' ) }
					onClick={ () => onChange( option.value ) }
				>
					{ option.label }
				</button>
			) ) }
		</div>
	);
}

export function Meter( { value, max, tone = 'ok', label } ) {
	const pct = max > 0 ? Math.min( 100, Math.round( ( value / max ) * 100 ) ) : 0;
	return (
		<div
			className={ cx( 'scvx-st-meter', `scvx-st-meter--${ tone }` ) }
			role="progressbar"
			aria-label={ label }
			aria-valuemin={ 0 }
			aria-valuemax={ max }
			aria-valuenow={ Math.min( value, max ) }
		>
			<span className="scvx-st-meter__bar" style={ { inlineSize: `${ pct }%` } } />
		</div>
	);
}

export function SaveBar( { dirty, saving, onReset, saveLabel } ) {
	// Nothing changed: no bar. It appears as soon as a field is edited.
	if ( ! dirty && ! saving ) {
		return null;
	}
	let message = __( 'All changes saved', 'scanvexa-seo' );
	if ( saving ) {
		message = __( 'Saving…', 'scanvexa-seo' );
	} else if ( dirty ) {
		message = __( 'You have unsaved changes', 'scanvexa-seo' );
	}
	return (
		<div className={ cx( 'scvx-st-savebar', dirty && 'is-dirty' ) }>
			<span className="scvx-st-savebar__msg" role="status" aria-live="polite">
				<span className="scvx-st-savebar__dot" aria-hidden="true" />
				{ message }
			</span>
			{ dirty && onReset && (
				<Button ghost onClick={ onReset } disabled={ saving }>
					{ __( 'Discard', 'scanvexa-seo' ) }
				</Button>
			) }
			<Button
				primary
				type="submit"
				loading={ saving }
				disabled={ ! dirty || saving }
				accessibleWhenDisabled
			>
				{ saveLabel || __( 'Save changes', 'scanvexa-seo' ) }
			</Button>
		</div>
	);
}
