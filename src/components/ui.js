/**
 * Shared UI kit. Thin wrappers over @wordpress/components (WordPress's own
 * accessible controls) styled with the plugin's design tokens and the
 * existing .scvx-* classes from admin/css/admin.css, so React screens look
 * identical to the rest of the plugin and add almost no CSS.
 */
import {
	Button as WpButton,
	ToggleControl,
	SelectControl,
	TextControl,
	TextareaControl,
	CheckboxControl,
	Spinner as WpSpinner,
	Modal as WpModal,
	Notice as WpNotice,
} from '@wordpress/components';
import { Children, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { Link } from '../app/router';
import { ChevronIcon, DashIcon } from './icons';

const cx = ( ...parts ) => parts.filter( Boolean ).join( ' ' );

/**
 * Masonry layout for cards of different heights. Cards are measured and each one
 * goes into the currently shortest column, so there are no empty gaps beside tall
 * cards. It re-packs by itself when the width changes or a card grows, shrinks,
 * appears or disappears (ResizeObserver).
 */
const MASONRY_MIN = 340; // px, default narrowest column
const MASONRY_GAP = 16; // px

export function Masonry( { children, className, minWidth = MASONRY_MIN } ) {
	const ref = useRef( null );

	useLayoutEffect( () => {
		const container = ref.current;
		if ( ! container ) {
			return undefined;
		}

		let frame = 0;
		const layout = () => {
			frame = 0;
			const width = container.clientWidth;
			const columns = Math.max(
				1,
				Math.floor( ( width + MASONRY_GAP ) / ( minWidth + MASONRY_GAP ) )
			);
			const columnWidth = ( width - ( columns - 1 ) * MASONRY_GAP ) / columns;
			const heights = new Array( columns ).fill( 0 );

			Array.from( container.children ).forEach( ( item ) => {
				item.style.width = `${ columnWidth }px`;
				const column = heights.indexOf( Math.min( ...heights ) );
				item.style.transform = `translate(${ column * ( columnWidth + MASONRY_GAP ) }px, ${
					heights[ column ]
				}px)`;
				heights[ column ] += item.offsetHeight + MASONRY_GAP;
			} );

			container.style.height = `${ Math.max( 0, Math.max( ...heights ) - MASONRY_GAP ) }px`;
		};
		const schedule = () => {
			if ( ! frame ) {
				frame = window.requestAnimationFrame( layout );
			}
		};

		layout();
		const observer = new window.ResizeObserver( schedule );
		observer.observe( container );
		Array.from( container.children ).forEach( ( item ) => observer.observe( item ) );

		return () => {
			observer.disconnect();
			if ( frame ) {
				window.cancelAnimationFrame( frame );
			}
		};
	} );

	return (
		<div ref={ ref } className={ cx( 'scvx-masonry', className ) }>
			{ Children.toArray( children ).map( ( child, index ) => (
				<div className="scvx-masonry__item" key={ child.key || index }>
					{ child }
				</div>
			) ) }
		</div>
	);
}

/**
 * Modal dialog (focus trap, Esc to close, overlay) for wizards and confirmations.
 * <Modal title onClose size="medium|large" footer={ buttons }>...</Modal>
 */
export function Modal( {
	title,
	onClose,
	size = 'medium',
	footer,
	className,
	children,
	...props
} ) {
	return (
		<WpModal
			title={ title }
			onRequestClose={ onClose }
			className={ cx( 'scvx-modal', `scvx-modal--${ size }`, className ) }
			overlayClassName="scvx-modal-overlay"
			{ ...props }
		>
			<div className="scvx-modal__body">{ children }</div>
			{ footer && <div className="scvx-modal__footer">{ footer }</div> }
		</WpModal>
	);
}

/* ---------- Layout ---------- */

export function Card( { title, description, actions, children, className, cta = false } ) {
	return (
		<section className={ cx( 'scvx-card', cta && 'scvx-card--cta', className ) }>
			{ ( title || actions ) && (
				<div className="scvx-card__header">
					{ title && <h3 className="scvx-card__title">{ title }</h3> }
					{ actions }
				</div>
			) }
			{ description && <p className="scvx-field__help">{ description }</p> }
			{ children }
		</section>
	);
}

export function Disclosure( { title, children, defaultOpen = false, className, id } ) {
	return (
		<details
			id={ id }
			className={ cx( 'scvx-disclosure', className ) }
			open={ defaultOpen || undefined }
		>
			<summary>{ title }</summary>
			<div className="scvx-disclosure__body">{ children }</div>
		</details>
	);
}

export function Grid( { children, className } ) {
	return <div className={ cx( 'scvx-grid scvx-grid--cards', className ) }>{ children }</div>;
}

export function Stat( { label, value, hint, tone, icon } ) {
	return (
		<div className="scvx-mini-stat">
			<span className="scvx-mini-stat__label">
				{ icon && <DashIcon name={ icon } size={ 16 } /> }
				{ label }
			</span>
			<span
				className={ cx(
					'scvx-mini-stat__value',
					tone && `scvx-mini-stat__value--${ tone }`
				) }
			>
				{ value }
			</span>
			{ hint && <span className="scvx-mini-stat__hint">{ hint }</span> }
		</div>
	);
}

/* ---------- Actions ---------- */

/**
 * Button. primary = brand, default = outlined, danger = destructive, `ghost` = quiet,
 * `loading` shows a busy state and blocks double clicks.
 */
export function Button( {
	primary = false,
	danger = false,
	ghost = false,
	loading = false,
	className,
	children,
	...props
} ) {
	return (
		<WpButton
			variant={ primary ? 'primary' : 'secondary' }
			isDestructive={ danger }
			isBusy={ loading || undefined }
			aria-disabled={ loading || undefined }
			className={ cx(
				'scvx-btn',
				ghost && 'scvx-btn--ghost',
				loading && 'is-loading',
				className
			) }
			{ ...props }
			onClick={ loading ? undefined : props.onClick }
		>
			{ children }
		</WpButton>
	);
}

/** Destructive button that asks inline instead of using window.confirm. */
export function ConfirmButton( { label, confirmLabel, onConfirm, busy, ...props } ) {
	const [ asking, setAsking ] = useState( false );

	if ( ! asking ) {
		return (
			<Button danger onClick={ () => setAsking( true ) } { ...props }>
				{ label }
			</Button>
		);
	}

	return (
		<span className="scvx-confirm" role="group" aria-label={ label }>
			<Button
				danger
				isBusy={ busy }
				onClick={ async () => {
					await onConfirm();
					setAsking( false );
				} }
			>
				{ confirmLabel || __( 'Yes, continue', 'scanvexa-seo' ) }
			</Button>
			<Button onClick={ () => setAsking( false ) }>{ __( 'Cancel', 'scanvexa-seo' ) }</Button>
		</span>
	);
}

export { Link };

/* ---------- Form fields ---------- */

export const TextField = ( props ) => (
	<TextControl __nextHasNoMarginBottom __next40pxDefaultSize { ...props } />
);
export const TextArea = ( props ) => <TextareaControl __nextHasNoMarginBottom { ...props } />;
export const SelectField = ( props ) => (
	<SelectControl __nextHasNoMarginBottom __next40pxDefaultSize { ...props } />
);
export const Toggle = ( props ) => <ToggleControl __nextHasNoMarginBottom { ...props } />;
export const Checkbox = ( props ) => <CheckboxControl __nextHasNoMarginBottom { ...props } />;

/* ---------- Feedback ---------- */

export function Notice( { status = 'info', children, onRemove } ) {
	return (
		<WpNotice
			status={ status }
			isDismissible={ !! onRemove }
			onRemove={ onRemove }
			className="scvx-react-notice"
		>
			{ children }
		</WpNotice>
	);
}

export function Spinner() {
	return <WpSpinner />;
}

/** Soft pulsing placeholder block. Size it with `width`/`height` (CSS values) or a class. */
export function Skeleton( { width, height, className } ) {
	const style = width || height ? { inlineSize: width, blockSize: height } : undefined;
	return <span className={ cx( 'scvx-skel', className ) } style={ style } aria-hidden="true" />;
}

/** A card-shaped skeleton: title line + `lines` text lines. */
export function CardSkeleton( { lines = 3 } ) {
	return (
		<div className="scvx-card scvx-card--skeleton" aria-hidden="true">
			<Skeleton className="scvx-skel--title" />
			{ Array.from( { length: lines }, ( _, i ) => (
				<Skeleton
					key={ i }
					className={ i === lines - 1 ? 'scvx-skel--short' : undefined }
				/>
			) ) }
		</div>
	);
}

/** Loading state. Skeleton cards by default; `inline` keeps the small spinner + text. */
export function Loading( { label, inline = false } ) {
	const text = label || __( 'Loading…', 'scanvexa-seo' );
	if ( inline ) {
		return (
			<p className="scvx-loading" role="status">
				<WpSpinner /> { text }
			</p>
		);
	}
	return (
		<div className="scvx-loading-cards" role="status">
			<span className="screen-reader-text">{ text }</span>
			<CardSkeleton />
			<CardSkeleton lines={ 2 } />
		</div>
	);
}

export function ErrorBox( { message, onRetry } ) {
	return (
		<Notice status="error">
			{ message || __( 'Something went wrong.', 'scanvexa-seo' ) }{ ' ' }
			{ onRetry && (
				<Button variant="link" onClick={ onRetry }>
					{ __( 'Try again', 'scanvexa-seo' ) }
				</Button>
			) }
		</Notice>
	);
}

export function Empty( { icon = 'yes-alt', title, children, action } ) {
	return (
		<div className="scvx-empty">
			<span className="scvx-empty__icon">
				<DashIcon name={ icon } size={ 28 } />
			</span>
			{ title && <p className="scvx-empty__title">{ title }</p> }
			{ children && <p className="scvx-field__help">{ children }</p> }
			{ action && <div className="scvx-empty__action">{ action }</div> }
		</div>
	);
}

/** Pill-style status badge. Colour is always paired with the text. */
export function Badge( { tone = 'off', children } ) {
	return (
		<span className={ cx( 'scvx-badge scvx-badge--sm', `scvx-badge--${ tone }` ) }>
			{ children }
		</span>
	);
}

export function Chip( { tone = 'off', icon, children } ) {
	return (
		<span className={ cx( 'scvx-chip', `scvx-chip--${ tone }` ) }>
			{ icon && <DashIcon name={ icon } size={ 14 } /> }
			{ children }
		</span>
	);
}

/* ---------- Navigation ---------- */

/** Sub-tabs inside a screen. `value` is the active key; `onChange( key )` navigates. */
export function SubTabs( { tabs, value, onChange, label } ) {
	return (
		<nav className="scvx-subtabs" aria-label={ label || __( 'Sections', 'scanvexa-seo' ) }>
			{ tabs.map( ( tab ) => (
				<a
					key={ tab.key }
					href={ tab.href || '#' }
					className={ cx( 'scvx-subtabs__link', value === tab.key && 'is-active' ) }
					aria-current={ value === tab.key ? 'page' : undefined }
					onClick={ ( event ) => {
						event.preventDefault();
						onChange( tab.key );
					} }
				>
					{ tab.label }
					{ tab.count > 0 && <span className="scvx-subtabs__count">{ tab.count }</span> }
				</a>
			) ) }
		</nav>
	);
}

export function Pagination( { page, total, perPage, onChange } ) {
	const pages = Math.max( 1, Math.ceil( total / perPage ) );
	if ( pages < 2 ) {
		return null;
	}
	return (
		<nav className="scvx-pagination" aria-label={ __( 'Pagination', 'scanvexa-seo' ) }>
			<Button
				disabled={ page <= 1 }
				onClick={ () => onChange( page - 1 ) }
				aria-label={ __( 'Previous page', 'scanvexa-seo' ) }
			>
				<ChevronIcon size={ 16 } className="scvx-rot-90" />
			</Button>
			<span className="scvx-pagination__status">
				{ /* translators: 1: current page, 2: number of pages */ }
				{ sprintf( __( 'Page %1$s of %2$s', 'scanvexa-seo' ), page, pages ) }
			</span>
			<Button
				disabled={ page >= pages }
				onClick={ () => onChange( page + 1 ) }
				aria-label={ __( 'Next page', 'scanvexa-seo' ) }
			>
				<ChevronIcon size={ 16 } className="scvx-rot-270" />
			</Button>
		</nav>
	);
}

/* ---------- Data table ---------- */

/**
 * Simple table with optional row selection.
 *
 * columns: [ { key, label, render?( row ) } ]
 * selectable + selected (Set of ids) + onSelect( Set ) enable the checkbox column.
 */
export function DataTable( {
	columns,
	rows,
	rowKey = 'id',
	selectable = false,
	selected,
	onSelect,
	empty,
} ) {
	if ( ! rows || rows.length === 0 ) {
		return empty || null;
	}
	const ids = rows.map( ( row ) => row[ rowKey ] );
	const allOn = selectable && ids.every( ( id ) => selected && selected.has( id ) );

	const toggleAll = () => onSelect( allOn ? new Set() : new Set( ids ) );
	const toggleOne = ( id ) => {
		const next = new Set( selected );
		if ( next.has( id ) ) {
			next.delete( id );
		} else {
			next.add( id );
		}
		onSelect( next );
	};

	return (
		<div className="scvx-table-wrap">
			<table className="widefat striped scvx-table">
				<thead>
					<tr>
						{ selectable && (
							<td className="check-column">
								<input
									type="checkbox"
									checked={ allOn }
									onChange={ toggleAll }
									aria-label={ __( 'Select all', 'scanvexa-seo' ) }
								/>
							</td>
						) }
						{ columns.map( ( col ) => (
							<th key={ col.key } scope="col">
								{ col.label }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ rows.map( ( row ) => (
						<tr key={ row[ rowKey ] }>
							{ selectable && (
								<th scope="row" className="check-column">
									<input
										type="checkbox"
										checked={ !! ( selected && selected.has( row[ rowKey ] ) ) }
										onChange={ () => toggleOne( row[ rowKey ] ) }
										aria-label={ __( 'Select row', 'scanvexa-seo' ) }
									/>
								</th>
							) }
							{ columns.map( ( col ) => (
								<td key={ col.key }>
									{ col.render ? col.render( row ) : row[ col.key ] }
								</td>
							) ) }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

/** "3 selected" style helper. */
export function selectedLabel( count ) {
	return sprintf( _n( '%d selected', '%d selected', count, 'scanvexa-seo' ), count );
}
