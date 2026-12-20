/**
 * Card-style search appearance pieces (Homepage, content types, taxonomies).
 *
 *   <HeadSwitch label checked onChange>   A compact labelled switch for a card heading.
 *   <Preview title description ...>        "Search result preview" box filled with sample values.
 *   <Templates tools ...>                  Title + description template fields and variable chips.
 */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { Hint, useUid } from '../parts';
import { DESC_MAX, TemplateInput, fill } from '../tabs/titles';

export function HeadSwitch( { label, checked, onChange } ) {
	const id = useUid( 'scvx-gp-hs' );
	return (
		<div className="scvx-gp-hswitch">
			<span id={ id } className="scvx-gp-hswitch__label">
				{ label }
			</span>
			<button
				type="button"
				role="switch"
				className="scvx-st-switch"
				aria-checked={ !! checked }
				aria-labelledby={ id }
				onClick={ () => onChange( ! checked ) }
			>
				<span className="scvx-st-switch__knob" />
			</button>
		</div>
	);
}

export function Preview( { title, description, sep, url, sample, fallback } ) {
	return (
		<div
			className="scvx-gp-serp"
			role="group"
			aria-label={ __( 'Search result preview', 'scanvexa-seo' ) }
		>
			<span className="scvx-gp-serp__kicker" aria-hidden="true">
				{ __( 'Search result preview', 'scanvexa-seo' ) }
			</span>
			<span className="scvx-gp-serp__url">{ url }</span>
			<span className="scvx-gp-serp__title">{ fill( title, sep, sample ) }</span>
			<p className="scvx-gp-serp__desc">
				{ description ? fill( description, sep, sample ) : fallback }
			</p>
		</div>
	);
}

/** Variable chips: the featured ones first, the rest behind "Show all". */
function Chips( { tools, featured } ) {
	const [ all, setAll ] = useState( false );
	const listId = useUid( 'scvx-gp-vars' );
	const names = tools.variables.map( ( v ) => v.name );
	const top = featured.filter( ( n ) => names.includes( n ) );
	const first = top.map( ( n ) => tools.variables.find( ( v ) => v.name === n ) );
	const rest = tools.variables.filter( ( v ) => ! top.includes( v.name ) );
	const shown = ! top.length ? tools.variables : [ ...first, ...( all ? rest : [] ) ];
	if ( ! tools.variables.length ) {
		return null;
	}
	return (
		<div className="scvx-gp-vars">
			<div className="scvx-gp-vars__head">
				<span className="scvx-gp-vars__label">
					{ __( 'Insert a variable', 'scanvexa-seo' ) }
				</span>
				{ top.length > 0 && top.length < tools.variables.length && (
					<button
						type="button"
						className="scvx-gp-link"
						aria-expanded={ all }
						aria-controls={ listId }
						onClick={ () => setAll( ( x ) => ! x ) }
					>
						{ all
							? __( 'Show fewer variables', 'scanvexa-seo' )
							: sprintf(
									/* translators: %d: number of template variables */ __(
										'Show all %d variables',
										'scanvexa-seo'
									),
									tools.variables.length
							  ) }
					</button>
				) }
			</div>
			<ul
				id={ listId }
				className="scvx-gp-vars__list"
				aria-label={ __( 'Template variables', 'scanvexa-seo' ) }
			>
				{ shown.map( ( v ) => (
					<li key={ v.name }>
						<button
							type="button"
							className="scvx-gp-chip"
							title={ v.description }
							aria-label={ sprintf(
								/* translators: 1: variable such as %title%, 2: what it inserts */ __(
									'Insert %1$s: %2$s',
									'scanvexa-seo'
								),
								`%${ v.name }%`,
								v.description
							) }
							onMouseDown={ ( event ) => event.preventDefault() }
							onClick={ () => tools.insert( v.name ) }
						>
							<span aria-hidden="true">+ </span>
							{ `%${ v.name }%` }
						</button>
					</li>
				) ) }
			</ul>
			{ tools.noTarget && (
				<Hint tone="warn">
					{ __( 'Click into the title or description field first.', 'scanvexa-seo' ) }
				</Hint>
			) }
		</div>
	);
}

export function Templates( {
	tools,
	title,
	description,
	placeholder,
	onChange,
	featured = [],
	titleLabel,
	descLabel,
	descPlaceholder,
} ) {
	return (
		<div className="scvx-gp-tpl">
			<TemplateInput
				label={ titleLabel || __( 'SEO title template', 'scanvexa-seo' ) }
				value={ title || '' }
				placeholder={ placeholder }
				max={ 0 }
				onChange={ ( v ) => onChange( 'title', v ) }
				active={ tools.active }
			/>
			<TemplateInput
				label={ descLabel || __( 'Meta description template', 'scanvexa-seo' ) }
				value={ description || '' }
				placeholder={ descPlaceholder }
				multiline
				max={ DESC_MAX }
				onChange={ ( v ) => onChange( 'description', v ) }
				active={ tools.active }
			/>
			<Chips tools={ tools } featured={ featured } />
		</div>
	);
}
